<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Domain\BatchRules;
use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Domain\ExpiryBuckets;
use Botble\RushCare\Domain\PackUnits;
use Botble\RushCare\Http\Requests\StockInRequest;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Services\StockService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class StockController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(): View
    {
        $shop = $this->stock->shop();
        $today = now('Africa/Kampala')->toDateString();
        $onHand = $this->stock->onHandByBatch();

        $rows = ShopProduct::query()->with(['product', 'batches'])->where('active', true)->get()->toBase()
            ->map(fn (ShopProduct $item): array => $this->row($item, $shop, $today, $onHand))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('plugins/rush-care::counter.stock', [
            'shop' => $shop, 'rows' => $rows, 'totalValue' => $rows->sum('value'), 'canManageStock' => $this->canManage(),
        ]);
    }

    public function create(): View
    {
        abort_unless($this->canManage(), 403);

        $items = ShopProduct::query()->with('product.packUnits')->where('active', true)->get()
            ->sortBy(fn (ShopProduct $i) => $i->displayName(), SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('plugins/rush-care::counter.stock-in', [
            'shop' => $this->stock->shop(), 'items' => $items, 'canManageStock' => true,
        ]);
    }

    public function store(StockInRequest $request): RedirectResponse
    {
        /** @var array{shop_product_id: string, batch_no: string, expiry_date: string, pack: string, qty: int, pack_cost_ugx: int, supplier?: ?string} $data */
        $data = $request->validated();
        $data['qty'] = (int) $data['qty'];
        $data['pack_cost_ugx'] = (int) $data['pack_cost_ugx'];
        $data['batch_no'] = strtoupper(trim($data['batch_no']));

        try {
            $movement = $this->stock->receive($data, (int) $request->user()?->getAuthIdentifier());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        $item = ShopProduct::query()->with('product')->findOrFail($data['shop_product_id']);
        if (filled($request->input('barcode')) && $item->barcode !== $request->input('barcode')) {
            $item->barcode = (string) $request->input('barcode');
            $item->save();
        }
        $unit = $item->product !== null ? $item->product->base_unit : (string) trans('plugins/rush-care::counter.sell.unit');
        $perPack = intdiv($movement->qty_base_units, $data['qty']);

        return redirect()->route('rush-care.counter.stock-in')->with('status', trans('plugins/rush-care::counter.stock_in.saved', [
            'qty' => PackUnits::label($data['qty'], $data['pack'] === 'unit' ? $unit : $data['pack'], $perPack, $unit),
            'batch' => $data['batch_no'],
        ]));
    }

    /**
     * One stock-list row: sellable count, badges and batches.
     *
     * @param  Collection<string, int>  $onHand
     * @return array<string, mixed>
     */
    private function row(ShopProduct $item, Shop $shop, string $today, Collection $onHand): array
    {
        $batches = $item->batches->toBase()->sortBy(fn (Batch $b) => $b->expiry_date->toDateString())->map(function (Batch $b) use ($shop, $item, $today, $onHand): array {
            $expiry = $b->expiry_date->toDateString();
            $check = BatchRules::check([
                'outlet_type' => $shop->outlet_type, 'drug_class' => $item->drugClass(),
                'expiry_date' => $expiry, 'blocked_reason' => $b->blocked_reason, 'today' => $today,
            ]);

            return [
                'id' => $b->id, 'batch_no' => $b->batch_no, 'expiry' => $b->expiry_date, 'on_hand' => (int) ($onHand[$b->id] ?? 0),
                'unit_cost' => $b->unit_cost_ugx, 'reason' => $check['reason'],
                'bucket' => ExpiryBuckets::bucket($expiry, $today), 'days' => ExpiryBuckets::daysLeft($expiry, $today),
            ];
        })->filter(fn (array $b) => $b['on_hand'] !== 0)->values();

        $sellable = $batches->whereNull('reason')->sum('on_hand');
        $classBlock = DrugClassPolicy::blockReason($shop->outlet_type, $item->drugClass());

        return [
            'name' => $item->displayName(),
            'detail' => trim(($item->product->strength ?? '').' · '.($item->product->form ?? ''), ' ·'),
            'unit' => $item->product !== null ? $item->product->base_unit : (string) trans('plugins/rush-care::counter.sell.unit'),
            'class' => $item->drugClass(), 'class_block' => $classBlock,
            'antimicrobial' => (bool) ($item->product->is_antimicrobial ?? false),
            'on_hand' => $batches->sum('on_hand'), 'sellable' => $sellable,
            'low' => $sellable > 0 && $sellable <= $item->reorder_level,
            'value' => $batches->sum(fn ($b) => max(0, $b['on_hand']) * $b['unit_cost']),
            'batches' => $batches,
        ];
    }

    private function canManage(): bool
    {
        return Gate::allows('rc.manage-stock');
    }
}
