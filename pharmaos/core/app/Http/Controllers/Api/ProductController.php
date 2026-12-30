<?php

namespace App\Http\Controllers\Api;

use App\Domain\Products\Gtin;
use App\Domain\Products\Registration as RegistrationRules;
use App\Http\Controllers\Controller;
use App\Models\Pack;
use App\Models\Product;
use App\Models\Registration;
use App\Models\Substance;
use App\Services\Products\ProductMaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public const UOMS = ['mcg', 'mg', 'g', 'kg', 'ml', 'l', 'IU', 'unit'];

    public function __construct(private ProductMaster $master) {}

    // Substances -------------------------------------------------------------

    public function substances(): JsonResponse
    {
        Gate::authorize('products.read');

        return response()->json(['data' => Substance::orderBy('inn_name')->get()]);
    }

    public function storeSubstance(Request $request): JsonResponse
    {
        Gate::authorize('products.create');
        $data = $request->validate([
            'inn_name' => ['required', 'string', 'max:200'],
            'role' => ['required', Rule::in(['API', 'excipient'])],
            'cas_no' => ['nullable', 'regex:/^\d{2,7}-\d{2}-\d$/'],
            'pharmacopoeia' => ['nullable', Rule::in(['BP', 'USP', 'Ph.Eur', 'IP', 'other'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json(['data' => Substance::create($data)], 201);
    }

    public function reviewSubstance(Request $request, string $id): JsonResponse
    {
        Gate::authorize('products.approve');
        $data = $request->validate($this->signatureRules());

        return response()->json(['data' => $this->master->review(Substance::findOrFail($id), $request->user(), $data['password'], $data['otp'] ?? null, $data['comment'] ?? null)]);
    }

    // Products ---------------------------------------------------------------

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('products.read');
        $q = Product::with(['packs', 'registrations'])->orderBy('code');
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }

        return response()->json(['data' => $q->get()]);
    }

    public function show(string $id): JsonResponse
    {
        Gate::authorize('products.read');

        return response()->json(['data' => Product::with(['components', 'packs', 'registrations'])->findOrFail($id)]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('products.create');
        $data = $request->validate([...$this->productRules(true), 'code' => ['required', 'string', 'max:50', Rule::unique('products')]]);

        return response()->json(['data' => $this->master->create(collect($data)->except('components')->all(), $data['components'] ?? [])], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        Gate::authorize('products.create');
        $product = Product::findOrFail($id);
        $data = $request->validate([...$this->productRules(false), 'reason' => ['required', 'string', 'max:1000']]);

        return response()->json(['data' => $this->master->update($product, collect($data)->except(['components', 'reason'])->all(),
            $data['components'] ?? null, $data['reason'])]);
    }

    public function review(Request $request, string $id): JsonResponse
    {
        Gate::authorize('products.approve');
        $data = $request->validate($this->signatureRules());

        return response()->json(['data' => $this->master->review(Product::findOrFail($id), $request->user(), $data['password'], $data['otp'] ?? null, $data['comment'] ?? null)]);
    }

    // Packs ------------------------------------------------------------------

    public function storePack(Request $request, string $id): JsonResponse
    {
        Gate::authorize('products.create');
        $product = Product::findOrFail($id);
        $data = $request->validate([
            'gtin' => ['nullable', 'string', Rule::unique('packs'), function ($attr, $value, $fail) {
                if ($value && ! Gtin::isValid($value)) {
                    $fail('That barcode number (GTIN) is not valid: check the last digit.');
                }
            }],
            'description' => ['required', 'string', 'max:200'],
            'units_per_pack' => ['required', 'integer', 'min:1', 'max:100000'],
            'base_unit' => ['required', 'string', 'max:20'],
        ]);

        return response()->json(['data' => Pack::create([...$data, 'product_id' => $product->id])], 201);
    }

    // Registrations ------------------------------------------------------------

    public function storeRegistration(Request $request, string $id): JsonResponse
    {
        Gate::authorize('registrations.create');
        $product = Product::findOrFail($id);
        $data = $request->validate($this->registrationRules(true));

        return response()->json(['data' => Registration::create([...$data, 'product_id' => $product->id])], 201);
    }

    public function updateRegistration(Request $request, string $registrationId): JsonResponse
    {
        Gate::authorize('registrations.create');
        $reg = Registration::findOrFail($registrationId);
        $data = $request->validate($this->registrationRules(false));
        if (($data['status'] ?? $reg->status) === 'granted' && empty($data['number'] ?? $reg->number)) {
            return response()->json(['message' => 'A granted registration needs its registration number.', 'error' => 'rule'], 422);
        }
        $reg->update($data);

        return response()->json(['data' => $reg]);
    }

    /** Can this product be sold in this country today? */
    public function sellable(Request $request, string $id): JsonResponse
    {
        Gate::authorize('products.read');
        $country = strtoupper($request->validate(['country' => ['required', 'string', 'size:2']])['country']);
        $product = Product::findOrFail($id);
        $regs = $product->registrations()->where('country', $country)->get();
        $ok = $regs->contains(fn ($r) => $r->isSellable());

        return response()->json(['sellable' => $ok, 'reason' => $ok ? null
            : ($regs->isEmpty() ? "No registration recorded for {$country}." : "No granted, unexpired registration in {$country}.")]);
    }

    private function productRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'generic_name' => [$req, 'string', 'max:200'],
            'brand_name' => ['nullable', 'string', 'max:200'],
            'dosage_form' => [$req, 'string', 'max:60'],
            'strength_text' => [$req, 'string', 'max:100'],
            'route' => [$req, 'string', 'max:40'],
            'therapeutic_class' => ['nullable', 'string', 'max:200'],
            'status' => ['sometimes', Rule::in(Product::STATUSES)],
            'is_demo' => ['boolean'],
            'components' => ['sometimes', 'array'],
            'components.*.substance_id' => ['required', 'uuid', Rule::exists('substances', 'id')],
            'components.*.quantity' => ['required', 'regex:/^\d{1,12}(\.\d{1,6})?$/'],
            'components.*.uom' => ['required', Rule::in(self::UOMS)],
            'components.*.role' => ['sometimes', Rule::in(['active', 'excipient'])],
        ];
    }

    private function registrationRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'country' => [$req, 'string', 'size:2'],
            'authority' => [$req, Rule::in(array_keys(RegistrationRules::AUTHORITIES)), function ($attr, $value, $fail) use ($create) {
                if ($create && ! RegistrationRules::authorityMatchesCountry($value, (string) request('country'))) {
                    $fail('That regulator is not for that country.');
                }
            }],
            'number' => ['nullable', 'string', 'max:60'],
            'status' => ['sometimes', Rule::in(RegistrationRules::STATUSES)],
            'holder_name' => ['nullable', 'string', 'max:200'],
            'submitted_on' => ['nullable', 'date'],
            'granted_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:granted_on'],
            'document_id' => ['nullable', 'uuid', Rule::exists('documents', 'id')],
        ];
    }

    private function signatureRules(): array
    {
        return ['password' => ['required', 'string'], 'otp' => ['nullable', 'string'], 'comment' => ['nullable', 'string', 'max:2000']];
    }
}
