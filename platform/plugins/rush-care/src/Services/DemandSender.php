<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\Demand\WeeklyDemand;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Sends one finished week of storefront sales to PharmaOS. Counter sales join here once Phase 1 exists. */
class DemandSender
{
    private const BATCH = 500; // PharmaOS takes up to 1000 rows a call

    /** @return list<array{code: string, name: string, qty: int, unit_price: int}> */
    public function soldLines(string $weekStart): array
    {
        // Week boundaries are Kampala days; order times are stored in the app's timezone.
        $from = CarbonImmutable::parse($weekStart, WeeklyDemand::TZ)->startOfDay()->setTimezone(config('app.timezone'));
        $to = $from->addWeek();

        return DB::table('ec_order_product as op')
            ->join('ec_orders as o', 'o.id', '=', 'op.order_id')
            ->leftJoin('ec_products as p', 'p.id', '=', 'op.product_id')
            ->where('o.status', 'completed')
            ->where('o.completed_at', '>=', $from)
            ->where('o.completed_at', '<', $to)
            ->get(['p.sku', 'op.product_id', 'op.product_name', 'op.qty', 'op.price'])
            ->map(fn ($r) => [
                'code' => (string) ($r->sku ?: 'RC-PID-'.$r->product_id),
                'name' => (string) $r->product_name,
                'qty' => (int) $r->qty,
                'unit_price' => (int) round((float) $r->price),
            ])->all();
    }

    /**
     * @return array{observations: int, accepted: int, duplicate: int, refused: list<string>}
     */
    public function send(string $weekStart): array
    {
        if (! WeeklyDemand::hasEnded($weekStart, new \DateTimeImmutable)) {
            throw new RuntimeException("The week of {$weekStart} hasn't ended yet in Kampala.");
        }
        $url = rtrim((string) config('plugins.rush-care.rush-care.pharmaos.url'), '/');
        $key = (string) config('plugins.rush-care.rush-care.pharmaos.key');
        if ($url === '' || $key === '') {
            throw new RuntimeException('PharmaOS is not set up: add RUSH_CARE_PHARMAOS_URL and RUSH_CARE_PHARMAOS_KEY to .env.');
        }

        $observations = WeeklyDemand::observations($this->soldLines($weekStart), $weekStart);
        $summary = ['observations' => count($observations), 'accepted' => 0, 'duplicate' => 0, 'refused' => []];

        foreach (array_chunk($observations, self::BATCH) as $batch) {
            $response = Http::withToken($key)->acceptJson()->timeout(30)->retry(2, 2000, throw: false)
                ->post("{$url}/api/v1/demand/observations", ['observations' => $batch]);
            if (! $response->successful()) {
                throw new RuntimeException("PharmaOS refused the batch (HTTP {$response->status()}): ".($response->json('message') ?? 'no message'));
            }
            foreach ($response->json('results', []) as $i => $r) {
                match ($r['status'] ?? null) {
                    'accepted' => $summary['accepted']++,
                    'duplicate' => $summary['duplicate']++, // already sent: resending a week is safe
                    default => $summary['refused'][] = ($batch[$i]['external_code'] ?? '?').': '.implode('; ', (array) ($r['problems'] ?? $r['status'] ?? 'refused')),
                };
            }
        }

        return $summary;
    }
}
