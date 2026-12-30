<?php

namespace App\Services\Products;

use App\Domain\Products\ClinicalReview;
use App\Domain\Signing\Meaning;
use App\Models\Product;
use App\Models\Substance;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Signing\Signer;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ProductMaster
{
    public function __construct(private Signer $signer, private AuditLogger $audit) {}

    /** @param list<array{substance_id: string, quantity: string, uom: string, role?: string}> $components */
    public function create(array $attrs, array $components): Product
    {
        return DB::transaction(function () use ($attrs, $components) {
            $product = Product::create([...$attrs, 'clinical_review_status' => ClinicalReview::NEEDS_REVIEW]);
            $this->replaceComponents($product, $components);

            return $product->load('components');
        });
    }

    /** @param list<array<string, string>>|null $components null = leave components as they are */
    public function update(Product $product, array $attrs, ?array $components, ?string $reason): Product
    {
        return $this->audit->withReason($reason ?? 'Product master update', fn () => DB::transaction(function () use ($product, $attrs, $components) {
            $product->fill($attrs);
            $changed = array_keys($product->getDirty());
            if ($components !== null) {
                $this->replaceComponents($product, $components);
                $changed[] = 'components';
            }
            if (ClinicalReview::requiresReReview('products', $changed)) {
                $product->clinical_review_status = ClinicalReview::NEEDS_REVIEW;
            }
            $product->save();

            return $product->load('components');
        }));
    }

    public function updateSubstance(Substance $substance, array $attrs): Substance
    {
        $substance->fill($attrs);
        if (ClinicalReview::requiresReReview('substances', array_keys($substance->getDirty()))) {
            $substance->clinical_review_status = ClinicalReview::NEEDS_REVIEW;
        }
        DB::transaction(fn () => $substance->save());

        return $substance;
    }

    /** The responsible pharmacist signs that the clinical content is correct. */
    public function review(Model $record, User $pharmacist, string $password, ?string $otp, ?string $comment): Model
    {
        if ($record instanceof Product) {
            $pending = $record->components()->join('substances', 'substances.id', '=', 'product_components.substance_id')
                ->where('substances.clinical_review_status', ClinicalReview::NEEDS_REVIEW)->pluck('substances.inn_name');
            if ($pending->isNotEmpty()) {
                throw new DomainException('Review these substances first: '.$pending->implode(', ').'.');
            }
        }

        return DB::transaction(function () use ($record, $pharmacist, $password, $otp, $comment) {
            $this->signer->sign($pharmacist, $record, Meaning::Reviewed, $password, $otp, $comment);
            $record->update(['clinical_review_status' => ClinicalReview::REVIEWED]);

            return $record;
        });
    }

    private function replaceComponents(Product $product, array $components): void
    {
        $product->components()->get()->each->delete();
        foreach ($components as $c) {
            $product->components()->create(['substance_id' => $c['substance_id'], 'quantity' => $c['quantity'],
                'uom' => $c['uom'], 'role' => $c['role'] ?? 'active']);
        }
    }
}
