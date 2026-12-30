<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Database\Seeders\MasterListSeeder;
use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Domain\PackUnits;
use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * The medicine master list, shared by all shops. A product's class and antimicrobial flag
 * only count as checked when a pharmacist ticks "I checked this" on save (the review stamp).
 * Any later change to them without the tick puts the product back under review.
 */
class ProductController extends BaseController
{
    public function index(Request $request): View
    {
        $this->pageTitle(__('Master list'));

        $q = trim((string) $request->query('q', ''));
        $products = Product::query()->with('packUnits')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('generic_name', 'like', "%{$q}%")))
            ->when($request->query('show') === 'review', fn ($query) => $query->whereNull('reviewed_at'))
            ->orderByRaw('reviewed_at is not null')->orderBy('name')
            ->paginate(50)->withQueryString();

        return view('plugins/rush-care::admin.products.index', [
            'products' => $products, 'q' => $q, 'show' => $request->query('show'),
            'toReview' => Product::query()->whereNull('reviewed_at')->count(),
        ]);
    }

    public function create(): View
    {
        $this->pageTitle(__('Add to master list'));

        return view('plugins/rush-care::admin.products.edit', ['product' => new Product(['base_unit' => 'tablet', 'drug_class' => 'UNCLASSIFIED']), 'packs' => '']);
    }

    public function edit(Product $product): View
    {
        $this->pageTitle($product->name);

        return view('plugins/rush-care::admin.products.edit', [
            'product' => $product,
            'packs' => PackUnits::formatList($product->packUnits->pluck('base_units', 'name')->map(fn ($u) => (int) $u)->all()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Product);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        return $this->save($request, $product);
    }

    public function seed(): RedirectResponse
    {
        app(MasterListSeeder::class)->run();

        return back()->with('rc_ok', __('Starter list added. Every medicine is Unclassified until a pharmacist checks it.'));
    }

    private function save(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200', Rule::unique('rc_products', 'name')->ignore($product->id)],
            'generic_name' => ['nullable', 'string', 'max:200'],
            'strength' => ['nullable', 'string', 'max:60'],
            'form' => ['nullable', 'string', 'max:60'],
            'base_unit' => ['required', 'string', 'max:24', 'regex:/^[a-z][a-z ]*$/'],
            'drug_class' => ['required', Rule::in(DrugClassPolicy::CLASSES)],
            'is_antimicrobial' => ['nullable', 'boolean'],
            'cold_chain' => ['nullable', 'boolean'],
            'nda_reg_no' => ['nullable', 'string', 'max:40'],
            'packs' => ['nullable', 'string', 'max:300'],
            'reviewed' => ['nullable', 'boolean'],
        ]);

        try {
            $packs = PackUnits::parseList((string) ($data['packs'] ?? ''));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['packs' => $e->getMessage()]);
        }

        $before = $product->exists ? ['drug_class' => $product->drug_class, 'is_antimicrobial' => $product->is_antimicrobial, 'cold_chain' => $product->cold_chain] : null;
        $product->fill([
            'name' => trim($data['name']), 'generic_name' => $data['generic_name'] ?? null, 'strength' => $data['strength'] ?? null,
            'form' => $data['form'] ?? null, 'base_unit' => $data['base_unit'], 'drug_class' => $data['drug_class'],
            'is_antimicrobial' => (bool) ($data['is_antimicrobial'] ?? false), 'cold_chain' => (bool) ($data['cold_chain'] ?? false),
            'nda_reg_no' => filled($data['nda_reg_no'] ?? null) ? trim($data['nda_reg_no']) : null,
        ]);
        $clinicalChanged = $before === null || $before !== ['drug_class' => $product->drug_class, 'is_antimicrobial' => $product->is_antimicrobial, 'cold_chain' => $product->cold_chain];

        if ($request->boolean('reviewed')) {
            $product->forceFill(['reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => null]);
        } elseif ($clinicalChanged) {
            $product->forceFill(['reviewed_by' => null, 'reviewed_at' => null, 'review_note' => MasterListSeeder::REVIEW]);
        }

        DB::transaction(function () use ($product, $packs): void {
            $product->save();
            // Pack sizes in use keep their row (batches were counted with them); only new names are added
            // and changed sizes updated. shortcut: removing a pack needs a DB edit; add a delete button if asked.
            foreach ($packs as $name => $units) {
                PackUnit::query()->updateOrCreate(['product_id' => $product->id, 'name' => $name], ['base_units' => $units]);
            }
        });

        Log::info('rush-care master list saved', ['product' => $product->id, 'by' => auth()->id(), 'class' => $product->drug_class,
            'antimicrobial' => $product->is_antimicrobial, 'reviewed' => $request->boolean('reviewed')]);

        return redirect()->route('rush-care.products.index')->with('rc_ok', $request->boolean('reviewed')
            ? __(':name saved and marked as checked.', ['name' => $product->name])
            : __(':name saved. It still needs a pharmacist check.', ['name' => $product->name]));
    }
}
