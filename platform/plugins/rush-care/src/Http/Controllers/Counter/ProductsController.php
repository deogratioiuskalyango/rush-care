<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Services\ShopCatalogService;
use Botble\RushCare\Services\StockService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/** What this shop sells and its prices. Owner, pharmacist and admin only. */
class ProductsController extends Controller
{
    private const MONEY = ['required', 'integer', 'min:1', 'max:100000000'];

    public function __construct(private StockService $stock, private ShopCatalogService $catalog) {}

    public function index(Request $request): View
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);
        $shop = $this->stock->shop();

        $items = ShopProduct::query()->with('product.packUnits')->get()
            ->sortBy(fn (ShopProduct $i) => [! $i->active, mb_strtolower($i->displayName())])->values();

        // shortcut: the whole master list goes into one <select>; switch to a search box past ~2,000 products.
        $taken = $items->pluck('product_id')->filter()->all();
        $master = Product::query()->whereNotIn('id', $taken)->orderBy('name')->get(['id', 'name', 'drug_class'])
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'blocked' => DrugClassPolicy::blockReason($shop->outlet_type, $p->drug_class)]);

        return view('plugins/rush-care::counter.products', [
            'shop' => $shop, 'items' => $items, 'master' => $master, 'canManageStock' => true,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);
        $data = $request->validate([
            'kind' => ['required', 'in:master,local'],
            'product_id' => ['required_if:kind,master', 'nullable', 'uuid'],
            'local_name' => ['required_if:kind,local', 'nullable', 'string', 'min:2', 'max:200'],
            'not_medicine' => ['accepted_if:kind,local'],
            'price' => self::MONEY,
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], [], trans('plugins/rush-care::counter.products.fields'));

        try {
            $item = $data['kind'] === 'master'
                ? $this->catalog->addMaster(Product::query()->findOrFail($data['product_id']), (int) $data['price'], [], (int) ($data['reorder_level'] ?? 0), (int) auth()->id())
                : $this->catalog->addLocal((string) $data['local_name'], (int) $data['price'], (int) ($data['reorder_level'] ?? 0), (int) auth()->id());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('rush-care.counter.product', $item->id)
            ->with('status', trans('plugins/rush-care::counter.products.added', ['name' => $item->load('product')->displayName()]));
    }

    public function edit(string $item): View
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);

        return view('plugins/rush-care::counter.product', [
            'shop' => $this->stock->shop(), 'item' => ShopProduct::query()->with('product.packUnits')->findOrFail($item), 'canManageStock' => true,
        ]);
    }

    public function update(Request $request, string $item): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);
        $model = ShopProduct::query()->with('product.packUnits')->findOrFail($item);
        $data = $request->validate([
            'price' => self::MONEY,
            'pack_prices' => ['nullable', 'array'],
            'pack_prices.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'active' => ['nullable', 'boolean'],
        ], [], trans('plugins/rush-care::counter.products.fields'));

        $packs = array_map('intval', array_filter((array) ($data['pack_prices'] ?? []), fn ($v) => $v !== null && $v !== ''));
        $this->catalog->update($model, (int) $data['price'], $packs, (int) ($data['reorder_level'] ?? 0), $request->boolean('active'), (int) auth()->id());

        return redirect()->route('rush-care.counter.products')->with('status', trans('plugins/rush-care::counter.products.saved', ['name' => $model->displayName()]));
    }
}
