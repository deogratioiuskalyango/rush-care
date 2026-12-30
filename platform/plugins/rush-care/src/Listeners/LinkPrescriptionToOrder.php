<?php

namespace Botble\RushCare\Listeners;

use Botble\Ecommerce\Events\OrderPlacedEvent;
use Botble\RushCare\Services\WebPrescriptionService;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The prescriptions this browser sent go with the order it just placed. */
class LinkPrescriptionToOrder
{
    public function __construct(private WebPrescriptionService $prescriptions) {}

    public function handle(OrderPlacedEvent $event): void
    {
        try {
            $ids = $this->prescriptions->pendingInSession();
            if ($ids !== []) {
                $this->prescriptions->linkToOrder($ids, (int) $event->order->getKey());
                session()->forget(WebPrescriptionService::SESSION_KEY);
            }
        } catch (Throwable $e) {
            // Never break checkout; the pharmacist can still match it by name and phone.
            Log::error('Rush Care: web prescription not linked to order', ['order' => $event->order->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
