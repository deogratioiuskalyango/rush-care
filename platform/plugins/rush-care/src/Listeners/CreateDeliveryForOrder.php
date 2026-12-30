<?php

namespace Botble\RushCare\Listeners;

use Botble\Ecommerce\Events\OrderPlacedEvent;
use Botble\RushCare\Services\DeliveryService;
use Illuminate\Support\Facades\Log;
use Throwable;

class CreateDeliveryForOrder
{
    public function __construct(private DeliveryService $deliveries) {}

    public function handle(OrderPlacedEvent $event): void
    {
        try {
            $this->deliveries->createForOrder($event->order);
        } catch (Throwable $e) {
            // Never break checkout over delivery bookkeeping; staff can create it from the Deliveries page.
            Log::error('Rush Care: could not create delivery', ['order' => $event->order->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
