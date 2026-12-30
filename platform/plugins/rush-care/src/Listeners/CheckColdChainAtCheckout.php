<?php

namespace Botble\RushCare\Listeners;

use Botble\RushCare\Domain\DeliveryFlow;
use Botble\RushCare\Domain\ZoneShape;
use Botble\RushCare\Models\DeliveryZone;
use Botble\RushCare\Services\DeliveryService;
use Botble\RushCare\Services\StorefrontStock;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Runs on `ecommerce_post_checkout`, before the order is created: a cart with keep-cold medicines
 * is refused unless the delivery address (map pin first, then the typed area) falls in a zone marked
 * cold-chain OK. It also keeps the pin in the session for the delivery record.
 */
class CheckColdChainAtCheckout
{
    public function __construct(private StorefrontStock $stock) {}

    /** @param  array<string, mixed>  $sessionData */
    public function handle(mixed $products, mixed $request, mixed $token, array $sessionData): void
    {
        $pin = $request instanceof Request ? ZoneShape::pin($request->input('rc_pin_lat'), $request->input('rc_pin_lng')) : null;
        // Remember the pin for CreateDeliveryForOrder (or drop a stale one from an earlier try).
        $pin ? session()->put(DeliveryService::PIN_SESSION_KEY, $pin) : session()->forget(DeliveryService::PIN_SESSION_KEY);

        $ids = $products instanceof Collection ? $products->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [];
        $cold = $this->stock->coldChainNames($ids);
        if ($cold === []) {
            return;
        }

        $address = collect([Arr::get($sessionData, 'address'), Arr::get($sessionData, 'city'), Arr::get($sessionData, 'state')])
            ->filter(fn ($v) => is_string($v) && $v !== '')->implode(', ');
        $zones = DeliveryZone::query()->where('active', true)->orderBy('order')->get()
            ->map(fn (DeliveryZone $z) => ['id' => $z->getKey(), 'keywords' => (array) $z->keywords, 'cold_chain_ok' => $z->cold_chain_ok, 'area' => $z->area])
            ->all();

        if (! DeliveryFlow::coldDeliveryAllowed($address, $zones, $pin)) {
            throw ValidationException::withMessages(['address' => trans('plugins/rush-care::storefront.cold_chain.refused', ['items' => implode(', ', $cold)])]);
        }
    }
}
