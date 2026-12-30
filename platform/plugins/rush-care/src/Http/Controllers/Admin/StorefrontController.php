<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Domain\Roles;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StorefrontLink;
use Botble\RushCare\Services\StorefrontStock;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Website stock: tie each website product to what the storefront shop holds. */
class StorefrontController extends BaseController
{
    public function __construct(private ShopContext $context, private StorefrontStock $stock) {}

    public function index(Request $request): View
    {
        $this->pageTitle(__('Website stock'));
        $shopId = StorefrontStock::shopId();
        $shop = $shopId === null ? null : Shop::query()->find($shopId);
        if ($shop === null) {
            return view('plugins/rush-care::admin.storefront.index', ['shop' => null, 'shops' => Shop::query()->orderBy('name')->get(['id', 'name'])]);
        }

        $q = trim((string) $request->query('q', ''));
        $products = DB::table('ec_products')->where('is_variation', 0)
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.$q.'%'))
            ->orderBy('name')->paginate(25, ['id', 'name', 'price', 'quantity', 'stock_status'])->withQueryString();

        [$links, $items, $sellable] = $this->context->within($shop->id, Roles::OWNER, function () use ($products): array {
            $links = StorefrontLink::query()->whereIn('ec_product_id', collect($products->items())->pluck('id')->all())->get()->keyBy('ec_product_id');
            $items = ShopProduct::query()->with('product')->where('active', true)->get()->sortBy(fn (ShopProduct $i) => $i->displayName())->values();

            return [$links, $items, $this->stock->sellable($items->pluck('id')->all())];
        });

        return view('plugins/rush-care::admin.storefront.index', compact('shop', 'products', 'links', 'items', 'sellable', 'q'));
    }

    public function link(Request $request, int $product): RedirectResponse
    {
        $shopId = StorefrontStock::shopId();
        abort_if($shopId === null || ! DB::table('ec_products')->where('id', $product)->exists(), 404);

        $data = $request->validate([
            'shop_product_id' => ['nullable', 'uuid', Rule::exists('rc_shop_products', 'id')->where('shop_id', $shopId)],
            'base_units_per_item' => ['required_with:shop_product_id', 'nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        // Orders carry the size's own id, not the parent's, so a product with sizes can't share one link.
        if (filled($data['shop_product_id'] ?? null) && DB::table('ec_product_variations')->where('configurable_product_id', $product)->exists()) {
            return back()->with('rc_err', __('This product has sizes or variants. Website stock can only be linked for products without them.'));
        }

        $this->context->within($shopId, Roles::OWNER, function () use ($data, $product): void {
            if (blank($data['shop_product_id'] ?? null)) {
                // Unlinked: the website keeps its last quantity and Botble counts it down by itself from here.
                StorefrontLink::query()->where('ec_product_id', $product)->delete();

                return;
            }
            StorefrontLink::query()->updateOrCreate(['ec_product_id' => $product], [
                'shop_product_id' => $data['shop_product_id'], 'base_units_per_item' => (int) $data['base_units_per_item'],
            ]);
        });
        $this->stock->sync();

        return back()->with('rc_ok', __('Saved. The website now shows what the shop can sell.'));
    }
}
