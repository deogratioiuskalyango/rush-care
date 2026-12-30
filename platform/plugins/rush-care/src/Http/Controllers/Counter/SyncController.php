<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Http\Requests\SyncPushRequest;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\Device;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\Staff;
use Botble\RushCare\Services\SaleIngestService;
use Botble\RushCare\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SyncController extends Controller
{
    public function __construct(private StockService $stock) {}

    /** The counter's whole catalog for this shop. shortcut: full snapshot each pull; add an updated_at cursor when catalogs pass a few thousand items. */
    public function pull(Request $request): JsonResponse
    {
        $shop = $this->stock->shop();
        $onHand = $this->stock->onHandByBatch();

        $products = ShopProduct::query()->with(['product.packUnits', 'batches'])->where('active', true)->get()->toBase()
            ->map(function (ShopProduct $item) use ($onHand): array {
                $master = $item->product;
                $packPrices = $item->pack_prices ?? [];

                return [
                    'id' => $item->id,
                    'name' => $item->displayName(),
                    'generic_name' => $master?->generic_name,
                    'strength' => $master?->strength,
                    'form' => $master?->form,
                    'drug_class' => $item->drugClass(),
                    'is_antimicrobial' => (bool) $master?->is_antimicrobial,
                    'base_unit' => $master !== null ? $master->base_unit : 'unit',
                    'price_ugx' => $item->price_per_base_unit_ugx,
                    'barcode' => $item->barcode,
                    'packs' => $master === null ? [] : $master->packUnits->map(fn ($p) => [
                        'name' => $p->name, 'base_units' => $p->base_units, 'price_ugx' => isset($packPrices[$p->name]) ? (int) $packPrices[$p->name] : null,
                    ])->values()->all(),
                    'batches' => $item->batches->map(fn (Batch $b) => [
                        'id' => $b->id, 'batch_no' => $b->batch_no, 'expiry_date' => $b->expiry_date->toDateString(),
                        'on_hand' => (int) ($onHand[$b->id] ?? 0), 'blocked_reason' => $b->blocked_reason,
                    ])->values()->all(),
                ];
            })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json([
            'shop' => ['id' => $shop->id, 'name' => $shop->name, 'outlet_type' => $shop->outlet_type],
            'products' => $products,
            // PIN hashes go only to paired phones, so staff can sign in offline. Salted PBKDF2, never the PIN.
            // A signed-in browser doesn't use PINs and doesn't get them: a 4-digit PIN hash can be brute-forced.
            'staff' => $request->attributes->get('rc_device') === null ? [] : Staff::query()->where('active', true)->orderBy('name')->get()->map(fn (Staff $s) => [
                'id' => $s->id, 'name' => $s->name, 'role' => $s->role, 'pin_hash' => $s->pin_hash, 'pin_salt' => $s->pin_salt,
                'pin_iterations' => $s->pin_iterations, 'discount_limit_ugx' => $s->discount_limit_ugx,
            ])->values(),
            'customers' => Customer::query()->whereNull('erased_at')->orderBy('name')->limit(2000)->get(['id', 'name', 'phone']),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function push(SyncPushRequest $request, SaleIngestService $ingest): JsonResponse
    {
        $low = fn (?string $v): ?string => $v === null ? null : strtolower($v);
        $sales = array_map(fn (array $s) => [
            'id' => strtolower($s['id']),
            'occurred_at' => $s['occurred_at'],
            'staff_id' => $low($s['staff_id'] ?? null),
            'discount_ugx' => (int) ($s['discount_ugx'] ?? 0),
            'discount_reason' => isset($s['discount_reason']) ? trim((string) $s['discount_reason']) : null,
            'customer' => isset($s['customer']) ? [
                'id' => strtolower($s['customer']['id']), 'name' => trim((string) $s['customer']['name']),
                'phone' => isset($s['customer']['phone']) ? trim((string) $s['customer']['phone']) : null,
            ] : null,
            'prescription' => isset($s['prescription']) ? array_intersect_key($s['prescription'], array_flip(['prescriber_name', 'prescriber_facility', 'patient_name', 'issued_on'])) : null,
            'lines' => array_map(fn (array $l) => [
                'id' => strtolower($l['id']), 'shop_product_id' => strtolower($l['shop_product_id']), 'batch_id' => strtolower($l['batch_id']),
                'qty_base_units' => (int) $l['qty_base_units'], 'unit_price_ugx' => (int) $l['unit_price_ugx'],
                'line_total_ugx' => isset($l['line_total_ugx']) ? (int) $l['line_total_ugx'] : null,
            ], $s['lines']),
            'payments' => array_map(fn (array $p) => [
                'id' => strtolower($p['id']), 'method' => $p['method'], 'amount_ugx' => (int) $p['amount_ugx'],
                'tendered_ugx' => isset($p['tendered_ugx']) ? (int) $p['tendered_ugx'] : null, 'reference' => $p['reference'] ?? null,
            ], $s['payments']),
        ], $request->validated('sales'));

        $device = $request->attributes->get('rc_device');
        $userId = $device instanceof Device ? null : ((int) $request->user()?->getAuthIdentifier() ?: null);

        return response()->json($ingest->ingest($sales, $userId, $device instanceof Device ? $device->id : null));
    }
}
