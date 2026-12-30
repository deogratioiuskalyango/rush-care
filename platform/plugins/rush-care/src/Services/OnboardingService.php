<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Device;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\Staff;

/**
 * First-run checklist for a new shop. Each step is "done" when the shop has actually done it,
 * so there is no wizard state to get out of step with the real data. Call inside the shop's context.
 */
class OnboardingService
{
    /** @return list<array{key: string, done: bool, route: string}> */
    public function steps(Shop $shop): array
    {
        return [
            ['key' => 'stock', 'done' => Batch::query()->exists(), 'route' => route('rush-care.counter.import')],
            ['key' => 'staff', 'done' => Staff::query()->exists(), 'route' => route('rush-care.counter.team')],
            ['key' => 'device', 'done' => Device::query()->whereNotNull('paired_at')->exists(), 'route' => route('rush-care.counter.team')],
            ['key' => 'sale', 'done' => Sale::query()->exists(), 'route' => route('rush-care.counter.sell')],
            ['key' => 'summary', 'done' => (bool) $shop->summary_phone, 'route' => route('rush-care.counter.owner').'#rc-sum'],
        ];
    }

    /** Shown until every step is done or the owner hides it. */
    public function show(Shop $shop): bool
    {
        return $shop->getAttribute('setup_done_at') === null;
    }

    public function finish(Shop $shop): void
    {
        $shop->forceFill(['setup_done_at' => now()])->save();
    }
}
