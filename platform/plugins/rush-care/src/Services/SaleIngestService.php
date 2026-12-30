<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Domain\Roles;
use Botble\RushCare\Domain\SaleCheck;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\Prescription;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\Staff;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Support\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Stores sales pushed from the counter. Idempotent on the phone's ids, never rejects a completed
 * sale (problems become flags), rejects only events that don't fit this shop (unknown batch).
 */
class SaleIngestService
{
    public function __construct(private ShopContext $context) {}

    /**
     * @param  list<array{id: string, occurred_at: string, staff_id: ?string, discount_ugx: int, discount_reason: ?string, customer: ?array{id: string, name: string, phone: ?string}, prescription?: ?array{prescriber_name?: ?string, prescriber_facility?: ?string, patient_name?: ?string, issued_on?: ?string}, lines: list<array{id: string, shop_product_id: string, batch_id: string, qty_base_units: int, unit_price_ugx: int, line_total_ugx: ?int}>, payments: list<array{id: string, method: string, amount_ugx: int, tendered_ugx: ?int, reference: ?string}>}>  $sales
     * @return array{accepted: list<string>, flagged: array<string, list<string>>, rejected: array<string, string>}
     */
    public function ingest(array $sales, ?int $userId, ?string $deviceId = null): array
    {
        $result = ['accepted' => [], 'flagged' => [], 'rejected' => []];
        $shop = Shop::query()->findOrFail($this->context->requireShopId());

        foreach ($sales as $sale) {
            // Optional fields default here, so every caller (sync, tests, imports) gets the same rules.
            $sale += ['staff_id' => null, 'discount_ugx' => 0, 'discount_reason' => null, 'customer' => null, 'prescription' => null];
            $sale['lines'] = array_map(fn (array $l) => $l + ['line_total_ugx' => null], $sale['lines']);
            $outcome = DB::transaction(fn () => $this->one($shop, $sale, $userId, $deviceId));
            if (is_string($outcome)) {
                $result['rejected'][$sale['id']] = $outcome;
                // shortcut: rejections go to the log; add rc_sync_rejections when there is a support screen.
                Log::warning('Rush Care sync: sale rejected', ['shop_id' => $shop->id, 'sale_id' => $sale['id'], 'reason' => $outcome]);

                continue;
            }
            $result['accepted'][] = $sale['id'];
            if ($outcome !== []) {
                $result['flagged'][$sale['id']] = $outcome;
            }
        }
        if ($result['accepted'] !== []) {
            app(StorefrontStock::class)->changed($shop->id);
        }

        return $result;
    }

    /**
     * @param  array{id: string, occurred_at: string, staff_id: ?string, discount_ugx: int, discount_reason: ?string, customer: ?array{id: string, name: string, phone: ?string}, prescription: ?array{prescriber_name?: ?string, prescriber_facility?: ?string, patient_name?: ?string, issued_on?: ?string}, lines: list<array{id: string, shop_product_id: string, batch_id: string, qty_base_units: int, unit_price_ugx: int, line_total_ugx: ?int}>, payments: list<array{id: string, method: string, amount_ugx: int, tendered_ugx: ?int, reference: ?string}>}  $sale
     * @return list<string>|string flags when stored (or already stored), a reason when rejected
     */
    private function one(Shop $shop, array $sale, ?int $userId, ?string $deviceId): array|string
    {
        $existing = Sale::query()->find($sale['id']);
        if ($existing !== null) {
            return $existing->flags ?? [];
        }

        $batchIds = array_values(array_unique(array_column($sale['lines'], 'batch_id')));
        $batches = Batch::query()->with('shopProduct.product')->whereKey($batchIds)->lockForUpdate()->get()->keyBy('id');
        foreach ($sale['lines'] as $line) {
            $batch = $batches->get($line['batch_id']);
            if ($batch === null || $batch->shop_product_id !== $line['shop_product_id']) {
                return 'unknown_batch';
            }
        }

        $onHand = StockMovement::query()->whereIn('batch_id', $batchIds)->groupBy('batch_id')
            ->selectRaw('batch_id, SUM(qty_base_units) AS on_hand')->pluck('on_hand', 'batch_id')->map(fn ($v) => (int) $v)->all();

        $occurred = CarbonImmutable::parse($sale['occurred_at'])->utc();
        $today = BusinessDate::of($occurred, 'Africa/Kampala');

        $checkLines = [];
        foreach ($sale['lines'] as $line) {
            $batch = $batches->get($line['batch_id']);
            $before = $onHand[$batch->id] ?? 0;
            $onHand[$batch->id] = $before - $line['qty_base_units'];
            $checkLines[] = [
                'qty_base_units' => $line['qty_base_units'], 'unit_price_ugx' => $line['unit_price_ugx'], 'on_hand' => $before,
                'rule' => [
                    'outlet_type' => $shop->outlet_type, 'drug_class' => $batch->shopProduct->drugClass(),
                    'expiry_date' => $batch->expiry_date->toDateString(), 'blocked_reason' => $batch->blocked_reason, 'today' => $today,
                ],
            ];
        }

        foreach ($sale['lines'] as $i => $line) {
            $checkLines[$i]['line_total_ugx'] = $line['line_total_ugx'];
        }
        $check = SaleCheck::evaluate($checkLines, array_map(fn ($p) => [
            'method' => $p['method'], 'amount_ugx' => $p['amount_ugx'], 'tendered_ugx' => $p['tendered_ugx'],
        ], $sale['payments']), $sale['discount_ugx']);
        [$staffId, $customerId, $extra] = $this->people($shop, $sale, $check['discount_ugx']);
        $check['flags'] = array_values(array_unique([...$check['flags'], ...$extra]));
        $needsRx = collect($checkLines)->contains(fn ($l) => DrugClassPolicy::needsPrescription($l['rule']['outlet_type'], $l['rule']['drug_class']));
        $rx = $needsRx ? $sale['prescription'] : null;
        if ($needsRx && ! $this->rxComplete($rx)) {
            $check['flags'][] = 'no_prescription';
            $rx = null;
        }

        $now = now();
        $inserted = DB::table('rc_sales')->insertOrIgnore([
            'id' => $sale['id'], 'shop_id' => $shop->id, 'user_id' => $userId, 'staff_id' => $staffId, 'device_id' => $deviceId,
            'customer_id' => $customerId, 'occurred_at' => $occurred, 'business_date' => $today, 'total_ugx' => $check['total_ugx'],
            'discount_ugx' => $check['discount_ugx'], 'discount_reason' => $sale['discount_reason'],
            'flags' => $check['flags'] === [] ? null : json_encode($check['flags']), 'synced_at' => $now,
        ]);
        if ($inserted === 0) {
            return $check['flags']; // a parallel push stored it first
        }

        foreach ($sale['lines'] as $i => $line) {
            $flags = $check['line_flags'][$i] === [] ? null : json_encode($check['line_flags'][$i]);
            DB::table('rc_sale_lines')->insert([
                'id' => $line['id'], 'shop_id' => $shop->id, 'sale_id' => $sale['id'], 'shop_product_id' => $line['shop_product_id'],
                'batch_id' => $line['batch_id'], 'qty_base_units' => $line['qty_base_units'], 'unit_price_ugx' => $line['unit_price_ugx'],
                'line_total_ugx' => $check['line_totals'][$i], 'flags' => $flags,
            ]);
            // The movement reuses the line's id, so the ledger row is as idempotent as the sale.
            DB::table('rc_stock_movements')->insert([
                'id' => $line['id'], 'shop_id' => $shop->id, 'batch_id' => $line['batch_id'], 'qty_base_units' => -$line['qty_base_units'],
                'kind' => 'sale', 'ref_type' => 'sale', 'ref_id' => $sale['id'], 'user_id' => $userId, 'staff_id' => $staffId, 'device_id' => $deviceId,
                'occurred_at' => $occurred, 'synced_at' => $now, 'flags' => $flags, 'created_at' => $now,
            ]);
        }

        if ($rx !== null) {
            // Encrypted by the model's casts; the sale's own id keeps it idempotent (unique sale_id).
            Prescription::query()->create([
                'shop_id' => $shop->id, 'sale_id' => $sale['id'], 'prescriber_name' => trim($rx['prescriber_name']),
                'prescriber_facility' => isset($rx['prescriber_facility']) ? trim((string) $rx['prescriber_facility']) : null,
                'patient_name' => trim($rx['patient_name']), 'issued_on' => $rx['issued_on'], 'user_id' => $userId, 'staff_id' => $staffId,
            ]);
        }

        foreach ($sale['payments'] as $i => $p) {
            DB::table('rc_payments')->insert([
                'id' => $p['id'], 'shop_id' => $shop->id, 'sale_id' => $sale['id'], 'method' => $p['method'],
                'amount_ugx' => $p['amount_ugx'], 'tendered_ugx' => $p['tendered_ugx'],
                'change_ugx' => $check['payments'][$i]['change_ugx'], 'reference' => $p['reference'],
            ]);
        }

        return $check['flags'];
    }

    /** @param  array<string, mixed>|null  $rx */
    private function rxComplete(?array $rx): bool
    {
        return $rx !== null && mb_strlen(trim((string) ($rx['prescriber_name'] ?? ''))) >= 2
            && mb_strlen(trim((string) ($rx['patient_name'] ?? ''))) >= 2 && ! empty($rx['issued_on']);
    }

    /**
     * Who sold and who owes. Unknown staff or customers from another shop are dropped and flagged;
     * the sale itself is still stored.
     *
     * @param  array{staff_id: ?string, discount_ugx: int, discount_reason: ?string, customer: ?array{id: string, name: string, phone: ?string}, payments: list<array{method: string}>}  $sale
     * @return array{0: ?string, 1: ?string, 2: list<string>}
     */
    private function people(Shop $shop, array $sale, int $discount): array
    {
        $flags = [];
        $staff = $sale['staff_id'] === null ? null : Staff::query()->find($sale['staff_id']);
        if ($sale['staff_id'] !== null && $staff === null) {
            $flags[] = 'unknown_staff';
        }

        if ($discount > 0) {
            // Staff on a paired phone have their own limit; owners have none. Signed-in members go by role.
            $limit = match (true) {
                $staff !== null => $staff->role === 'owner' ? PHP_INT_MAX : $staff->discount_limit_ugx,
                default => Roles::allows($this->context->role(), 'void-sale') ? PHP_INT_MAX : 0,
            };
            if ($discount > $limit) {
                $flags[] = 'discount_over_limit';
            }
            if (blank($sale['discount_reason'])) {
                $flags[] = 'discount_without_reason';
            }
        }

        $customerId = null;
        if ($sale['customer'] !== null) {
            $c = $sale['customer'];
            $found = Customer::query()->withoutGlobalScopes()->find($c['id']);
            if ($found !== null && $found->shop_id !== $shop->id) {
                $flags[] = 'unknown_customer';
            } else {
                DB::table('rc_customers')->insertOrIgnore(['id' => $c['id'], 'shop_id' => $shop->id, 'name' => $c['name'], 'phone' => $c['phone'], 'created_at' => now(), 'updated_at' => now()]);
                $customerId = $c['id'];
            }
        }
        $onCredit = in_array('credit', array_column($sale['payments'], 'method'), true);
        if ($onCredit && $customerId === null) {
            $flags[] = 'credit_without_customer';
        }

        return [$staff?->id, $customerId, $flags];
    }
}
