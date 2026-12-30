<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DemandSource;
use App\Models\ForecastRun;
use App\Models\Product;
use App\Models\ProductMapping;
use App\Services\Demand\DemandIngest;
use App\Services\Demand\ForecastClient;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class DemandController extends Controller
{
    // Sources ------------------------------------------------------------------

    public function sources(): JsonResponse
    {
        Gate::authorize('demand.read');

        return response()->json(['data' => DemandSource::orderBy('name')->get()]);
    }

    public function storeSource(Request $request): JsonResponse
    {
        Gate::authorize('demand.manage');

        return response()->json(['data' => DemandSource::create($request->validate($this->sourceRules(true)))], 201);
    }

    public function updateSource(Request $request, string $id): JsonResponse
    {
        Gate::authorize('demand.manage');
        $source = DemandSource::findOrFail($id);
        DB::transaction(fn () => $source->update($request->validate($this->sourceRules(false))));

        return response()->json(['data' => $source]);
    }

    /** Issue (or rotate) the source's ingest key. Shown once; only its hash is kept. */
    public function issueKey(string $id): JsonResponse
    {
        Gate::authorize('demand.manage');
        $source = DemandSource::findOrFail($id);
        $secret = Str::random(48);
        DB::transaction(function () use ($source, $secret) {
            $source->forceFill(['key_hash' => hash('sha256', $secret), 'key_issued_at' => now()])->save();
        });

        return response()->json(['key' => "ds_{$source->id}.{$secret}", 'message' => 'Copy this key now. It is not shown again; issuing a new one revokes it.'], 201);
    }

    // Ingest (source key auth) ----------------------------------------------------

    public function ingest(Request $request, DemandIngest $ingest): JsonResponse
    {
        $data = $request->validate(['observations' => ['required', 'array', 'min:1', 'max:1000']]);
        $results = $ingest->ingest($request->attributes->get('demand_source'), array_values($data['observations']));
        $counts = array_count_values(array_column($results, 'status'));

        return response()->json(['summary' => $counts, 'results' => $results]);
    }

    // Mapping ---------------------------------------------------------------------

    /** Codes outlets send that aren't yet linked to one of our products. */
    public function unmapped(): JsonResponse
    {
        Gate::authorize('demand.read');
        $rows = DB::table('demand_observations as o')
            ->leftJoin('product_mappings as m', function ($j) {
                $j->on('m.external_code', '=', 'o.external_code')
                    ->where(fn ($q) => $q->whereColumn('m.source_id', 'o.source_id')->orWhereNull('m.source_id'));
            })
            ->whereNull('m.id')
            ->groupBy('o.source_id', 'o.external_code')
            ->selectRaw('o.source_id, o.external_code, max(o.external_name) as external_name, count(*) as observations, sum(o.qty_sold) as qty_sold')
            ->orderByDesc('qty_sold')->limit(500)->get();

        return response()->json(['data' => $rows]);
    }

    public function storeMapping(Request $request): JsonResponse
    {
        Gate::authorize('demand.create');
        $data = $request->validate([
            'source_id' => ['nullable', 'uuid', Rule::exists('demand_sources', 'id')],
            'external_code' => ['required', 'string', 'max:100'],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
        ]);
        $mapping = DB::transaction(fn () => ProductMapping::updateOrCreate(
            ['source_id' => $data['source_id'] ?? null, 'external_code' => $data['external_code']],
            ['product_id' => $data['product_id'], 'confirmed_by' => $request->user()->id]));

        return response()->json(['data' => $mapping], 201);
    }

    // Series and forecasts ----------------------------------------------------------

    public function series(Request $request, ForecastClient $client): JsonResponse
    {
        Gate::authorize('demand.read');
        $q = $this->seriesQuery($request);

        return response()->json(['data' => $client->weeklySeries(Product::findOrFail($q['product_id']), $q['region'] ?? null, $q['from'], $q['to'])]);
    }

    public function forecast(Request $request, ForecastClient $client): JsonResponse
    {
        Gate::authorize('demand.create');
        $q = $this->seriesQuery($request, ['horizon_weeks' => ['required', 'integer', 'min:1', 'max:52']]);
        try {
            $run = $client->forecast(Product::findOrFail($q['product_id']), $q['region'] ?? null, $q['from'], $q['to'], $q['horizon_weeks'], $request->user()->id);
        } catch (RuntimeException|RequestException $e) {
            report($e);

            return response()->json(['message' => 'The forecasting service did not answer. Try again later.', 'error' => 'ai_unavailable'], 503);
        }

        return response()->json(['data' => $run], 201);
    }

    public function forecasts(Request $request): JsonResponse
    {
        Gate::authorize('demand.read');
        $productId = $request->validate(['product_id' => ['required', 'uuid']])['product_id'];

        return response()->json(['data' => ForecastRun::where('product_id', $productId)->latest('created_at')->limit(20)->get()]);
    }

    private function seriesQuery(Request $request, array $extra = []): array
    {
        return $request->validate([
            'product_id' => ['required', 'uuid'],
            'region' => ['nullable', 'string', 'max:100'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after:from', 'before_or_equal:today'],
            ...$extra,
        ]);
    }

    private function sourceRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:200'],
            'kind' => [$req, Rule::in(DemandSource::KINDS)],
            'region' => [$req, 'string', 'max:100'],
            'consent_document_id' => ['nullable', 'uuid', Rule::exists('documents', 'id')],
            'consent_expires_on' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
            'is_demo' => ['boolean'],
        ];
    }
}
