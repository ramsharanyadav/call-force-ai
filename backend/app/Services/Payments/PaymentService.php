<?php

namespace App\Services\Payments;

use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Payments\Contracts\PaymentProvider;
use App\Payments\PaymentWebhook;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PaymentService
{
    public function __construct(private readonly PaymentProvider $provider) {}

    public function startCheckout(Organization $organization, Package $package, string $idempotencyKey): array
    {
        $purchaseKey = 'org-'.$organization->id.':'.$idempotencyKey;
        $purchase = PackagePurchase::query()->firstOrCreate(
            ['idempotency_key' => $purchaseKey],
            [
                'organization_id' => $organization->id,
                'organization_name' => $organization->name,
                'package_id' => $package->id,
                'package_name' => $package->name,
                'amount_paise' => $package->price_paise,
                'credit_paise' => $package->credit_paise,
                'currency' => 'INR',
                'status' => 'pending',
                'gateway' => $this->provider->name(),
            ],
        );

        if ($purchase->organization_id !== $organization->id || $purchase->package_id !== $package->id) {
            throw new RuntimeException('That idempotency key was already used for another purchase.');
        }

        if ($purchase->status === 'paid') {
            throw new RuntimeException('This purchase has already been paid.');
        }

        if ($purchase->gateway_reference && $purchase->checkout_url) {
            return ['purchase' => $purchase, 'checkout_url' => $purchase->checkout_url];
        }

        $returnUrl = rtrim((string) config('payments.frontend_url'), '/');
        $session = $this->provider->createCheckout(
            $purchase,
            $returnUrl.'/payments/success?purchase_id='.$purchase->id,
            $returnUrl.'/payments/cancel?purchase_id='.$purchase->id,
        );

        $purchase->forceFill([
            'gateway_reference' => $session['id'],
            'checkout_url' => $session['url'],
        ])->save();

        return ['purchase' => $purchase->refresh(), 'checkout_url' => $session['url']];
    }

    public function processWebhook(PaymentWebhook $event): bool
    {
        return DB::transaction(function () use ($event): bool {
            $inserted = DB::table('payment_webhook_events')->insertOrIgnore([
                'gateway' => $this->provider->name(),
                'event_id' => $event->eventId,
                'event_type' => $event->eventType,
                'processed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            if (! in_array($event->eventType, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
                || $event->paymentStatus !== 'paid' || ! $event->purchaseId) {
                return true;
            }

            $purchase = PackagePurchase::query()->lockForUpdate()->findOrFail($event->purchaseId);
            if ($purchase->gateway !== $this->provider->name()) {
                throw new RuntimeException('The payment provider does not match this purchase.');
            }

            if ($event->amountPaise !== $purchase->amount_paise) {
                throw new RuntimeException('The paid amount does not match the purchase amount.');
            }

            if ($purchase->gateway_reference && $event->paymentReference !== $purchase->gateway_reference) {
                throw new RuntimeException('The payment reference does not match the purchase.');
            }

            if ($purchase->status === 'paid') {
                return true;
            }

            $wallet = Wallet::query()->where('organization_id', $purchase->organization_id)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = Wallet::query()->create([
                    'organization_id' => $purchase->organization_id,
                    'balance_paise' => 0,
                    'currency' => $purchase->currency,
                ]);
                $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            }

            $wallet->balance_paise += $purchase->credit_paise;
            $wallet->save();

            WalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'type' => 'credit',
                'amount_paise' => $purchase->credit_paise,
                'balance_after_paise' => $wallet->balance_paise,
                'reference_type' => PackagePurchase::class,
                'reference_id' => $purchase->id,
                'idempotency_key' => 'purchase:'.$purchase->id,
                'description' => 'Wallet credit for '.$purchase->package_name,
            ]);

            $purchase->forceFill(['status' => 'paid', 'paid_at' => now()])->save();

            return true;
        }, attempts: 3);
    }
}
