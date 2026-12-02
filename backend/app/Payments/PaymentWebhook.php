<?php

namespace App\Payments;

final readonly class PaymentWebhook
{
    public function __construct(
        public string $eventId,
        public string $eventType,
        public ?int $purchaseId,
        public ?string $paymentReference,
        public ?string $paymentStatus,
        public ?int $amountPaise,
    ) {}
}
