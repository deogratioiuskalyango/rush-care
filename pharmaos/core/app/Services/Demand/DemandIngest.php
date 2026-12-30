<?php

namespace App\Services\Demand;

use App\Domain\Demand\ObservationRules;
use App\Models\DemandSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DemandIngest
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{id: string|null, status: string, problems?: list<string>}> one result per row, same order
     */
    public function ingest(DemandSource $source, array $rows): array
    {
        $today = CarbonImmutable::today();
        $now = CarbonImmutable::now('UTC');
        $results = [];
        $valid = [];
        foreach ($rows as $i => $row) {
            $problems = ObservationRules::problems($row, $today->toDateTimeImmutable());
            if ($problems) {
                $results[$i] = ['id' => $row['id'] ?? null, 'status' => 'rejected', 'problems' => $problems];

                continue;
            }
            $valid[$i] = [
                'id' => strtolower($row['id']), 'org_id' => $source->org_id, 'source_id' => $source->id,
                'external_code' => mb_substr((string) $row['external_code'], 0, 100),
                'external_name' => isset($row['external_name']) ? mb_substr((string) $row['external_name'], 0, 255) : null,
                'period_start' => $row['period_start'], 'period_end' => $row['period_end'],
                'qty_sold' => $row['qty_sold'], 'qty_on_hand' => $row['qty_on_hand'] ?? null,
                'stockout_days' => $row['stockout_days'] ?? null, 'uom' => mb_substr((string) $row['uom'], 0, 20),
                'price_minor' => $row['price_minor'] ?? null, 'currency' => $row['currency'] ?? null,
                'is_demo' => (bool) ($row['is_demo'] ?? $source->is_demo), 'received_at' => $now,
            ];
        }

        if ($valid) {
            DB::transaction(function () use ($valid, &$results, $source) {
                $seenIds = DB::table('demand_observations')->whereIn('id', array_column($valid, 'id'))->pluck('id')->flip()->map(fn () => true)->all();
                foreach ($valid as $i => $row) {
                    if (isset($seenIds[$row['id']])) {
                        $results[$i] = ['id' => $row['id'], 'status' => 'duplicate'];

                        continue;
                    }
                    // Same product and period already sent under another id: keep the first, tell the sender.
                    $inserted = DB::table('demand_observations')->insertOrIgnore($row);
                    $results[$i] = ['id' => $row['id'], 'status' => $inserted ? 'accepted' : 'duplicate_period'];
                    $seenIds[$row['id']] = true;
                }
                DB::table('demand_sources')->where('id', $source->id)->update(['last_received_at' => now()]);
            });
        }
        ksort($results);

        return array_values($results);
    }
}
