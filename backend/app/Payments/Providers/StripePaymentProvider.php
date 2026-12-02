<?php

namespace App\Payments\Providers;

use App\Models\PackagePurchase;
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

    public function publicConfiguration(): array
    {
        $key = (string) config('services.stripe.key');

        return [
            'provider' => $this->name(),
            'configured' => (bool) $key && (bool) config('services.stripe.secret') && (bool) config('services.stripe.webhook_secret'),
            'publishable_key_masked' => $key === '' ? null : '••••'.substr($key, -4),
        ];
    }

    public function createCheckout(PackagePurchase $purchase, string $successUrl, string $cancelUrl): array
    {
        $secret = config('services.stripe.secret');
        if (! $secret) {
            throw new RuntimeException('Stripe secret key is not configured.');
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
        $secret = config('services.stripe.webhook_secret');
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
}
