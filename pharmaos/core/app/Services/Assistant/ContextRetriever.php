<?php

namespace App\Services\Assistant;

use App\Models\DemandSource;
use App\Models\Document;
use App\Models\ForecastRun;
use App\Models\Product;
use Illuminate\Support\Facades\Gate;

/**
 * Finds the records a question is about, limited to what the asking user may open directly
 * (05-ROLES-PERMISSIONS: "an agent never shows a user data that the user can't open directly").
 * Rows are already limited to the user's organisation by RLS; this adds the per-resource permission check.
 *
 * shortcut: keyword ILIKE match, 5 rows per entity. Upgrade to full-text or embeddings when a real provider lands.
 */
final class ContextRetriever
{
    private const PER_ENTITY = 5;

    private const STOP_WORDS = ['the', 'and', 'for', 'what', 'which', 'how', 'many', 'much', 'our', 'are', 'was', 'were',
        'with', 'about', 'show', 'tell', 'list', 'from', 'this', 'that', 'have', 'has', 'does', 'did', 'any', 'all', 'next', 'last'];

    /** @return list<array{entity: string, id: string, label: string, facts: array<string, scalar|null>}> */
    public function find(string $question): array
    {
        $terms = self::terms($question);
        if ($terms === []) {
            return [];
        }

        $items = [];

        if (Gate::allows('products.read')) {
            $products = Product::query()
                ->where(fn ($q) => $this->matchAny($q, ['generic_name', 'brand_name', 'code'], $terms))
                ->orderBy('generic_name')->limit(self::PER_ENTITY)->get();
            foreach ($products as $p) {
                $items[] = ['entity' => 'product', 'id' => $p->id, 'label' => trim("{$p->generic_name} {$p->strength_text} {$p->dosage_form}"),
                    'facts' => ['code' => $p->code, 'status' => $p->status, 'clinical review' => $p->clinical_review_status]];
            }

            if (Gate::allows('demand.read') && $products->isNotEmpty()) {
                $runs = ForecastRun::whereIn('product_id', $products->pluck('id'))->latest('created_at')->limit(self::PER_ENTITY)->get();
                $names = $products->pluck('generic_name', 'id');
                foreach ($runs as $r) {
                    $items[] = ['entity' => 'forecast_run', 'id' => $r->id, 'label' => "Forecast for {$names[$r->product_id]}, {$r->created_at->format('j M Y')}",
                        'facts' => ['method' => $r->method, 'WAPE' => $r->wape === null ? null : round($r->wape * 100, 1).'%',
                            'horizon' => "{$r->horizon_weeks} weeks", 'status' => $r->status]];
                }
            }
        }

        if (Gate::allows('documents.read')) {
            foreach (Document::query()->where(fn ($q) => $this->matchAny($q, ['title', 'number'], $terms))
                ->orderBy('number')->limit(self::PER_ENTITY)->get() as $d) {
                $items[] = ['entity' => 'document', 'id' => $d->id, 'label' => "{$d->number} {$d->title}", 'facts' => ['type' => $d->type]];
            }
        }

        if (Gate::allows('demand.read')) {
            foreach (DemandSource::query()->where(fn ($q) => $this->matchAny($q, ['name', 'region'], $terms))
                ->orderBy('name')->limit(self::PER_ENTITY)->get() as $s) {
                $items[] = ['entity' => 'demand_source', 'id' => $s->id, 'label' => $s->name,
                    'facts' => ['kind' => $s->kind, 'region' => $s->region, 'status' => $s->status]];
            }
        }

        return $items;
    }

    /** @return list<string> lower-case words of 3+ letters, stop words removed, at most 8 */
    public static function terms(string $question): array
    {
        preg_match_all('/[\p{L}\p{N}-]{3,}/u', mb_strtolower($question), $m);

        return array_slice(array_values(array_unique(array_diff($m[0], self::STOP_WORDS))), 0, 8);
    }

    private function matchAny($query, array $columns, array $terms): void
    {
        foreach ($columns as $col) {
            foreach ($terms as $t) {
                $query->orWhere($col, 'ilike', '%'.addcslashes($t, '%_\\').'%');
            }
        }
    }
}
