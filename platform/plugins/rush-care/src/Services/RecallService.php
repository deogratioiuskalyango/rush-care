<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Jobs\NotifyRecall;
use Botble\RushCare\Models\Recall;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Applies an NDA recall across every shop. Admin-side, so it writes with explicit shop ids instead of
 * a shop context. Phones get the block on their next pull (`blocked_reason` travels with each batch);
 * the server re-checks every synced sale against it.
 */
class RecallService
{
    /** @return list<string> trimmed, de-duplicated batch numbers from "A12, b34 ,A12" or one per line */
    public static function batchList(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $parts), fn ($b) => $b !== '')));
    }

    /** @param  list<string>  $batchNos */
    /**
     * @param  list<string>  $batchNos
     * @param  int|null  $userId  null when PharmaOS pushed it ($pharmaosRef is then its recall id)
     */
    public function issue(string $productId, array $batchNos, string $sourceUrl, string $issuedOn, ?string $note, ?int $userId, ?string $pharmaosRef = null): Recall
    {
        [$recall, $shops] = DB::transaction(function () use ($productId, $batchNos, $sourceUrl, $issuedOn, $note, $userId, $pharmaosRef): array {
            $recall = Recall::query()->create([
                'product_id' => $productId, 'batch_nos' => $batchNos, 'source_url' => $sourceUrl,
                'issued_on' => $issuedOn, 'note' => $note, 'entered_by' => $userId, 'pharmaos_ref' => $pharmaosRef,
            ]);
            $hits = $this->matching($productId, $batchNos)->whereNull('b.blocked_reason')->get(['b.id', 'b.shop_id', 'b.batch_no']);
            DB::table('rc_batches')->whereIn('id', $hits->pluck('id'))->update(['blocked_reason' => 'recalled', 'recall_id' => $recall->id, 'updated_at' => now()]);
            $recall->forceFill(['batches_blocked' => $hits->count()])->save();

            foreach ($hits->groupBy('shop_id') as $shopId => $rows) {
                DB::table('rc_audit_log')->insert([
                    'id' => (string) Str::uuid7(), 'shop_id' => $shopId, 'actor_type' => $userId === null ? 'system' : 'user', 'actor_id' => $userId === null ? 'pharmaos' : (string) $userId,
                    'action' => 'recall.block', 'subject_type' => 'recall', 'subject_id' => $recall->id,
                    'after' => json_encode(['batches' => $rows->pluck('batch_no')->values()]), 'occurred_at' => now(),
                ]);
            }

            return [$recall, $hits->pluck('shop_id')->unique()->values()->all()];
        });

        NotifyRecall::dispatch($recall->id, $shops)->afterCommit();
        $storefront = StorefrontStock::shopId();
        if ($storefront !== null && in_array($storefront, $shops, true)) {
            app(StorefrontStock::class)->sync();
        }

        return $recall;
    }

    /** The recall covering this batch number of this master product, if any. Used at stock-in. */
    public static function recallFor(?string $productId, string $batchNo): ?string
    {
        if ($productId === null) {
            return null;
        }

        return Recall::query()->where('product_id', $productId)->get(['id', 'batch_nos'])
            ->first(fn (Recall $r) => in_array(mb_strtolower($batchNo), array_map('mb_strtolower', $r->batch_nos), true))?->id;
    }

    /**
     * Batches of this master product with these numbers, in every shop (MySQL compares case-insensitively).
     *
     * @param  list<string>  $batchNos
     */
    private function matching(string $productId, array $batchNos): Builder
    {
        return DB::table('rc_batches as b')->join('rc_shop_products as sp', 'sp.id', '=', 'b.shop_product_id')
            ->where('sp.product_id', $productId)->whereIn('b.batch_no', $batchNos);
    }
}
