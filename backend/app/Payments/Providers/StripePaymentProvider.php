<?php

namespace App\Payments\Providers;

use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use App\Payments\Contracts\PaymentProvider;
use App\Payments\PaymentWebhook;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class StripePaymentProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'stripe';
    }

    public function minimumChargePaise(): int
    {
        return 50;
    }

    public function publicConfiguration(): array
    {
        $credentials = $this->credentials();
        $key = (string) $credentials['publishable_key'];

        return [
            'provider' => $this->name(),
            'configured' => (bool) $credentials['secret_key'],
            'webhook_configured' => (bool) $credentials['webhook_secret'],
            'publishable_key_masked' => $key === '' ? null : '••••'.substr($key, -4),
            'minimum_charge_paise' => $this->minimumChargePaise(),
        ];
    }

    public function retrieveCheckout(PackagePurchase $purchase): array
    {
        $secret = $this->credentials()['secret_key'];
        if (! $secret || ! $purchase->gateway_reference) {
            throw new RuntimeException('Stripe checkout session cannot be verified.');
        }

        $response = Http::withBasicAuth($secret, '')->timeout(15)
            ->get('https://api.stripe.com/v1/checkout/sessions/'.urlencode($purchase->gateway_reference));
        $response->throw();
        $data = $response->json();

        if (! is_array($data) || ! is_string($data['id'] ?? null)) {
            throw new RuntimeException('Stripe returned an invalid checkout session.');
        }

        return [
            'id' => $data['id'],
            'status' => (string) ($data['status'] ?? ''),
            'payment_status' => (string) ($data['payment_status'] ?? ''),
            'amount_total' => (int) ($data['amount_total'] ?? 0),
            'currency' => strtoupper((string) ($data['currency'] ?? '')),
            'client_reference_id' => is_string($data['client_reference_id'] ?? null) ? $data['client_reference_id'] : null,
            'purchase_id' => is_string($data['metadata']['purchase_id'] ?? null) ? $data['metadata']['purchase_id'] : null,
            'organization_id' => is_string($data['metadata']['organization_id'] ?? null) ? $data['metadata']['organization_id'] : null,
        ];
    }

    public function createCheckout(PackagePurchase $purchase, string $successUrl, string $cancelUrl): array
    {
        $secret = $this->credentials()['secret_key'];
        if (! $secret) {
            throw new RuntimeException('Stripe secret key is not configured.');
        }
        if ($purchase->amount_paise < $this->minimumChargePaise()) {
            throw new RuntimeException('Stripe requires a minimum INR checkout amount of 50 paise (₹0.50).');
        }

        $response = Http::asForm()->withBasicAuth($secret, '')->timeout(15)
            ->withHeaders(['Idempotency-Key' => 'purchase-'.$purchase->id])
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'client_reference_id' => (string) $purchase->id,
                'metadata[purchase_id]' => (string) $purchase->id,
                'metadata[organization_id]' => (string) $purchase->organization_id,
                'line_items[0][quantity]' => 1,
                'line_items[0][price_data][currency]' => strtolower($purchase->currency),
                'line_items[0][price_data][unit_amount]' => $purchase->amount_paise,
                'line_items[0][price_data][product_data][name]' => $purchase->package_name,
            ]);

        $response->throw();
        $data = $response->json();
        if (! is_string($data['id'] ?? null) || ! is_string($data['url'] ?? null)) {
            throw new RuntimeException('Stripe returned an invalid checkout session.');
        }

        return ['id' => $data['id'], 'url' => $data['url']];
    }

    public function parseWebhook(string $payload, array $headers): PaymentWebhook
    {
        $secret = $this->credentials()['webhook_secret'];
        $headers = array_change_key_case($headers);
        $signature = $headers['stripe-signature'][0] ?? null;
        if (! $secret || ! $signature) {
            throw new RuntimeException('Stripe webhook signature is not configured or missing.');
        }

        $parts = collect(explode(',', $signature))->mapWithKeys(function (string $part): array {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);

            return [$key => $value];
        });
        $timestamp = $parts->get('t');
        preg_match_all('/(?:^|,)\s*v1=([a-f0-9]+)/i', $signature, $matches);
        $signatures = $matches[1] ?? [];
        $signatureValue = $parts->get('v1');
        if (! $timestamp || ! $signatureValue || abs(time() - (int) $timestamp) > 300) {
            throw new RuntimeException('Stripe webhook signature is invalid or expired.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        if (! collect($signatures ?: [$signatureValue])->contains(fn (string $value): bool => hash_equals($expected, $value))) {
            throw new RuntimeException('Stripe webhook signature does not match.');
        }

        $event = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $object = $event['data']['object'] ?? [];
        $id = $event['id'] ?? null;
        if (! is_string($id) || ! Str::startsWith($id, 'evt_')) {
            throw new RuntimeException('Stripe webhook event is invalid.');
        }

        $purchaseId = $object['metadata']['purchase_id'] ?? $object['client_reference_id'] ?? null;

        return new PaymentWebhook(
            eventId: $id,
            eventType: (string) ($event['type'] ?? ''),
            purchaseId: is_numeric($purchaseId) ? (int) $purchaseId : null,
            paymentReference: is_string($object['id'] ?? null) ? $object['id'] : null,
            paymentStatus: is_string($object['payment_status'] ?? null) ? $object['payment_status'] : null,
            amountPaise: is_numeric($object['amount_total'] ?? null) ? (int) $object['amount_total'] : null,
        );
    }

    /** @return array{publishable_key: ?string, secret_key: ?string, webhook_secret: ?string} */
    private function credentials(): array
    {
        $stored = PaymentGatewayConfig::query()->where('provider', $this->name())->first();

        return [
            'publishable_key' => $stored?->publishable_key ?: config('services.stripe.key'),
            'secret_key' => $stored?->secret_key ?: config('services.stripe.secret'),
            'webhook_secret' => $stored?->webhook_secret ?: config('services.stripe.webhook_secret'),
        ];
    }
}
