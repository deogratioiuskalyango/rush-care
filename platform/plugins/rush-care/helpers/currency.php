<?php

/*
 * Currency helpers the Payment plugin expects from E-commerce, which Rush Care
 * doesn't use. Without them Admin → Payments → Payment methods crashes
 * ("Call to undefined function get_application_currency"). Ported from IRON's
 * iron-command/helpers/currency.php, changed to UGX with no decimals.
 *
 * shortcut: one fixed currency (UGX) and no ec_currencies table; payment
 * gateways that don't list UGX as supported would make the payment-method view
 * query that missing table. Upgrade if a non-UGX gateway is ever enabled.
 * cms_currency() (used only by Pesapal's e-commerce checkout) is not provided;
 * Rush Care billing calls Pesapal through its own PaymentProvider (Phase 5).
 */

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

if (! function_exists('rush_care_currency')) {
    function rush_care_currency(): Model
    {
        static $currency = null;

        return $currency ??= (new class extends Model
        {
            protected $table = 'ec_currencies';

            protected $guarded = [];
        })->forceFill([
            'id' => 0,
            'title' => 'UGX',
            'symbol' => 'UGX',
            'is_prefix_symbol' => true,
            'decimals' => 0,
            'is_default' => true,
            'exchange_rate' => 1,
        ]);
    }
}

if (! function_exists('get_application_currency')) {
    function get_application_currency(): Model
    {
        return rush_care_currency();
    }
}

if (! function_exists('get_application_currency_id')) {
    function get_application_currency_id(): ?int
    {
        return null;
    }
}

if (! function_exists('get_all_currencies')) {
    function get_all_currencies(): Collection
    {
        return collect([rush_care_currency()]);
    }
}

if (! function_exists('format_price')) {
    /** "UGX 12,500". Fractions (e.g. a percentage fee) round to whole shillings for display only. */
    function format_price($price, $currency = null, bool $withoutCurrency = false, bool $useSymbol = true): string
    {
        $formatted = number_format((int) round((float) $price));

        return $withoutCurrency ? $formatted : 'UGX '.$formatted;
    }
}
