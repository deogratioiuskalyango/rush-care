<?php

namespace Botble\RushCare\Listeners;

use Botble\RushCare\Services\WebPrescriptionService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Runs on `ecommerce_post_checkout`, before the order is created: a cart with prescription-only items is
 * refused until this browser has uploaded a prescription. The pharmacist still checks it before dispatch.
 */
class RequirePrescriptionAtCheckout
{
    public function __construct(private WebPrescriptionService $prescriptions) {}

    public function handle(mixed $products): void
    {
        $ids = $products instanceof Collection ? $products->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [];
        $items = $this->prescriptions->prescriptionItems($ids);
        if ($items === [] || $this->prescriptions->pendingInSession() !== []) {
            return;
        }

        throw ValidationException::withMessages(['prescription' => trans('plugins/rush-care::storefront.rx.checkout_refused', [
            'items' => implode(', ', $items), 'url' => route('public.rushcare.prescription'),
        ])]);
    }
}
