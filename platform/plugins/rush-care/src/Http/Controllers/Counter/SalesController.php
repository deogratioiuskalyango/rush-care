<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\Payment;
use Botble\RushCare\Models\Prescription;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\SaleVoid;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\PrescriptionService;
use Botble\RushCare\Services\SaleVoidService;
use Botble\RushCare\Services\ShopReport;
use Botble\RushCare\Support\ShopContext;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Synced sales for a day, one sale with its receipt, and voiding it. */
class SalesController extends Controller
{
    public function __construct(private readonly ShopContext $context) {}

    public function index(Request $request, ShopReport $report): View
    {
        $shop = Shop::query()->findOrFail($this->context->requireShopId());
        $today = BusinessDate::of(now(), $shop->timezone);
        $date = $request->string('date')->toString();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $today) {
            $date = $today;
        }

        return view('plugins/rush-care::counter.sales', [
            'shop' => $shop, 'date' => $date, 'today' => $today, 'sales' => $report->salesOn($date),
            'day' => $report->day($date), 'canManageStock' => $this->canVoid(),
        ]);
    }

    public function show(Request $request, string $sale, PrescriptionService $rx): View
    {
        $shop = Shop::query()->findOrFail($this->context->requireShopId());
        $row = Sale::query()->findOrFail($sale);
        $lines = DB::table('rc_sale_lines as l')->where('l.sale_id', $row->id)->where('l.shop_id', $shop->id)
            ->join('rc_shop_products as sp', 'sp.id', '=', 'l.shop_product_id')
            ->leftJoin('rc_products as p', 'p.id', '=', 'sp.product_id')
            ->join('rc_batches as b', 'b.id', '=', 'l.batch_id')
            ->get(['l.qty_base_units', 'l.unit_price_ugx', 'l.line_total_ugx', 'b.batch_no', DB::raw('COALESCE(sp.local_name, p.name) as name'), DB::raw("COALESCE(p.base_unit, 'unit') as base_unit")]);

        $prescription = Gate::allows('rc.view-prescriptions') ? Prescription::query()->where('sale_id', $row->id)->first() : null;
        if ($prescription) {
            $rx->viewed($prescription, (int) $request->user()?->getAuthIdentifier());
        }

        return view('plugins/rush-care::counter.sale', [
            'shop' => $shop, 'sale' => $row, 'lines' => $lines, 'prescription' => $prescription,
            'payments' => Payment::query()->where('sale_id', $row->id)->get(),
            'void' => SaleVoid::query()->where('sale_id', $row->id)->first(),
            'canVoid' => $this->canVoid(), 'canManageStock' => $this->canVoid(),
        ]);
    }

    public function void(Request $request, string $sale, SaleVoidService $voids): RedirectResponse
    {
        abort_unless($this->canVoid(), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], [],
            ['reason' => trans('plugins/rush-care::counter.sales.void_reason')]);
        $row = Sale::query()->findOrFail($sale);

        try {
            $voids->void($row, trim($data['reason']), (int) $request->user()?->getAuthIdentifier());
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => trans('plugins/rush-care::counter.sales.errors.'.$e->getMessage())]);
        }

        return redirect()->route('rush-care.counter.sale', $row->id)->with('status', trans('plugins/rush-care::counter.sales.voided_ok'));
    }

    private function canVoid(): bool
    {
        return Gate::allows('rc.void-sale');
    }
}
