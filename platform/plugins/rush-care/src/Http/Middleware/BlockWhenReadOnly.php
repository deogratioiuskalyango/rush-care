<?php

namespace Botble\RushCare\Http\Middleware;

use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\BillingService;
use Botble\RushCare\Support\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Past the grace period a shop can't change stock, products, staff or phones until it pays.
 * Selling, syncing, voids, cash counts, repayments and paying are never blocked: the counter
 * keeps working whatever the bill says.
 */
class BlockWhenReadOnly
{
    public function __construct(private ShopContext $context, private BillingService $billing) {}

    public function handle(Request $request, Closure $next): Response
    {
        $shop = Shop::query()->find($this->context->shopId());
        if ($shop !== null && $this->billing->isReadOnly($shop)) {
            $message = trans('plugins/rush-care::counter.billing.read_only_blocked');
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 402);
            }

            return redirect()->route('rush-care.counter.billing')->with('status', $message);
        }

        return $next($request);
    }
}
