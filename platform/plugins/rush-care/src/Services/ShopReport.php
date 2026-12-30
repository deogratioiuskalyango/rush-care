<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\CashCount;
use Botble\RushCare\Domain\CreditBook;
use Botble\RushCare\Domain\ExpiryBuckets;
use Botble\RushCare\Support\ShopContext;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only numbers for the owner's Today page and the sales list. Every query filters on the
 * context's shop explicitly (query builder skips model scopes). Voided sales are left out of totals.
 */
class ShopReport
{
    public function __construct(private readonly ShopContext $context) {}

    private function shopId(): string
    {
        return $this->context->requireShopId();
    }

    private function liveSales(): Builder
    {
        return DB::table('rc_sales as s')
            ->where('s.shop_id', $this->shopId())
            ->whereNotExists(fn (Builder $q) => $q->from('rc_sale_voids as v')->whereColumn('v.sale_id', 's.id'));
    }

    /** @return array{total: int, count: int, voids: int, voided_ugx: int} */
    public function day(string $date): array
    {
        $live = $this->liveSales()->where('s.business_date', $date);
        $voided = DB::table('rc_sale_voids as v')->join('rc_sales as s', 's.id', '=', 'v.sale_id')
            ->where('v.shop_id', $this->shopId())->where('s.business_date', $date);

        return [
            'total' => (int) (clone $live)->sum('s.total_ugx'),
            'count' => (clone $live)->count(),
            'voids' => (clone $voided)->count(),
            'voided_ugx' => (int) (clone $voided)->sum('s.total_ugx'),
        ];
    }

    /**
     * Totals for the $days business days ending on $endDate, oldest first, zero-filled.
     *
     * @return list<array{date: string, total: int}>
     */
    public function series(string $endDate, int $days = 7): array
    {
        $end = new DateTimeImmutable($endDate);
        $start = $end->modify('-'.($days - 1).' days')->format('Y-m-d');
        $totals = $this->liveSales()->whereBetween('s.business_date', [$start, $endDate])
            ->groupBy('s.business_date')->selectRaw('s.business_date as d, SUM(s.total_ugx) as t')
            ->pluck('t', 'd');

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $end->modify("-{$i} days")->format('Y-m-d');
            $out[] = ['date' => $d, 'total' => (int) ($totals[$d] ?? 0)];
        }

        return $out;
    }

    /** @return Collection<int, object{name: string, qty: int, total: int, base_unit: string}&\stdClass> */
    public function topSellers(string $date, int $limit = 5): Collection
    {
        return $this->liveSales()->where('s.business_date', $date)
            ->join('rc_sale_lines as l', 'l.sale_id', '=', 's.id')
            ->join('rc_shop_products as sp', 'sp.id', '=', 'l.shop_product_id')
            ->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id')
            ->groupBy('sp.id', 'sp.local_name', 'p.name', 'p.base_unit')
            ->selectRaw('COALESCE(sp.local_name, p.name) as name, COALESCE(p.base_unit, \'unit\') as base_unit, SUM(l.qty_base_units) as qty, SUM(l.line_total_ugx) as total')
            ->orderByDesc('total')->limit($limit)->get()
            ->map(fn ($r) => (object) ['name' => (string) $r->name, 'qty' => (int) $r->qty, 'total' => (int) $r->total, 'base_unit' => (string) $r->base_unit]);
    }

    /** Value at cost of everything on the shelf that can still be sold (not expired, not blocked). */
    public function stockValue(string $today): int
    {
        return (int) DB::query()->fromSub($this->batchStock(), 'b')
            ->where('b.on_hand', '>', 0)->where('b.expiry_date', '>', $today)->whereNull('b.blocked_reason')
            ->sum(DB::raw('b.on_hand * b.unit_cost_ugx'));
    }

    /**
     * What the owner should act on, worst first.
     *
     * @return list<array{tone: string, kind: string, name: string, detail: string, qty: int|null}>
     */
    public function attention(string $today, int $limit = 8): array
    {
        $items = [];
        $batches = DB::query()->fromSub($this->batchStock(), 'b')->where('b.on_hand', '>', 0)->orderBy('b.expiry_date')->get();

        foreach ($batches as $b) {
            $days = ExpiryBuckets::daysLeft((string) $b->expiry_date, $today);
            if ($b->blocked_reason === 'recalled') {
                $items[] = ['tone' => 'danger', 'kind' => 'recalled', 'name' => (string) $b->name, 'detail' => (string) $b->batch_no, 'qty' => (int) $b->on_hand, 'rank' => 0];
            } elseif ($days <= 0) {
                $items[] = ['tone' => 'danger', 'kind' => 'expired', 'name' => (string) $b->name, 'detail' => (string) $b->batch_no, 'qty' => (int) $b->on_hand, 'rank' => 1];
            } elseif ($days <= 30) {
                $items[] = ['tone' => 'warn', 'kind' => 'expiring', 'name' => (string) $b->name, 'detail' => (string) $days, 'qty' => (int) $b->on_hand, 'rank' => 3];
            }
        }

        $sellable = DB::query()->fromSub($this->batchStock(), 'b')
            ->where('b.expiry_date', '>', $today)->whereNull('b.blocked_reason')
            ->groupBy('b.shop_product_id')->selectRaw('b.shop_product_id, SUM(b.on_hand) as on_hand')->pluck('on_hand', 'shop_product_id');
        $products = DB::table('rc_shop_products as sp')->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id')
            ->where('sp.shop_id', $this->shopId())->where('sp.active', true)
            ->get(['sp.id', 'sp.reorder_level', DB::raw('COALESCE(sp.local_name, p.name) as name')]);
        foreach ($products as $p) {
            $left = (int) ($sellable[$p->id] ?? 0);
            if ($left <= 0) {
                $items[] = ['tone' => 'danger', 'kind' => 'out', 'name' => (string) $p->name, 'detail' => '', 'qty' => 0, 'rank' => 2];
            } elseif ($left <= (int) $p->reorder_level) {
                $items[] = ['tone' => 'warn', 'kind' => 'low', 'name' => (string) $p->name, 'detail' => '', 'qty' => $left, 'rank' => 4];
            }
        }

        $flagged = DB::table('rc_sales')->where('shop_id', $this->shopId())->whereNotNull('flags')
            ->where('business_date', '>', (new DateTimeImmutable($today))->modify('-7 days')->format('Y-m-d'))
            ->whereRaw('JSON_LENGTH(flags) > 0')->count();
        if ($flagged > 0) {
            $items[] = ['tone' => 'warn', 'kind' => 'flagged', 'name' => '', 'detail' => '', 'qty' => $flagged, 'rank' => 5];
        }

        usort($items, fn ($a, $b) => $a['rank'] <=> $b['rank']);

        return array_map(fn ($i) => array_diff_key($i, ['rank' => true]), array_slice($items, 0, $limit));
    }

    /**
     * Sales on a business day, newest first, with how they were paid and whether they were voided.
     *
     * @return Collection<int, \stdClass>
     */
    public function salesOn(string $date): Collection
    {
        return DB::table('rc_sales as s')->where('s.shop_id', $this->shopId())->where('s.business_date', $date)
            ->leftJoin('rc_sale_voids as v', 'v.sale_id', '=', 's.id')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('rc_staff as st', 'st.id', '=', 's.staff_id')
            ->orderByDesc('s.occurred_at')
            ->get([
                's.id', 's.occurred_at', 's.total_ugx', 's.flags', 'v.reason as void_reason', 'v.occurred_at as voided_at',
                DB::raw('COALESCE(st.name, TRIM(CONCAT(COALESCE(u.first_name, \'\'), \' \', COALESCE(u.last_name, \'\')))) as seller'),
                DB::raw('(SELECT GROUP_CONCAT(DISTINCT pm.method) FROM rc_payments pm WHERE pm.sale_id = s.id) as methods'),
                DB::raw('(SELECT COUNT(*) FROM rc_sale_lines sl WHERE sl.sale_id = s.id) as line_count'),
            ]);
    }

    public function batchOnHand(string $batchId): int
    {
        return (int) DB::table('rc_stock_movements')->where('shop_id', $this->shopId())->where('batch_id', $batchId)->sum('qty_base_units');
    }

    public function shopTimezone(): string
    {
        return (string) (DB::table('rc_shops')->where('id', $this->shopId())->value('timezone') ?: 'Africa/Kampala');
    }

    /**
     * UTC start and end of a business day, for tables that only have occurred_at.
     *
     * @return array{0: string, 1: string}
     */
    private function dayRange(string $date): array
    {
        $tz = new DateTimeZone($this->shopTimezone());
        $start = (new DateTimeImmutable($date.' 00:00:00', $tz))->setTimezone(new DateTimeZone('UTC'));

        return [$start->format('Y-m-d H:i:s'), $start->modify('+1 day')->format('Y-m-d H:i:s')];
    }

    /** Cash that should be in the drawer: cash kept on live sales + cash credit repayments that day. */
    public function cashExpected(string $date): int
    {
        $kept = $this->liveSales()->where('s.business_date', $date)->join('rc_payments as pm', 'pm.sale_id', '=', 's.id')
            ->where('pm.method', 'cash')->pluck('pm.amount_ugx')->map(fn ($v) => (int) $v)->all();
        $repaid = DB::table('rc_credit_repayments')->where('shop_id', $this->shopId())->where('business_date', $date)
            ->where('method', 'cash')->pluck('amount_ugx')->map(fn ($v) => (int) $v)->all();

        return CashCount::expected($kept, $repaid);
    }

    /** The latest count for the day, or null. */
    public function cashCount(string $date): ?\stdClass
    {
        return DB::table('rc_cash_counts')->where('shop_id', $this->shopId())->where('business_date', $date)->orderByDesc('occurred_at')->first();
    }

    /** @return array<string, int> amount per payment method on live sales */
    public function byMethod(string $date): array
    {
        return $this->liveSales()->where('s.business_date', $date)->join('rc_payments as pm', 'pm.sale_id', '=', 's.id')
            ->groupBy('pm.method')->selectRaw('pm.method, SUM(pm.amount_ugx) as t')->pluck('t', 'method')->map(fn ($v) => (int) $v)->all();
    }

    /** @return Collection<int, object{seller: string, count: int, total: int, discounts: int}&\stdClass> */
    public function perAttendant(string $date): Collection
    {
        return $this->liveSales()->where('s.business_date', $date)
            ->leftJoin('rc_staff as st', 'st.id', '=', 's.staff_id')->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->groupBy('seller')
            ->selectRaw("COALESCE(st.name, NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))), ''), '?') as seller, COUNT(*) as n, SUM(s.total_ugx) as t, SUM(s.discount_ugx) as d")
            ->orderByDesc('t')->get()
            ->map(fn ($r) => (object) ['seller' => (string) $r->seller, 'count' => (int) $r->n, 'total' => (int) $r->t, 'discounts' => (int) $r->d]);
    }

    public function creditBalance(string $customerId): int
    {
        $credited = $this->liveSales()->where('s.customer_id', $customerId)->join('rc_payments as pm', 'pm.sale_id', '=', 's.id')
            ->where('pm.method', 'credit')->sum('pm.amount_ugx');
        $repaid = DB::table('rc_credit_repayments')->where('shop_id', $this->shopId())->where('customer_id', $customerId)->sum('amount_ugx');

        return CreditBook::balance([(int) $credited], [(int) $repaid]);
    }

    /**
     * Every customer who has ever bought on credit, biggest balance first.
     *
     * @return Collection<int, \stdClass> id, name, phone, consent, owed, last_credit
     */
    public function creditList(): Collection
    {
        $credited = $this->liveSales()->join('rc_payments as pm', 'pm.sale_id', '=', 's.id')->where('pm.method', 'credit')
            ->groupBy('s.customer_id')->selectRaw('s.customer_id, SUM(pm.amount_ugx) as t, MAX(s.business_date) as last')->get()->keyBy('customer_id');
        $repaid = DB::table('rc_credit_repayments')->where('shop_id', $this->shopId())->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(amount_ugx) as t')->pluck('t', 'customer_id');

        /** @var Collection<int, \stdClass> $rows */
        $rows = DB::table('rc_customers')->where('shop_id', $this->shopId())->whereIn('id', $credited->keys()->filter()->all())
            ->get(['id', 'name', 'phone', 'consent_sms_at'])
            ->map(fn ($c) => (object) [
                'id' => (string) $c->id, 'name' => (string) $c->name, 'phone' => $c->phone === null ? null : (string) $c->phone, 'consent' => $c->consent_sms_at !== null,
                'owed' => CreditBook::balance([(int) $credited[$c->id]->t], [(int) ($repaid[$c->id] ?? 0)]),
                'last_credit' => $credited[$c->id]->last === null ? null : (string) $credited[$c->id]->last,
            ])
            ->sortByDesc('owed')->values();

        return $rows;
    }

    /** @return Collection<int, \stdClass> batches with stock that expire within $days (not yet expired), soonest first */
    public function expiring(string $today, int $days = 90): Collection
    {
        $until = (new DateTimeImmutable($today))->modify("+{$days} days")->format('Y-m-d');

        return DB::query()->fromSub($this->batchStock(), 'b')->where('b.on_hand', '>', 0)
            ->where('b.expiry_date', '>', $today)->where('b.expiry_date', '<=', $until)->orderBy('b.expiry_date')->get();
    }

    /**
     * Who did what, newest first. Filters: day (business date), actor (user id or staff id).
     *
     * @return Collection<int, \stdClass>
     */
    public function auditLog(?string $date, ?string $actor, int $limit = 200): Collection
    {
        $q = DB::table('rc_audit_log as a')->where('a.shop_id', $this->shopId())
            ->leftJoin('users as u', fn ($j) => $j->on(DB::raw('CAST(u.id AS CHAR)'), '=', 'a.actor_id')->where('a.actor_type', 'user'))
            ->leftJoin('rc_staff as st', fn ($j) => $j->on('st.id', '=', 'a.actor_id')->where('a.actor_type', 'staff'))
            ->orderByDesc('a.occurred_at')->limit($limit)
            ->select(['a.*', DB::raw("COALESCE(st.name, NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))), ''), a.actor_type) as actor_name")]);
        if ($date !== null) {
            $q->whereBetween('a.occurred_at', $this->dayRange($date));
        }
        if ($actor !== null) {
            $q->where('a.actor_id', $actor);
        }

        return $q->get();
    }

    /**
     * Sales events are on the sales themselves, not in rc_audit_log: one row per sale or void, merged with the log.
     *
     * @return Collection<int, \stdClass>
     */
    public function activity(?string $date, ?string $actor): Collection
    {
        $date ??= BusinessDate::of(now(), $this->shopTimezone());
        $sales = DB::table('rc_sales as s')->where('s.shop_id', $this->shopId())->where('s.business_date', $date)
            ->leftJoin('rc_staff as st', 'st.id', '=', 's.staff_id')->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->when($actor !== null, fn ($q) => $q->where(fn ($w) => $w->where('s.staff_id', $actor)->orWhere(DB::raw('CAST(s.user_id AS CHAR)'), $actor)))
            ->get(['s.id as subject_id', 's.occurred_at', 's.total_ugx', 's.discount_ugx', 's.discount_reason', 's.flags',
                DB::raw("COALESCE(st.name, NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))), ''), '?') as actor_name")])
            ->map(fn ($r) => (object) ['action' => 'sale', 'occurred_at' => $r->occurred_at, 'actor_name' => $r->actor_name, 'subject_id' => $r->subject_id,
                'after' => json_encode(['total' => (int) $r->total_ugx, 'discount' => (int) $r->discount_ugx, 'reason' => $r->discount_reason, 'flags' => json_decode((string) $r->flags, true) ?: []])]);
        $voids = DB::table('rc_sale_voids as v')->where('v.shop_id', $this->shopId())->whereBetween('v.occurred_at', $this->dayRange($date))
            ->join('rc_sales as s', 's.id', '=', 'v.sale_id')->leftJoin('users as u', 'u.id', '=', 'v.user_id')
            ->when($actor !== null, fn ($q) => $q->where(DB::raw('CAST(v.user_id AS CHAR)'), $actor))
            ->get(['v.sale_id as subject_id', 'v.occurred_at', 'v.reason', 's.total_ugx', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as actor_name")])
            ->map(fn ($r) => (object) ['action' => 'sale.void', 'occurred_at' => $r->occurred_at, 'actor_name' => $r->actor_name, 'subject_id' => $r->subject_id,
                'after' => json_encode(['total' => (int) $r->total_ugx, 'reason' => $r->reason])]);

        return $this->auditLog($date, $actor)->concat($sales)->concat($voids)
            ->sortByDesc(fn ($r) => (string) $r->occurred_at)->values();
    }

    /**
     * Everything EveningSummary::build needs for one business day.
     *
     * @return array<string, mixed>
     */
    public function summaryInput(string $date, string $shopName): array
    {
        $day = $this->day($date);
        $live = $this->liveSales()->where('s.business_date', $date);
        $count = $this->cashCount($date);
        [$from, $to] = $this->dayRange($date);
        $lastSync = max(
            (string) DB::table('rc_sales')->where('shop_id', $this->shopId())->max('synced_at'),
            (string) DB::table('rc_devices')->where('shop_id', $this->shopId())->whereNull('revoked_at')->max('last_seen_at'),
        );

        return [
            'shop' => $shopName, 'date' => $date, 'timezone' => $this->shopTimezone(),
            'sales' => ['count' => $day['count'], 'total' => $day['total']],
            'by_method' => $this->byMethod($date),
            'cash_expected' => $this->cashExpected($date),
            'cash_counted' => $count === null ? null : (int) $count->counted_ugx,
            'voids' => ['count' => $day['voids'], 'total' => $day['voided_ugx']],
            'discounts' => ['count' => (clone $live)->where('s.discount_ugx', '>', 0)->count(), 'total' => (int) (clone $live)->sum('s.discount_ugx')],
            'adjustments' => DB::table('rc_stock_movements')->where('shop_id', $this->shopId())->whereIn('kind', ['adjust', 'expire'])->whereBetween('occurred_at', [$from, $to])->count(),
            'low_stock' => array_values(array_map(fn ($i) => $i['name'], array_filter($this->attention($date, 50), fn ($i) => in_array($i['kind'], ['out', 'low'], true)))),
            'expiring_90' => $this->expiring($date)->count(),
            'credit_owed' => (int) $this->creditList()->sum('owed'),
            'antimicrobial_sales' => (clone $live)->whereExists(fn (Builder $q) => $q->from('rc_sale_lines as l')
                ->join('rc_shop_products as sp', 'sp.id', '=', 'l.shop_product_id')->join('rc_products as p', 'p.id', '=', 'sp.product_id')
                ->whereColumn('l.sale_id', 's.id')->where('p.is_antimicrobial', true))->count(),
            'oversold' => (clone $live)->whereRaw("JSON_CONTAINS(COALESCE(s.flags, '[]'), '\"oversold\"')")->count(),
            'last_sync' => $lastSync === '' ? null : (new DateTimeImmutable($lastSync, new DateTimeZone('UTC')))->format(DATE_ATOM),
        ];
    }

    /** On hand per batch with its product name; the base query for stock numbers. */
    private function batchStock(): Builder
    {
        return DB::table('rc_batches as b')
            ->join('rc_shop_products as sp', 'sp.id', '=', 'b.shop_product_id')
            ->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id')
            ->leftJoin('rc_stock_movements as m', 'm.batch_id', '=', 'b.id')
            ->where('b.shop_id', $this->shopId())
            ->groupBy('b.id', 'b.shop_product_id', 'b.batch_no', 'b.expiry_date', 'b.unit_cost_ugx', 'b.blocked_reason', 'sp.local_name', 'p.name')
            ->select([
                'b.id', 'b.shop_product_id', 'b.batch_no', 'b.expiry_date', 'b.unit_cost_ugx', 'b.blocked_reason',
                DB::raw('COALESCE(sp.local_name, p.name) as name'),
                DB::raw('COALESCE(SUM(m.qty_base_units), 0) as on_hand'),
            ]);
    }
}
