<?php

namespace App\Payments\Contracts;

use App\Models\PackagePurchase;
use App\Payments\PaymentWebhook;

interface PaymentProvider
{
    public function name(): string;

    /** Minimum amount accepted by this provider, in the application's minor unit. */
    public function minimumChargePaise(): int;

    /** Return only safe, masked values suitable for an admin UI. */
    public function publicConfiguration(): array;

    /** @return array{id: string, url: string} */
    public function createCheckout(PackagePurchase $purchase, string $successUrl, string $cancelUrl): array;

    /** @return array{id: string, status: string, payment_status: string, amount_total: int, currency: string, client_reference_id: ?string, purchase_id: ?string, organization_id: ?string} */
    public function retrieveCheckout(PackagePurchase $purchase): array;

    public function parseWebhook(string $payload, array $headers): PaymentWebhook;
}
