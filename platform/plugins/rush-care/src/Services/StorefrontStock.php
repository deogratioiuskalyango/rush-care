<?php

namespace Botble\RushCare\Services;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\Fefo;
use Botble\RushCare\Domain\Roles;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\SaleVoid;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Models\StorefrontLink;
use Botble\RushCare\Support\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * One stock ledger for the shop and the website. Website products linked to a shop product
 * (rc_storefront_links) show what the storefront shop can sell, and a web order is a sale on that
 * shop's ledger (FEFO batches, payment method `web`). Cancelling the order voids the sale.
 *
 * The website quantity (ec_products.quantity) is a copy: sync() recomputes it from sellable batches
 * (not expired today in Kampala, not blocked) after each ledger change and every 10 minutes.
 * Bound as a singleton.
 */
class StorefrontStock
{
    public const METHOD = 'web';

    /** True while handling an order event: Botble changes ec_products.quantity after its events fire. */
    private bool $deferred = false;

    private bool $scheduled = false;

    public function __construct(private ShopContext $context) {}

    public static function shopId(): ?string
    {
        $id = config('plugins.rush-care.rush-care.storefront.shop_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** Call after any ledger change in $shopId. Cheap no-op for every other shop. */
    public function changed(string $shopId): void
    {
        if ($shopId !== self::shopId()) {
            return;
        }
        $this->deferred ? $this->syncAfterResponse() : $this->sync();
    }

    /** @return int number of website products updated */
    public function sync(): int
    {
        $shopId = self::shopId();
        if ($shopId === null) {
            return 0;
        }

        return $this->context->within($shopId, Roles::OWNER, function (): int {
            $links = StorefrontLink::query()->get();
            if ($links->isEmpty()) {
                return 0;
            }
            $sellable = $this->sellable($links->pluck('shop_product_id')->unique()->values()->all());

            foreach ($links as $link) {
                $qty = intdiv(max(0, $sellable[$link->shop_product_id] ?? 0), max(1, $link->base_units_per_item));
                // Query builder on purpose: the ecommerce model's save hooks would re-run Botble's own stock rules.
                DB::table('ec_products')->where('id', $link->ec_product_id)->update([
                    'with_storehouse_management' => 1, 'quantity' => $qty,
                    'stock_status' => $qty > 0 ? 'in_stock' : 'out_of_stock',
                ]);
            }

            return $links->count();
        });
    }

    /**
     * Sellable base units per shop product, in the current shop. Same rule as FEFO: not blocked and
     * expiring after today.
     *
     * @param  list<string>  $shopProductIds
     * @return array<string, int>
     */
    public function sellable(array $shopProductIds): array
    {
        $today = $this->today();

        return StockMovement::query()
            ->join('rc_batches', 'rc_batches.id', '=', 'rc_stock_movements.batch_id')
            ->whereIn('rc_batches.shop_product_id', $shopProductIds)
            ->whereNull('rc_batches.blocked_reason')
            ->where('rc_batches.expiry_date', '>', $today)
            ->groupBy('rc_batches.shop_product_id')
            ->selectRaw('rc_batches.shop_product_id, SUM(rc_stock_movements.qty_base_units) AS units')
            ->pluck('units', 'shop_product_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Master-list facts for a website product's page, through its link. Empty when unlinked.
     *
     * @return array{nda_reg_no: ?string, cold_chain: bool}
     */
    public function facts(int $ecProductId): array
    {
        $none = ['nda_reg_no' => null, 'cold_chain' => false];
        $shopId = self::shopId();
        if ($shopId === null) {
            return $none;
        }

        return $this->context->within($shopId, Roles::OWNER, function () use ($ecProductId, $none): array {
            $product = StorefrontLink::query()->with('shopProduct.product')->where('ec_product_id', $ecProductId)->first()?->shopProduct->product;

            return $product === null ? $none : ['nda_reg_no' => $product->nda_reg_no, 'cold_chain' => $product->cold_chain];
        });
    }

    /**
     * Names of the website products in this list whose master-list item must be kept cold.
     *
     * @param  list<int>  $ecProductIds
     * @return list<string>
     */
    public function coldChainNames(array $ecProductIds): array
    {
        $shopId = self::shopId();
        if ($shopId === null || $ecProductIds === []) {
            return [];
        }

        $ids = $this->context->within($shopId, Roles::OWNER, fn () => StorefrontLink::query()->with('shopProduct.product')
            ->whereIn('ec_product_id', $ecProductIds)->get()
            ->filter(fn (StorefrontLink $l) => $l->shopProduct->product?->cold_chain === true)
            ->pluck('ec_product_id')->all());

        return DB::table('ec_products')->whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
    }

    /** Store a web order as a sale on the storefront shop. Idempotent: ids come from the order. */
    public function recordOrder(Order $order): void
    {
        $shopId = self::shopId();
        if ($shopId === null) {
            return;
        }

        $this->deferred = true;
        try {
            $this->context->within($shopId, Roles::OWNER, function () use ($order): void {
                $sale = $this->saleFor($order);
                if ($sale !== null) {
                    app(SaleIngestService::class)->ingest([$sale], null, null);
                }
            });
        } finally {
            $this->deferred = false;
        }
        $this->syncAfterResponse();
    }

    public function cancelOrder(Order $order): void
    {
        $shopId = self::shopId();
        if ($shopId === null) {
            return;
        }

        $this->deferred = true;
        try {
            $this->context->within($shopId, Roles::OWNER, function () use ($order): void {
                $sale = Sale::query()->find(self::id('sale', (string) $order->getKey()));
                if ($sale === null || SaleVoid::query()->where('sale_id', $sale->id)->exists()) {
                    return;
                }
                // user_id 0 = the website itself when a customer cancels; staff cancelling from the admin are named.
                app(SaleVoidService::class)->void($sale, 'Website order '.$order->code.' cancelled', (int) (auth()->id() ?? 0));
            });
        } finally {
            $this->deferred = false;
        }
        $this->syncAfterResponse();
    }

    /**
     * The counter sale for a web order, or null when no line is linked or in stock.
     *
     * @return array<string, mixed>|null
     */
    private function saleFor(Order $order): ?array
    {
        $items = $order->products()->get();
        $links = StorefrontLink::query()->with('shopProduct')->whereIn('ec_product_id', $items->pluck('product_id')->all())->get()->keyBy('ec_product_id');
        $today = $this->today();
        $lines = [];

        foreach ($items as $item) {
            $link = $links->get((int) $item->getAttribute('product_id'));
            if ($link === null) {
                continue;
            }
            $units = (int) $item->getAttribute('qty') * $link->base_units_per_item;
            // Website prices are stored as decimals; UGX has no cents, so round once here.
            $total = (int) round((float) $item->getAttribute('price')) * (int) $item->getAttribute('qty');
            if ($units < 1) {
                continue;
            }

            $pick = Fefo::pick($this->batches($link->shop_product_id), $units, $today);
            if ($pick['allocations'] === []) {
                Log::warning('Rush Care storefront: no sellable batch for a web order line', ['order' => $order->getKey(), 'ec_product_id' => $link->ec_product_id]);

                continue;
            }
            if ($pick['shortfall'] > 0) {
                // The customer already paid for it: record the full quantity, the sale gets the `oversold` flag.
                $last = count($pick['allocations']) - 1;
                $pick['allocations'][$last]['qty'] += $pick['shortfall'];
            }

            // Each part's total stays at or under its list price (unit price rounded up), so no line is flagged.
            $unitPrice = intdiv($total + $units - 1, $units);
            $done = 0;
            $charged = 0;
            foreach ($pick['allocations'] as $a) {
                $done += $a['qty'];
                $upTo = intdiv($total * $done, $units);
                $lines[] = [
                    'id' => self::id('line', $item->getKey().':'.$a['batch_id']), 'shop_product_id' => $link->shop_product_id,
                    'batch_id' => $a['batch_id'], 'qty_base_units' => $a['qty'], 'unit_price_ugx' => $unitPrice,
                    'line_total_ugx' => $upTo - $charged,
                ];
                $charged = $upTo;
            }
        }

        if ($lines === []) {
            return null;
        }

        return [
            'id' => self::id('sale', (string) $order->getKey()),
            'occurred_at' => CarbonImmutable::parse($order->created_at ?? now())->utc()->toIso8601String(),
            'lines' => $lines,
            'payments' => [[
                'id' => self::id('payment', (string) $order->getKey()), 'method' => self::METHOD,
                'amount_ugx' => array_sum(array_column($lines, 'line_total_ugx')), 'tendered_ugx' => null, 'reference' => (string) $order->code,
            ]],
        ];
    }

    /** @return list<array{id: string, expiry_date: string, on_hand: int, blocked_reason: ?string}> */
    private function batches(string $shopProductId): array
    {
        $batches = Batch::query()->where('shop_product_id', $shopProductId)->get();
        $onHand = StockMovement::query()->whereIn('batch_id', $batches->pluck('id')->all())->groupBy('batch_id')
            ->selectRaw('batch_id, SUM(qty_base_units) AS on_hand')->pluck('on_hand', 'batch_id');

        return $batches->map(fn (Batch $b) => [
            'id' => $b->id, 'expiry_date' => $b->expiry_date->toDateString(),
            'on_hand' => (int) ($onHand[$b->id] ?? 0), 'blocked_reason' => $b->blocked_reason,
        ])->values()->all();
    }

    /** Botble lowers or restores ec_products.quantity after its order events, so sync once the request ends. */
    private function syncAfterResponse(): void
    {
        if ($this->scheduled) {
            return;
        }
        $this->scheduled = true;
        app()->terminating(function (): void {
            $this->scheduled = false;
            $this->sync();
        });
    }

    private function today(): string
    {
        return BusinessDate::of(CarbonImmutable::now('UTC'), 'Africa/Kampala');
    }

    /** Same order, same ids: recording an order twice stores one sale. */
    private static function id(string $kind, string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'rushcare:web-'.$kind.':'.$key)->toString();
    }
}
