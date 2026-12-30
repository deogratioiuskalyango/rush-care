<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Contracts\PaymentProvider;
use Botble\RushCare\Domain\Billing;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\Invoice;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\Subscription;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Subscriptions and payments for one shop. Never touches selling: read-only mode only stops management changes. */
class BillingService
{
    public function __construct(private readonly PaymentProvider $payments, private readonly ShopContext $context) {}

    /** Billing rows belong to one shop, but callers (admin console, Pesapal IPN) may not be in it. */
    private function inShop(string $shopId, callable $fn): mixed
    {
        return $this->context->within($shopId, 'admin', $fn);
    }

    /** @return array{monthly_ugx: int, setup_ugx: int, grace_days: int, trial_days: int} */
    public static function prices(): array
    {
        $c = (array) config('plugins.rush-care.rush-care.billing');

        return ['monthly_ugx' => (int) ($c['monthly_ugx'] ?? 50000), 'setup_ugx' => (int) ($c['setup_ugx'] ?? 300000),
            'grace_days' => (int) ($c['grace_days'] ?? 14), 'trial_days' => (int) ($c['trial_days'] ?? 30)];
    }

    public static function today(Shop $shop): string
    {
        return BusinessDate::of(now(), $shop->timezone ?: 'Africa/Kampala');
    }

    /** The shop's subscription; a shop without one starts its free trial today. */
    public function subscription(Shop $shop): Subscription
    {
        return $this->inShop($shop->id, function () use ($shop): Subscription {
            $existing = Subscription::query()->first();
            if ($existing) {
                return $existing;
            }
            try {
                return Subscription::query()->create(['plan' => 'standard', 'paid_until' => Billing::addDays(self::today($shop), self::prices()['trial_days'])]);
            } catch (UniqueConstraintViolationException) {
                return Subscription::query()->firstOrFail(); // another request created it a moment ago
            }
        });
    }

    /** @return array{state: string, paid_until: string, days_left: int} */
    public function status(Shop $shop): array
    {
        $paid = (string) $this->subscription($shop)->getAttribute('paid_until');
        $paid = substr($paid, 0, 10);
        $today = self::today($shop);

        return ['state' => Billing::state($paid, $today, self::prices()['grace_days']), 'paid_until' => $paid, 'days_left' => Billing::daysLeft($paid, $today)];
    }

    public function isReadOnly(Shop $shop): bool
    {
        return $this->status($shop)['state'] === 'read_only';
    }

    /**
     * Ask the payment provider for money. Returns the invoice and where to send the owner (null = nothing to open).
     *
     * @return array{0: Invoice, 1: ?string}
     */
    public function startPayment(Shop $shop, int $months, string $phone, int $userId): array
    {
        $amount = self::prices()['monthly_ugx'] * $months;
        $invoice = $this->inShop($shop->id, fn (): Invoice => Invoice::query()->create([
            'kind' => 'monthly', 'months' => $months, 'amount_ugx' => $amount,
            'provider' => (string) config('plugins.rush-care.rush-care.payments'), 'created_by' => $userId,
        ]));
        try {
            $res = $this->payments->request($amount, "Rush Care {$months} month(s) for {$shop->name}", $phone);
        } catch (Throwable $e) {
            $this->inShop($shop->id, fn () => $invoice->forceFill(['status' => 'failed'])->save());

            throw $e;
        }
        $this->inShop($shop->id, fn () => $invoice->forceFill(['provider_ref' => $res['reference']])->save());

        return [$invoice, $res['redirect_url']];
    }

    /** Ask the provider again (after the payer returns, or when Pesapal's IPN calls). Safe to call any number of times. */
    public function check(Invoice $invoice): string
    {
        if ($invoice->status !== 'pending' || ! $invoice->provider_ref) {
            return $invoice->status;
        }
        try {
            $state = $this->payments->status($invoice->provider_ref);
        } catch (Throwable $e) {
            report($e);

            return 'pending';
        }
        if ($state === 'paid') {
            $this->markPaid($invoice, null, null);
        } elseif ($state === 'failed') {
            $this->inShop($invoice->getAttribute('shop_id'), fn () => $invoice->forceFill(['status' => 'failed'])->save());
        }

        return $state;
    }

    /** Credit the months once. $adminId is set when Rush Care confirms a payment by hand (e.g. bank or MoMo to the company). */
    public function markPaid(Invoice $invoice, ?int $adminId, ?string $note): void
    {
        $this->inShop($invoice->getAttribute('shop_id'), fn () => DB::transaction(function () use ($invoice, $adminId, $note): void {
            $row = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($row->status === 'paid') {
                return; // IPN and the payer's return can arrive together
            }
            $row->forceFill(['status' => 'paid', 'paid_at' => now(), 'marked_paid_by' => $adminId, 'note' => $note])->save();
            if ($row->kind === 'monthly' && $row->months > 0) {
                $shop = Shop::query()->findOrFail($row->getAttribute('shop_id'));
                // Paid months and the payer's referral month go on in one step: two steps would clamp
                // twice across a short month (29 Jan +1 = 28 Feb, +1 = 28 Mar instead of 29 Mar).
                $this->extend($shop, $row->months + $this->rewardReferral($shop));
            }
            DB::table('rc_audit_log')->insert([
                'id' => (string) Str::uuid7(), 'shop_id' => $row->getAttribute('shop_id'),
                'actor_type' => $adminId ? 'user' : 'system', 'actor_id' => (string) ($adminId ?? 'payments'),
                'action' => 'billing.paid', 'subject_type' => 'invoice', 'subject_id' => $row->id,
                'after' => json_encode(['amount_ugx' => $row->amount_ugx, 'months' => $row->months, 'by_hand' => $adminId !== null]), 'occurred_at' => now(),
            ]);
        }));
    }

    /** Add months to a shop's paid-until date. Call inside that shop's context and a transaction. */
    private function extend(Shop $shop, int $months): void
    {
        $sub = Subscription::query()->lockForUpdate()->first() ?? $this->subscription($shop);
        $sub->forceFill(['paid_until' => Billing::extend(substr((string) $sub->getAttribute('paid_until'), 0, 10), self::today($shop), $months)])->save();
    }

    /**
     * Referral: on the referred shop's first paid month, both shops get one free month. Each reward is a
     * UGX 0 invoice with a unique reference, so it can never be granted twice. The referrer's month is
     * added here; the payer's is returned (1 or 0) so the caller adds it with the paid months.
     */
    private function rewardReferral(Shop $shop): int
    {
        $referrerId = $shop->getAttribute('referred_by_shop_id');
        $firstPaid = Invoice::query()->where('kind', 'monthly')->where('status', 'paid')->count() === 1;
        if (! $referrerId || ! $firstPaid) {
            return 0;
        }
        $payerMonths = 0;
        foreach ([$shop->id, $referrerId] as $beneficiary) {
            $granted = $this->inShop($beneficiary, function () use ($shop, $beneficiary): bool {
                $ref = 'referral:'.$shop->id.':'.$beneficiary;
                if (Invoice::query()->where('provider_ref', $ref)->exists()) {
                    return false;
                }
                Invoice::query()->create(['kind' => 'referral', 'months' => 1, 'amount_ugx' => 0, 'status' => 'paid', 'paid_at' => now(),
                    'provider' => 'referral', 'provider_ref' => $ref, 'note' => $shop->name]);
                if ($beneficiary !== $shop->id) {
                    $this->extend(Shop::query()->findOrFail($beneficiary), 1);
                }

                return true;
            });
            if ($beneficiary === $shop->id && $granted) {
                $payerMonths = 1;
            }
        }

        return $payerMonths;
    }

    /** Rush Care admin records a payment received outside the app (setup fee, bank, MoMo to the company line). */
    /** @throws UniqueConstraintViolationException when this reference was already recorded for the shop (a double submit) */
    public function recordManual(Shop $shop, string $kind, int $months, int $amountUgx, int $adminId, string $reference): Invoice
    {
        $invoice = $this->inShop($shop->id, fn (): Invoice => Invoice::query()->create([
            'kind' => $kind, 'months' => $kind === 'monthly' ? $months : 0, 'amount_ugx' => $amountUgx,
            'provider' => 'manual', 'created_by' => $adminId,
            'provider_ref' => 'manual:'.$shop->id.':'.hash('sha256', mb_strtolower(trim($reference))),
        ]));
        $note = $reference;
        $this->markPaid($invoice, $adminId, $note);

        return $invoice->refresh();
    }
}
