<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Domain\OpeningStockRow;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\ShopProduct;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;

/**
 * Load a shop's products, prices and opening stock from a CSV or Excel file.
 * Step 1 `preview()` checks every row and changes nothing. Step 2 `apply()` saves the good rows
 * in one transaction. A row only matches an exact product name (master list or this shop's own items).
 */
class OpeningStockImport
{
    public const MAX_ROWS = 1000;

    public function __construct(private StockService $stock, private ShopCatalogService $catalog) {}

    /** @return list<array<string, mixed>> */
    public function read(string $path, string $extension): array
    {
        $rows = SimpleExcelReader::create($path, $extension)
            ->formatHeadersUsing(fn ($h) => strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', (string) $h), '_')))
            ->getRows()->take(self::MAX_ROWS + 1)->values()->all();

        if (count($rows) > self::MAX_ROWS) {
            throw new DomainException(trans('plugins/rush-care::counter.import.too_many', ['max' => self::MAX_ROWS]));
        }
        if ($rows === [] || ! array_key_exists('product', $rows[0]) || ! array_key_exists('price_ugx', $rows[0])) {
            throw new DomainException(trans('plugins/rush-care::counter.import.bad_headers'));
        }

        return array_values($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{line: int, name: string, data: ?array<string, mixed>, errors: list<string>, action: ?string}>
     */
    public function preview(array $rows): array
    {
        $today = now('Africa/Kampala')->toDateString();
        $outlet = $this->stock->shop()->outlet_type;
        $out = [];
        $seen = [];

        foreach ($rows as $i => $row) {
            $parsed = OpeningStockRow::parse($row, $today);
            $data = $parsed['data'];
            $errors = $parsed['errors'];
            $action = null;

            if ($data !== null) {
                $existing = $this->findShopItem($data['product']);
                $master = $existing === null ? Product::query()->where('name', $data['product'])->first() : null;
                $class = $existing?->drugClass() ?? $master?->drug_class;
                $key = mb_strtolower($data['product']).'|'.($data['batch']['batch_no'] ?? '');

                if ($existing === null && $master === null) {
                    $errors[] = trans('plugins/rush-care::counter.import.unknown');
                } elseif ($class !== null && ($reason = DrugClassPolicy::blockReason($outlet, $class)) !== null) {
                    $errors[] = trans('plugins/rush-care::counter.reasons.'.$reason, ['class' => $class]);
                } elseif (isset($seen[$key])) {
                    $errors[] = trans('plugins/rush-care::counter.import.duplicate', ['line' => $seen[$key]]);
                } else {
                    $action = $existing !== null ? 'update' : 'add';
                    $data['shop_product_id'] = $existing?->id;
                    $data['product_id'] = $master?->id;
                }
                $seen[$key] ??= $i + 2;
            }

            $out[] = ['line' => $i + 2, 'name' => trim((string) ($row['product'] ?? '')), 'data' => $errors === [] ? $data : null, 'errors' => $errors, 'action' => $action];
        }

        return $out;
    }

    /**
     * Save the rows that passed. Runs `preview()` again so nothing stale is saved.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{saved: int, skipped: int}
     */
    public function apply(array $rows, int $userId): array
    {
        $checked = $this->preview($rows);
        $good = array_filter($checked, fn ($r) => $r['data'] !== null);

        DB::transaction(function () use ($good, $userId): void {
            foreach ($good as $r) {
                /** @var array{product: string, price_ugx: int, reorder_level: int, batch: ?array{batch_no: string, expiry_date: string, qty: int, unit_cost_ugx: int}, shop_product_id: ?string, product_id: ?string} $d */
                $d = $r['data'];
                // A product listed twice with two batches is added by its first row; later rows update it.
                $existing = $d['shop_product_id'] !== null
                    ? ShopProduct::query()->with('product')->findOrFail($d['shop_product_id'])
                    : $this->findShopItem($d['product']);
                $item = $existing ?? $this->catalog->addMaster(Product::query()->findOrFail($d['product_id']), $d['price_ugx'], [], $d['reorder_level'], $userId);
                if ($existing !== null) {
                    $this->catalog->update($item, $d['price_ugx'], $item->pack_prices ?? [], $d['reorder_level'], true, $userId);
                }
                if ($d['batch'] !== null) {
                    $this->stock->receive([
                        'shop_product_id' => $item->id, 'batch_no' => $d['batch']['batch_no'], 'expiry_date' => $d['batch']['expiry_date'],
                        'pack' => 'unit', 'qty' => $d['batch']['qty'], 'pack_cost_ugx' => $d['batch']['unit_cost_ugx'], 'supplier' => null,
                    ], $userId);
                }
            }
        });

        return ['saved' => count($good), 'skipped' => count($checked) - count($good)];
    }

    private function findShopItem(string $name): ?ShopProduct
    {
        return ShopProduct::query()->with('product')
            ->where(fn ($q) => $q->where('local_name', $name)->orWhereHas('product', fn ($p) => $p->where('name', $name)))
            ->first();
    }
}
