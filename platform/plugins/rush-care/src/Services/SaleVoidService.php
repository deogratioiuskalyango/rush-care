<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\Roles;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\SaleLine;
use Botble\RushCare\Models\SaleVoid;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Support\ShopContext;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Voids a synced sale: a rc_sale_voids row, one `void` movement per line putting the stock back
 * on its batch, and an audit row. The sale, its lines and payments stay as they were.
 */
class SaleVoidService
{
    public function __construct(private readonly ShopContext $context) {}

    public function void(Sale $sale, string $reason, int $userId): SaleVoid
    {
        // Attendants can't undo their own sales.
        if (! Roles::allows($this->context->role(), 'void-sale')) {
            throw new DomainException('not_allowed');
        }

        $void = DB::transaction(function () use ($sale, $reason, $userId): SaleVoid {
            // Lock the sale row so two people voiding at once can't both pass the check.
            Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (SaleVoid::query()->where('sale_id', $sale->id)->exists()) {
                throw new DomainException('already_voided');
            }

            // Stored in UTC like counter sales (SaleIngestService), whatever app.timezone says.
            $now = now('UTC');
            $void = SaleVoid::query()->create([
                'id' => Str::uuid7()->toString(), 'sale_id' => $sale->id, 'user_id' => $userId,
                'reason' => $reason, 'occurred_at' => $now,
            ]);

            foreach (SaleLine::query()->where('sale_id', $sale->id)->get() as $line) {
                StockMovement::query()->create([
                    'id' => Str::uuid7()->toString(), 'batch_id' => $line->getAttribute('batch_id'),
                    'qty_base_units' => (int) $line->getAttribute('qty_base_units'), 'kind' => 'void',
                    'ref_type' => 'sale_void', 'ref_id' => $void->id, 'user_id' => $userId,
                    'occurred_at' => $now, 'synced_at' => $now,
                ]);
            }

            AuditLog::query()->create([
                'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => 'sale.void',
                'subject_type' => 'sale', 'subject_id' => $sale->id, 'occurred_at' => $now,
                'after' => ['reason' => $reason, 'total_ugx' => (int) $sale->getAttribute('total_ugx')],
            ]);

            return $void;
        });
        app(StorefrontStock::class)->changed((string) $sale->getAttribute('shop_id'));

        return $void;
    }
}
