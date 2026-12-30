<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\CashCount;
use Botble\RushCare\Domain\CreditBook;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\ClosingCount;
use Botble\RushCare\Models\CreditRepayment;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\StockMovement;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Stock adjustments, the closing cash count and the credit book. Every change leaves an audit row. */
class OwnerControlService
{
    /** reason code → movement kind. Only these exist; the form offers exactly these. */
    public const REASONS = ['breakage' => 'adjust', 'count_up' => 'adjust', 'count_down' => 'adjust', 'expired_removal' => 'expire', 'other' => 'adjust'];

    public const REPAY_METHODS = ['cash', 'mtn_momo', 'airtel_money'];

    public function __construct(private ShopReport $report, private MessagingProvider $messages) {}

    private function today(): string
    {
        return BusinessDate::of(now(), $this->report->shopTimezone());
    }

    /** @param  array<string, mixed>  $after */
    private function audit(string $action, ?int $userId, string $subjectType, string $subjectId, array $after): void
    {
        AuditLog::query()->create([
            'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => $action,
            'subject_type' => $subjectType, 'subject_id' => $subjectId, 'after' => $after, 'occurred_at' => now(),
        ]);
    }

    /**
     * Add or remove stock from one batch. Only count_up adds; everything else removes.
     *
     * @throws DomainException 'too_many' when removing more than is on the shelf
     */
    public function adjust(string $batchId, string $reason, int $qty, ?string $note, int $userId): StockMovement
    {
        if (! isset(self::REASONS[$reason]) || $qty < 1) {
            throw new DomainException('bad_reason');
        }

        $movement = DB::transaction(function () use ($batchId, $reason, $qty, $note, $userId): StockMovement {
            $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
            $onHand = (int) StockMovement::query()->where('batch_id', $batch->id)->sum('qty_base_units');
            $delta = $reason === 'count_up' ? $qty : -$qty;
            if ($onHand + $delta < 0) {
                throw new DomainException('too_many');
            }
            $movement = StockMovement::query()->create([
                'batch_id' => $batch->id, 'qty_base_units' => $delta, 'kind' => self::REASONS[$reason],
                'reason_code' => $reason, 'user_id' => $userId, 'occurred_at' => now(),
            ]);
            $this->audit('stock.adjust', $userId, 'batch', $batch->id, ['reason' => $reason, 'qty' => $delta, 'before' => $onHand, 'note' => $note]);

            return $movement;
        });
        app(StorefrontStock::class)->changed((string) $movement->getAttribute('shop_id'));

        return $movement;
    }

    /** @return array{expected: int, counted: int, variance: int, status: string} */
    public function countCash(int $counted, ?string $note, int $userId): array
    {
        $date = $this->today();
        $expected = $this->report->cashExpected($date);
        $variance = CashCount::variance($counted, $expected);
        $row = ClosingCount::query()->create([
            'business_date' => $date, 'user_id' => $userId, 'counted_ugx' => $counted, 'expected_ugx' => $expected,
            'variance_ugx' => $variance, 'note' => $note, 'occurred_at' => now(),
        ]);
        $this->audit('cash.count', $userId, 'cash_count', $row->id, ['expected' => $expected, 'counted' => $counted, 'variance' => $variance]);

        return ['expected' => $expected, 'counted' => $counted, 'variance' => $variance, 'status' => CashCount::status($variance)];
    }

    /** @throws DomainException 'more_than_owed' */
    public function repay(Customer $customer, int $amount, string $method, ?string $reference, int $userId): CreditRepayment
    {
        if ($amount < 1 || ! in_array($method, self::REPAY_METHODS, true)) {
            throw new DomainException('bad_amount');
        }

        return DB::transaction(function () use ($customer, $amount, $method, $reference, $userId): CreditRepayment {
            Customer::query()->lockForUpdate()->findOrFail($customer->id);
            if ($amount > $this->report->creditBalance($customer->id)) {
                throw new DomainException('more_than_owed');
            }
            $row = CreditRepayment::query()->create([
                'customer_id' => $customer->id, 'amount_ugx' => $amount, 'method' => $method, 'reference' => $reference ?: null,
                'business_date' => $this->today(), 'user_id' => $userId, 'occurred_at' => now(),
            ]);
            $this->audit('credit.repay', $userId, 'customer', $customer->id, ['amount' => $amount, 'method' => $method]);

            return $row;
        });
    }

    /** Record or withdraw the customer's consent to SMS reminders, with their phone. */
    public function setConsent(Customer $customer, bool $consent, ?string $phone, int $userId): void
    {
        $customer->forceFill([
            'phone' => $phone !== null && $phone !== '' ? CreditBook::phone($phone) : $customer->phone,
            'consent_sms_at' => $consent ? now() : null,
            'consent_recorded_by' => $consent ? $userId : null,
        ])->save();
        app(PrivacyService::class)->recordConsent($customer, $consent, $userId);
        $this->audit($consent ? 'consent.grant' : 'consent.withdraw', $userId, 'customer', $customer->id, ['purpose' => 'credit_sms']);
    }

    /** @throws DomainException no_consent | no_phone | nothing_owed */
    public function remind(Customer $customer, string $shopName, int $userId): void
    {
        $balance = $this->report->creditBalance($customer->id);
        $block = CreditBook::reminderBlock($customer->consent_sms_at?->toIso8601String(), $customer->phone, $balance);
        if ($block !== null) {
            throw new DomainException($block);
        }
        $this->messages->send((string) $customer->phone, CreditBook::reminderText($shopName, $customer->name, $balance));
        $this->audit('credit.remind', $userId, 'customer', $customer->id, ['balance' => $balance]);
    }
}
