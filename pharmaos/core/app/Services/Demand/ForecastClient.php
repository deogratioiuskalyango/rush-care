<?php

namespace App\Services\Demand;

use App\Models\ForecastRun;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Builds the weekly demand series for a product and asks PharmaAI (pharmaos/ai) to forecast it. */
class ForecastClient
{
    /** @return list<array{week_start: string, qty_sold: int}> consecutive weeks; weeks with no data are 0 */
    public function weeklySeries(Product $product, ?string $region, string $from, string $to): array
    {
        $rows = DB::table('demand_observations as o')
            ->join('demand_sources as s', 's.id', '=', 'o.source_id')
            ->join('product_mappings as m', function ($j) {
                $j->on('m.external_code', '=', 'o.external_code')
                    ->where(fn ($q) => $q->whereColumn('m.source_id', 'o.source_id')->orWhereNull('m.source_id'));
            })
            ->where('m.product_id', $product->id)
            ->whereBetween('o.period_start', [$from, $to])
            ->when($region, fn ($q) => $q->where('s.region', $region))
            ->whereNotNull('s.consent_document_id')
            ->where(fn ($q) => $q->whereNull('s.consent_expires_on')->orWhere('s.consent_expires_on', '>=', now()->toDateString()))
            ->groupByRaw("date_trunc('week', o.period_start)")
            ->selectRaw("to_char(date_trunc('week', o.period_start), 'YYYY-MM-DD') as week_start, sum(o.qty_sold)::bigint as qty")
            ->pluck('qty', 'week_start');

        $series = [];
        $week = CarbonImmutable::parse($from)->startOfWeek();
        $last = CarbonImmutable::parse($to)->startOfWeek();
        while ($week <= $last) {
            $key = $week->toDateString();
            $series[] = ['week_start' => $key, 'qty_sold' => (int) ($rows[$key] ?? 0)];
            $week = $week->addWeek();
        }

        return $series;
    }

    public function forecast(Product $product, ?string $region, string $from, string $to, int $horizonWeeks, ?string $userId): ForecastRun
    {
        // The current week isn't over: its low partial count would drag every method down. Stop at last Sunday (Kampala).
        $lastComplete = CarbonImmutable::now('Africa/Kampala')->startOfWeek()->subDay()->toDateString();
        $series = $this->weeklySeries($product, $region, $from, min($to, $lastComplete));
        // Weeks before the first recorded sale mean "not sending yet", not "sold nothing": leave them out.
        while ($series !== [] && $series[0]['qty_sold'] === 0) {
            array_shift($series);
        }
        $url = rtrim((string) config('services.pharmaos_ai.url'), '/');
        $token = (string) config('services.pharmaos_ai.token');
        if ($url === '' || $token === '') {
            throw new RuntimeException('PharmaAI is not configured (PHARMAOS_AI_URL, PHARMAOS_AI_TOKEN).');
        }
        $response = Http::withToken($token)->timeout(30)->post("{$url}/v1/forecast", [
            'horizon' => $horizonWeeks,
            'series' => [['key' => $product->id.':'.($region ?? 'all'), 'values' => array_column($series, 'qty_sold')]],
        ])->throw()->json();
        $result = $response['results'][0];

        return ForecastRun::create([
            'product_id' => $product->id, 'region' => $region, 'horizon_weeks' => $horizonWeeks,
            'status' => $result['status'], 'method' => $result['method'], 'wape' => $result['wape'] ?? null,
            'model_version' => $response['model_version'], 'input' => $series, 'result' => $result, 'requested_by' => $userId,
        ]);
    }
}
