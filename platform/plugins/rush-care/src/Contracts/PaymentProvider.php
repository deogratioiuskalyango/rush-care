<?php

namespace Botble\RushCare\Contracts;

/**
 * Collects money through a licensed aggregator (Pesapal later). Rush Care never holds funds.
 * Amounts are integer UGX.
 */
interface PaymentProvider
{
    /**
     * Starts a payment and returns the provider's reference and where to send the payer
     * (null when the payer has nothing to open, e.g. a cash or manual payment).
     *
     * @return array{reference: string, redirect_url: ?string}
     */
    public function request(int $amountUgx, string $description, string $payerPhone): array;

    /** Returns 'pending', 'paid' or 'failed' for a reference from request(). */
    public function status(string $reference): string;
}
