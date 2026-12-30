<?php

namespace Botble\RushCare\Integrations\Payments;

use Botble\RushCare\Contracts\PaymentProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Development provider: nothing is charged. Payments stay pending until someone confirms
 * them by hand (the owner checks their MoMo statement), so no money moves in dev.
 */
class ManualPaymentProvider implements PaymentProvider
{
    public function request(int $amountUgx, string $description, string $payerPhone): array
    {
        $reference = 'manual-'.Str::uuid7()->toString();
        Log::info('[rush-care payment] manual request '.$reference.': UGX '.$amountUgx.' for '.$description);

        return ['reference' => $reference, 'redirect_url' => null];
    }

    public function status(string $reference): string
    {
        return 'pending';
    }
}
