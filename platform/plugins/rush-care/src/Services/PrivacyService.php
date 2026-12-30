<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Consent;
use Botble\RushCare\Models\Customer;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Data subject rights (DPPA 2019 s.24–26 area; confirm with counsel): a customer can get a copy of
 * what the shop holds about them and ask for it to be erased. Erase anonymises the person; sales,
 * payments and repayments stay because they are the shop's financial records.
 */
class PrivacyService
{
    public const ERASED_NAME = 'Erased customer';

    public function __construct(private readonly ShopReport $report) {}

    /** @return array<string, mixed> everything held about this customer, readable by a person */
    public function export(Customer $customer, ?int $userId): array
    {
        $shopId = $customer->getAttribute('shop_id');
        $data = [
            'customer' => ['name' => $customer->name, 'phone' => $customer->phone, 'added' => $customer->created_at?->toIso8601String(),
                'sms_consent_since' => $customer->consent_sms_at?->toIso8601String()],
            'balance_owed_ugx' => $this->report->creditBalance($customer->id),
            'credit_sales' => DB::table('rc_sales as s')->where('s.shop_id', $shopId)->where('s.customer_id', $customer->id)
                ->join('rc_payments as pm', 'pm.sale_id', '=', 's.id')->where('pm.method', 'credit')
                ->leftJoin('rc_sale_voids as v', 'v.sale_id', '=', 's.id')
                ->orderBy('s.occurred_at')->get(['s.occurred_at', 'pm.amount_ugx', DB::raw('v.id is not null as voided')])
                ->map(fn ($r) => ['at' => $r->occurred_at, 'amount_ugx' => (int) $r->amount_ugx, 'voided' => (bool) $r->voided])->all(),
            'repayments' => DB::table('rc_credit_repayments')->where('shop_id', $shopId)->where('customer_id', $customer->id)
                ->orderBy('occurred_at')->get(['occurred_at', 'amount_ugx', 'method'])
                ->map(fn ($r) => ['at' => $r->occurred_at, 'amount_ugx' => (int) $r->amount_ugx, 'method' => $r->method])->all(),
            'consents' => Consent::query()->where('subject_type', 'customer')->where('subject_id', $customer->id)->orderBy('granted_at')
                ->get()->map(fn (Consent $c) => ['purpose' => $c->getAttribute('purpose'), 'granted' => $c->getAttribute('granted_at')?->toIso8601String(),
                    'withdrawn' => $c->getAttribute('revoked_at')?->toIso8601String()])->all(),
        ];
        $this->audit('customer.export', $userId, $customer->id);

        return $data;
    }

    /** @throws DomainException 'still_owes' while money is owed (erasing would lose the debt's owner) | 'already_erased' */
    public function erase(Customer $customer, ?int $userId): void
    {
        if ($customer->getAttribute('erased_at') !== null) {
            throw new DomainException('already_erased');
        }
        if ($this->report->creditBalance($customer->id) > 0) {
            throw new DomainException('still_owes');
        }
        DB::transaction(function () use ($customer, $userId): void {
            $customer->forceFill(['name' => self::ERASED_NAME, 'phone' => null, 'consent_sms_at' => null, 'consent_recorded_by' => null, 'erased_at' => now()])->save();
            Consent::query()->where('subject_type', 'customer')->where('subject_id', $customer->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->audit('customer.erase', $userId, $customer->id);
        });
    }

    /** Keeps the history of consent; the customer row holds only the current state. */
    public function recordConsent(Customer $customer, bool $granted, ?int $userId): void
    {
        if ($granted) {
            Consent::query()->create(['subject_type' => 'customer', 'subject_id' => $customer->id, 'purpose' => 'credit_sms', 'granted_at' => now(), 'recorded_by' => $userId]);

            return;
        }
        Consent::query()->where('subject_type', 'customer')->where('subject_id', $customer->id)->where('purpose', 'credit_sms')
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function audit(string $action, ?int $userId, string $customerId): void
    {
        // No personal data in the audit row: the customer id is enough to follow it.
        AuditLog::query()->create(['actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => $action,
            'subject_type' => 'customer', 'subject_id' => $customerId, 'after' => null, 'occurred_at' => now()]);
    }
}
