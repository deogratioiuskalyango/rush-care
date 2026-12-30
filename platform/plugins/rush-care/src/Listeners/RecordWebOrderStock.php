<?php

namespace Botble\RushCare\Listeners;

use Botble\Ecommerce\Events\OrderCancelledEvent;
use Botble\Ecommerce\Events\OrderPlacedEvent;
use Botble\RushCare\Services\StorefrontStock;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Web orders go on the storefront shop's stock ledger; cancelled ones come off it. */
class RecordWebOrderStock
{
    public function __construct(private StorefrontStock $stock) {}

    public function handle(OrderPlacedEvent|OrderCancelledEvent $event): void
    {
        try {
            $event instanceof OrderPlacedEvent ? $this->stock->recordOrder($event->order) : $this->stock->cancelOrder($event->order);
        } catch (Throwable $e) {
            // Never break checkout over stock bookkeeping; the 10-minute sync keeps the website quantity right.
            Log::error('Rush Care: web order stock not recorded', ['order' => $event->order->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
