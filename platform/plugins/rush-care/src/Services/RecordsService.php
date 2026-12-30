<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\ControlledRegister;
use Botble\RushCare\Models\Prescription;
use Botble\RushCare\Support\ShopContext;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Records an inspector or the owner may ask for, by date range in shop time: purchases, sales,
 * prescriptions, the controlled drugs register and stock removed as expired or destroyed.
 * Each method returns [headings, rows] so CSV and PDF share one source.
 */
class RecordsService
{
    public const TYPES = ['purchases', 'sales', 'prescriptions', 'controlled', 'removed'];

    public function __construct(private readonly ShopContext $context, private readonly ShopReport $report) {}

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    public function build(string $type, string $from, string $to): array
    {
        return match ($type) {
            'purchases' => $this->purchases($from, $to),
            'sales' => $this->sales($from, $to),
            'prescriptions' => $this->prescriptions($from, $to),
            'controlled' => $this->controlled($from, $to),
            'removed' => $this->removed($from, $to),
            default => throw new \InvalidArgumentException('Unknown record type'),
        };
    }

    /** @return array{0: string, 1: string} UTC bounds for [from 00:00, to+1 00:00) in shop time */
    private function range(string $from, string $to): array
    {
        $tz = new DateTimeZone($this->report->shopTimezone());
        $utc = new DateTimeZone('UTC');

        return [
            (new DateTimeImmutable($from.' 00:00:00', $tz))->setTimezone($utc)->format('Y-m-d H:i:s'),
            (new DateTimeImmutable($to.' 00:00:00', $tz))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }

    private function local(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($this->report->shopTimezone()))->format('Y-m-d H:i');
    }

    private function movements(): Builder
    {
        return DB::table('rc_stock_movements as m')->where('m.shop_id', $this->context->requireShopId())
            ->join('rc_batches as b', 'b.id', '=', 'm.batch_id')
            ->join('rc_shop_products as sp', 'sp.id', '=', 'b.shop_product_id')
            ->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id');
    }

    private const NAME = 'COALESCE(sp.local_name, p.name) as name';

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function purchases(string $from, string $to): array
    {
        [$a, $b] = $this->range($from, $to);
        $rows = $this->movements()->where('m.kind', 'receive')->where('m.occurred_at', '>=', $a)->where('m.occurred_at', '<', $b)
            ->leftJoin('rc_suppliers as su', 'su.id', '=', 'b.supplier_id')
            ->orderBy('m.occurred_at')
            ->get(['m.occurred_at', DB::raw(self::NAME), 'b.batch_no', 'b.expiry_date', 'm.qty_base_units', 'b.unit_cost_ugx', 'su.name as supplier']);

        return [['Date', 'Product', 'Batch', 'Expiry', 'Quantity (units)', 'Unit cost (UGX)', 'Total cost (UGX)', 'Supplier'],
            $rows->map(fn ($r) => [$this->local($r->occurred_at), (string) $r->name, (string) $r->batch_no, (string) $r->expiry_date,
                (int) $r->qty_base_units, (int) $r->unit_cost_ugx, (int) $r->qty_base_units * (int) $r->unit_cost_ugx, (string) ($r->supplier ?? '')])->all()];
    }

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function sales(string $from, string $to): array
    {
        $rows = DB::table('rc_sale_lines as l')->where('l.shop_id', $this->context->requireShopId())
            ->join('rc_sales as s', 's.id', '=', 'l.sale_id')->whereBetween('s.business_date', [$from, $to])
            ->join('rc_batches as b', 'b.id', '=', 'l.batch_id')
            ->join('rc_shop_products as sp', 'sp.id', '=', 'l.shop_product_id')
            ->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id')
            ->leftJoin('rc_sale_voids as v', 'v.sale_id', '=', 's.id')
            ->orderBy('s.occurred_at')
            ->get(['s.id', 's.occurred_at', DB::raw(self::NAME), 'b.batch_no', 'l.qty_base_units', 'l.line_total_ugx', 'v.id as void_id']);

        return [['Date', 'Receipt', 'Product', 'Batch', 'Quantity (units)', 'Amount (UGX)', 'Voided'],
            $rows->map(fn ($r) => [$this->local($r->occurred_at), strtoupper(substr(str_replace('-', '', $r->id), -6)), (string) $r->name, (string) $r->batch_no,
                (int) $r->qty_base_units, (int) $r->line_total_ugx, $r->void_id ? 'Yes' : ''])->all()];
    }

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function prescriptions(string $from, string $to): array
    {
        $rxs = Prescription::query()->join('rc_sales as s', 's.id', '=', 'rc_prescriptions.sale_id')
            ->whereBetween('s.business_date', [$from, $to])->orderBy('s.occurred_at')
            ->get(['rc_prescriptions.*', 's.occurred_at as sold_at']);
        $items = DB::table('rc_sale_lines as l')->whereIn('l.sale_id', $rxs->pluck('sale_id'))
            ->join('rc_shop_products as sp', 'sp.id', '=', 'l.shop_product_id')->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id')
            ->get(['l.sale_id', DB::raw(self::NAME), 'l.qty_base_units'])->groupBy('sale_id');

        return [['Date sold', 'Receipt', 'Prescription date', 'Prescriber', 'Facility', 'Patient', 'Items'],
            $rxs->map(fn (Prescription $r) => [
                $this->local((string) $r->getAttribute('sold_at')), strtoupper(substr(str_replace('-', '', $r->sale_id), -6)), $r->issued_on->toDateString(),
                $r->prescriber_name, (string) $r->prescriber_facility, $r->patient_name,
                ($items[$r->sale_id] ?? collect())->map(fn ($i) => $i->name.' × '.$i->qty_base_units)->implode('; '),
            ])->all()];
    }

    /**
     * One block per Class A product: opening balance, every movement, running balance.
     *
     * @return array{0: list<string>, 1: list<list<string|int>>}
     */
    private function controlled(string $from, string $to): array
    {
        [$a, $b] = $this->range($from, $to);
        $out = [];
        $products = DB::table('rc_shop_products as sp')->where('sp.shop_id', $this->context->requireShopId())
            ->join('rc_products as p', 'p.id', '=', 'sp.product_id')->where('p.drug_class', 'A')
            ->orderBy('p.name')->get(['sp.id', DB::raw(self::NAME), 'p.base_unit']);
        foreach ($products as $prod) {
            $base = fn () => $this->movements()->where('sp.id', $prod->id);
            $opening = (int) $base()->where('m.occurred_at', '<', $a)->sum('m.qty_base_units');
            $moves = $base()->where('m.occurred_at', '>=', $a)->where('m.occurred_at', '<', $b)->orderBy('m.occurred_at')->orderBy('m.id')
                ->get(['m.occurred_at', 'm.kind', 'm.ref_id', 'b.batch_no', 'm.qty_base_units'])
                ->map(fn ($m) => ['occurred_at' => $this->local($m->occurred_at), 'kind' => (string) $m->kind,
                    'ref' => $m->ref_id ? strtoupper(substr(str_replace('-', '', (string) $m->ref_id), -6)) : '', 'batch_no' => (string) $m->batch_no, 'qty' => (int) $m->qty_base_units])->all();
            $out[] = [(string) $prod->name, 'Opening balance', '', '', '', '', $opening];
            foreach (ControlledRegister::rows($opening, $moves) as $r) {
                $out[] = [(string) $prod->name, $r['occurred_at'], $r['kind'], $r['ref'], $r['batch_no'], $r['in'] ?: ($r['out'] ? -$r['out'] : 0), $r['balance']];
            }
        }

        return [['Product', 'Date', 'Movement', 'Receipt / ref', 'Batch', 'In (+) / out (−) units', 'Balance (units)'], $out];
    }

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function removed(string $from, string $to): array
    {
        [$a, $b] = $this->range($from, $to);
        $rows = $this->movements()->whereIn('m.kind', ['expire', 'adjust'])->where('m.qty_base_units', '<', 0)
            ->where(fn ($q) => $q->where('m.kind', 'expire')->orWhere('m.reason_code', 'breakage'))
            ->where('m.occurred_at', '>=', $a)->where('m.occurred_at', '<', $b)->orderBy('m.occurred_at')
            ->get(['m.occurred_at', DB::raw(self::NAME), 'b.batch_no', 'b.expiry_date', 'm.qty_base_units', 'm.reason_code', 'b.unit_cost_ugx']);

        return [['Date', 'Product', 'Batch', 'Expiry', 'Quantity removed (units)', 'Reason', 'Cost value (UGX)'],
            $rows->map(fn ($r) => [$this->local($r->occurred_at), (string) $r->name, (string) $r->batch_no, (string) $r->expiry_date,
                -(int) $r->qty_base_units, $r->reason_code === 'breakage' ? 'Broken or damaged' : 'Expired', -(int) $r->qty_base_units * (int) $r->unit_cost_ugx])->all()];
    }
}
