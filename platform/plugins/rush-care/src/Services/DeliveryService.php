<?php

namespace Botble\RushCare\Services;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Domain\DeliveryFlow;
use Botble\RushCare\Domain\ZoneShape;
use Botble\RushCare\Models\Delivery;
use Botble\RushCare\Models\DeliveryEvent;
use Botble\RushCare\Models\DeliveryZone;
use Botble\RushCare\Models\Rider;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Every delivery change goes through here: it checks the move with DeliveryFlow,
 * writes an append-only event, keeps the E-commerce shipment status in step (the
 * storefront's tracking page reads it) and messages the customer.
 */
class DeliveryService
{
    /** Delivery status → E-commerce shipment status shown on the tracking page. */
    private const SHIPMENT_STATUS = [
        'pending' => 'pending',
        'packed' => 'ready_to_be_shipped_out',
        'out_for_delivery' => 'delivering',
        'delivered' => 'delivered',
        'failed' => 'not_delivered',
        'cancelled' => 'canceled',
    ];

    public const PIN_SESSION_KEY = 'rc_delivery_pin';

    public function __construct(private MessagingProvider $messages) {}

    /** Creates the delivery for an order once; later calls return the existing one. */
    public function createForOrder(Order $order): Delivery
    {
        if ($existing = Delivery::query()->where('order_id', $order->getKey())->first()) {
            return $existing;
        }

        $address = $order->shippingAddress()->first() ?: $order->address()->first();
        $addressText = $address
            ? collect([$address->address, $address->city, $address->state])->filter()->implode(', ')
            : '';

        $zones = DeliveryZone::query()->where('active', true)->orderBy('order')->get()
            ->map(fn (DeliveryZone $zone) => ['id' => $zone->getKey(), 'keywords' => (array) $zone->keywords, 'area' => $zone->area])
            ->all();
        // shortcut: the pin rides in the checkout session, so an order placed from a payment provider's
        // server callback (no browser session) has no pin and falls back to keywords. Store it on the
        // order itself if such a gateway is added.
        $pin = session()->pull(self::PIN_SESSION_KEY);
        $pin = is_array($pin) ? ZoneShape::pin($pin['lat'] ?? null, $pin['lng'] ?? null) : null;

        return DB::transaction(function () use ($order, $address, $addressText, $zones, $pin) {
            $delivery = Delivery::query()->create([
                'order_id' => $order->getKey(),
                'shipment_id' => $order->shipment()->value('id'),
                'zone_id' => DeliveryFlow::matchZone($addressText, $zones, $pin),
                'pin_lat' => $pin['lat'] ?? null,
                'pin_lng' => $pin['lng'] ?? null,
                'status' => 'pending',
                'recipient_name' => $address->name ?? trans('plugins/rush-care::delivery.customer'),
                'recipient_phone' => $address->phone ?? '',
                'address' => $addressText ?: trans('plugins/rush-care::delivery.no_address_given'),
                // Order amounts are decimal columns in E-commerce; UGX has no minor unit.
                'fee_ugx' => (int) round((float) $order->shipping_amount),
                'cod_amount_ugx' => $this->amountToCollect($order),
            ]);

            $this->log($delivery, 'pending', trans('plugins/rush-care::delivery.order_placed', ['code' => $order->code]), 'system');

            return $delivery;
        });
    }

    public function assign(Delivery $delivery, Rider $rider, string $actorType, ?string $actorId): void
    {
        if (! in_array($delivery->status, Delivery::OPEN, true) || $delivery->status === 'out_for_delivery') {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.a_rider_can_only_be_assigned_before_the_order_le'));
        }

        DB::transaction(function () use ($delivery, $rider, $actorType, $actorId): void {
            $delivery->forceFill(['rider_id' => $rider->getKey()])->save();
            $this->log($delivery, $delivery->status, trans('plugins/rush-care::delivery.assigned_to', ['name' => $rider->name]), $actorType, $actorId);
        });
    }

    /**
     * Moves to packed, out_for_delivery, failed or cancelled. Delivered goes through
     * confirmDelivered() (code from the customer) or adminMarkDelivered() (with a reason).
     */
    public function move(Delivery $delivery, string $to, string $actorType, ?string $actorId, ?string $note = null): void
    {
        if ($to === 'delivered') {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.use_the_delivery_code_to_mark_an_order_delivered'));
        }
        if (! DeliveryFlow::canMove($delivery->status, $to)) {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.cannot_move_an_order_from_to', [
                'from' => Delivery::label($delivery->status), 'to' => Delivery::label($to),
            ]));
        }
        if ($to === 'out_for_delivery' && ! $delivery->rider_id) {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.assign_a_rider_first'));
        }
        if ($to === 'failed' && trim((string) $note) === '') {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.say_why_the_order_was_not_delivered'));
        }

        $otp = null;

        DB::transaction(function () use ($delivery, $to, $actorType, $actorId, $note, &$otp): void {
            $changes = ['status' => $to, 'failed_reason' => $to === 'failed' ? $note : null];
            if ($to === 'out_for_delivery') {
                $otp = DeliveryFlow::newOtp();
                $changes['otp_hash'] = password_hash($otp, PASSWORD_DEFAULT);
                // Recheck at hand-over: an online payment may have been confirmed since the order was placed.
                $changes['cod_amount_ugx'] = $this->amountToCollect($delivery->order()->with('payment')->first());
                $changes['otp_tries'] = 0;
            }
            $delivery->forceFill($changes)->save();
            $this->log($delivery, $to, $note, $actorType, $actorId);
            $this->syncShipment($delivery);
        });

        $this->notifyCustomer($delivery, $to, $otp);
    }

    /** Rider enters the 4-digit code the customer reads out. */
    public function confirmDelivered(Delivery $delivery, string $code, Rider $rider): bool
    {
        if ($delivery->status !== 'out_for_delivery' || $delivery->rider_id !== $rider->getKey() || ! $delivery->otp_hash) {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.this_order_is_not_out_for_delivery_with_you'));
        }

        $check = DeliveryFlow::checkOtp($delivery->otp_hash, $code, $delivery->otp_tries);

        if (! $check['ok']) {
            $delivery->forceFill(['otp_tries' => $delivery->otp_tries + 1])->save();
            $this->log($delivery, 'out_for_delivery', $check['locked'] ? trans('plugins/rush-care::delivery.wrong_code_locked_call_the_pharmacy') : trans('plugins/rush-care::delivery.wrong_delivery_code_entered'), 'rider', $rider->getKey());

            return false;
        }

        $this->finishDelivered($delivery, trans('plugins/rush-care::delivery.code_confirmed_by_rider'), 'rider', $rider->getKey());

        return true;
    }

    /** Staff override when the customer can't give the code (lost phone, etc.). Needs a reason. */
    public function adminMarkDelivered(Delivery $delivery, string $reason, ?string $actorId): void
    {
        if ($delivery->status !== 'out_for_delivery') {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.only_an_order_that_is_out_for_delivery_can_be_ma'));
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException(trans('plugins/rush-care::delivery.say_why_the_code_was_not_used'));
        }

        $this->finishDelivered($delivery, trans('plugins/rush-care::delivery.marked_delivered_by_staff', ['reason' => $reason]), 'admin', $actorId);
    }

    private function finishDelivered(Delivery $delivery, string $note, string $actorType, ?string $actorId): void
    {
        DB::transaction(function () use ($delivery, $note, $actorType, $actorId): void {
            $delivery->forceFill(['status' => 'delivered', 'delivered_at' => now(), 'otp_hash' => null])->save();
            $this->log($delivery, 'delivered', $note, $actorType, $actorId);
            $this->syncShipment($delivery);
        });

        $this->notifyCustomer($delivery, 'delivered');
    }

    /**
     * Cash the rider must collect: the full order amount unless the payment is
     * confirmed completed. An unpaid or pending online payment counts as unpaid.
     */
    private function amountToCollect(?Order $order): int
    {
        if (! $order) {
            return 0;
        }

        $paid = $order->payment?->status?->getValue() === 'completed';

        // Order amounts are decimal columns in E-commerce; UGX has no minor unit.
        return $paid ? 0 : (int) round((float) $order->amount);
    }

    private function syncShipment(Delivery $delivery): void
    {
        if ($delivery->shipment_id && isset(self::SHIPMENT_STATUS[$delivery->status])) {
            DB::table('ec_shipments')->where('id', $delivery->shipment_id)
                ->update(['status' => self::SHIPMENT_STATUS[$delivery->status], 'updated_at' => now()]);
        }
    }

    private function notifyCustomer(Delivery $delivery, string $status, ?string $otp = null): void
    {
        if ($delivery->recipient_phone === '') {
            return;
        }

        $code = $delivery->order()->value('code');
        $rider = $delivery->rider()->first();

        // Plain words for the customer; no clinical content.
        $text = match ($status) {
            'packed' => trans('plugins/rush-care::delivery.rush_care_your_order_is_packed_and_will_leave_so', ['code' => $code]),
            'out_for_delivery' => trans('plugins/rush-care::delivery.rush_care_order_is_on_the_way_with_give_the_ride', [
                'code' => $code, 'rider' => $rider?->name, 'phone' => $rider?->phone, 'otp' => $otp,
            ]),
            'delivered' => trans('plugins/rush-care::delivery.rush_care_order_was_delivered_thank_you', ['code' => $code]),
            'failed' => trans('plugins/rush-care::delivery.rush_care_we_could_not_deliver_order_today_we_wi', ['code' => $code]),
            'cancelled' => trans('plugins/rush-care::delivery.rush_care_order_was_cancelled_call_us_if_this_is', ['code' => $code]),
            default => null,
        };

        if ($text) {
            $this->messages->send($delivery->recipient_phone, $text);
        }
    }

    private function log(Delivery $delivery, string $status, ?string $note, string $actorType, ?string $actorId = null): void
    {
        DeliveryEvent::query()->create([
            'delivery_id' => $delivery->getKey(),
            'status' => $status,
            'note' => $note ? mb_substr($note, 0, 255) : null,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'occurred_at' => now(),
        ]);
    }
}
