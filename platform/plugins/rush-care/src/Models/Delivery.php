<?php

namespace Botble\RushCare\Models;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Shipment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    use HasUuids;

    protected $table = 'rc_deliveries';

    protected $fillable = [
        'order_id', 'shipment_id', 'zone_id', 'rider_id', 'status', 'recipient_name', 'recipient_phone',
        'address', 'pin_lat', 'pin_lng', 'fee_ugx', 'cod_amount_ugx', 'otp_hash', 'otp_tries', 'failed_reason', 'delivered_at',
    ];

    protected $hidden = ['otp_hash'];

    protected $casts = [
        'fee_ugx' => 'integer', 'cod_amount_ugx' => 'integer', 'otp_tries' => 'integer', 'delivered_at' => 'datetime',
        'pin_lat' => 'float', 'pin_lng' => 'float',
    ];

    /** Link that opens the customer's map pin in the phone's maps app, or null when they gave none. */
    public function mapUrl(): ?string
    {
        return $this->pin_lat === null || $this->pin_lng === null ? null
            : 'https://www.google.com/maps/search/?api=1&query='.$this->pin_lat.','.$this->pin_lng;
    }

    public const OPEN = ['pending', 'packed', 'out_for_delivery', 'failed'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeliveryEvent::class, 'delivery_id')->orderBy('occurred_at');
    }

    public function statusLabel(): string
    {
        return self::label($this->status);
    }

    public static function label(string $status): string
    {
        return match ($status) {
            'pending' => trans('plugins/rush-care::delivery.waiting'),
            'packed' => trans('plugins/rush-care::delivery.packed'),
            'out_for_delivery' => trans('plugins/rush-care::delivery.out_for_delivery'),
            'delivered' => trans('plugins/rush-care::delivery.delivered'),
            'failed' => trans('plugins/rush-care::delivery.not_delivered'),
            'cancelled' => trans('plugins/rush-care::delivery.cancelled'),
            default => $status,
        };
    }
}
