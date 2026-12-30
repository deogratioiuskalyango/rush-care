<?php

namespace Botble\RushCare\Integrations\Payments;

use Botble\RushCare\Contracts\PaymentProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pesapal API 3.0 (a licensed aggregator: MoMo, Airtel Money, cards). Money goes to Rush Care's Pesapal
 * merchant account, never through this server. Sandbox by default.
 * VERIFY each call against Pesapal's current API 3.0 docs with sandbox keys before going live (Human task 12).
 */
class PesapalPaymentProvider implements PaymentProvider
{
    private const BASE = ['sandbox' => 'https://cybqa.pesapal.com/pesapalv3', 'live' => 'https://pay.pesapal.com/v3'];

    /** @param  array{env: string, key: ?string, secret: ?string, ipn_id: ?string, callback_url: string}  $config */
    public function __construct(private readonly array $config) {}

    private function base(): string
    {
        return self::BASE[$this->config['env']] ?? self::BASE['sandbox'];
    }

    private function token(): string
    {
        if (! $this->config['key'] || ! $this->config['secret']) {
            throw new RuntimeException('Pesapal keys are not set.');
        }

        // Tokens last 5 minutes; reuse one for 4.
        return Cache::remember('rc-pesapal-token-'.$this->config['env'], 240, function (): string {
            $res = Http::acceptJson()->timeout(20)->post($this->base().'/api/Auth/RequestToken', [
                'consumer_key' => $this->config['key'], 'consumer_secret' => $this->config['secret'],
            ])->throw()->json();
            if (empty($res['token'])) {
                throw new RuntimeException('Pesapal refused the keys: '.($res['error']['message'] ?? 'no token'));
            }

            return (string) $res['token'];
        });
    }

    public function request(int $amountUgx, string $description, string $payerPhone): array
    {
        if (! $this->config['ipn_id']) {
            throw new RuntimeException('Pesapal IPN id is not set (register the IPN URL first).');
        }
        $res = Http::acceptJson()->timeout(20)->withToken($this->token())->post($this->base().'/api/Transactions/SubmitOrderRequest', [
            'id' => (string) Str::uuid7(),
            'currency' => 'UGX',
            'amount' => $amountUgx,
            'description' => Str::limit($description, 100, ''),
            'callback_url' => $this->config['callback_url'],
            'notification_id' => $this->config['ipn_id'],
            'billing_address' => ['phone_number' => $payerPhone, 'country_code' => 'UG'],
        ])->throw()->json();
        if (empty($res['order_tracking_id']) || empty($res['redirect_url'])) {
            throw new RuntimeException('Pesapal did not start the payment: '.($res['error']['message'] ?? 'no tracking id'));
        }

        return ['reference' => (string) $res['order_tracking_id'], 'redirect_url' => (string) $res['redirect_url']];
    }

    public function status(string $reference): string
    {
        $res = Http::acceptJson()->timeout(20)->withToken($this->token())
            ->get($this->base().'/api/Transactions/GetTransactionStatus', ['orderTrackingId' => $reference])->throw()->json();

        // status_code: 0 invalid, 1 completed, 2 failed, 3 reversed.
        return match ((int) ($res['status_code'] ?? -1)) {
            1 => 'paid',
            2, 3 => 'failed',
            default => 'pending',
        };
    }
}
