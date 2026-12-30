<?php

namespace Botble\RushCare\Commands;

use Botble\RushCare\Models\Customer;
use Botble\RushCare\Services\PrivacyService;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Erases (anonymises) customers who owe nothing and have had no credit sale or repayment for the
 * configured number of years. Off until RUSH_CARE_RETAIN_CUSTOMER_YEARS is set: the right period is
 * a legal decision (docs/COMPLIANCE.md), not a default. Sales and prescriptions are never deleted.
 */
class ApplyRetentionCommand extends Command
{
    protected $signature = 'rush-care:retention {--dry-run : List how many would be erased, change nothing}';

    protected $description = 'Erase inactive customers past the retention period';

    public function handle(ShopContext $context, PrivacyService $privacy): int
    {
        $years = (int) config('plugins.rush-care.rush-care.retention.customer_years');
        if ($years < 1) {
            $this->info('Retention is off (RUSH_CARE_RETAIN_CUSTOMER_YEARS not set).');

            return self::SUCCESS;
        }
        $cutoff = now()->subYears($years);
        $erased = 0;
        $candidates = DB::table('rc_customers as c')->whereNull('c.erased_at')->where('c.created_at', '<', $cutoff)
            ->whereNotExists(fn ($q) => $q->from('rc_sales as s')->whereColumn('s.customer_id', 'c.id')->where('s.occurred_at', '>=', $cutoff))
            ->whereNotExists(fn ($q) => $q->from('rc_credit_repayments as r')->whereColumn('r.customer_id', 'c.id')->where('r.occurred_at', '>=', $cutoff))
            ->get(['c.id', 'c.shop_id']);

        foreach ($candidates as $row) {
            $context->set($row->shop_id, 'system'); // one shop at a time, so the balance query stays shop-scoped
            try {
                $customer = Customer::query()->find($row->id);
                if ($customer === null) {
                    continue;
                }
                if ($this->option('dry-run')) {
                    $erased++;

                    continue;
                }
                $privacy->erase($customer, null);
                $erased++;
            } catch (\DomainException) {
                // still_owes: kept until the debt is settled
            } finally {
                $context->clear();
            }
        }
        $this->info(($this->option('dry-run') ? 'Would erase ' : 'Erased ').$erased.' customer(s).');

        return self::SUCCESS;
    }
}
