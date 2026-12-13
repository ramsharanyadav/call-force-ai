<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StartCheckoutRequest;
use App\Http\Requests\UpdatePaymentGatewayConfigRequest;
use App\Http\Resources\PackagePurchaseResource;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PaymentGatewayConfig;
use App\Payments\Contracts\PaymentProvider;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class PaymentController extends Controller
{
    public function checkout(StartCheckoutRequest $request, PaymentService $payments, PaymentProvider $provider): JsonResponse
    {
        $data = $request->validated();
        $organization = Organization::query()->findOrFail($data['organization_id']);
        $package = Package::query()->whereKey($data['package_id'])->where('is_active', true)->firstOrFail();

        if ($package->price_paise < $provider->minimumChargePaise()) {
            return response()->json(['message' => 'Stripe requires a minimum INR package price of 50 paise (₹0.50). Edit the package price and retry.'], 422);
        }
        if (! $provider->publicConfiguration()['configured']) {
            return response()->json(['message' => 'Stripe is not ready. Configure the Stripe secret key before checkout.'], 422);
        }

        try {
            $result = $payments->startCheckout($organization, $package, $data['idempotency_key']);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Checkout could not be started. Check payment configuration and try again.'], 422);
        }

        return response()->json([
            'data' => PackagePurchaseResource::make($result['purchase']),
            'checkout_url' => $result['checkout_url'],
        ], 201);
    }

    public function checkoutStatus(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'purchase_id' => ['required', 'integer', 'exists:package_purchases,id'],
        ]);

        try {
            $purchase = $payments->refreshCheckoutStatus((int) $data['purchase_id']);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Stripe could not confirm this checkout yet. Refresh purchase history and try again.'], 502);
        }

        return response()->json(['data' => PackagePurchaseResource::make($purchase)]);
    }

    public function webhook(Request $request, PaymentProvider $provider, PaymentService $payments): JsonResponse
    {
        try {
            $event = $provider->parseWebhook($request->getContent(), $request->headers->all());
            $processed = $payments->processWebhook($event);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Invalid payment webhook.'], 400);
        }

        return response()->json(['received' => true, 'processed' => $processed]);
    }

    public function gateway(PaymentProvider $provider): JsonResponse
    {
        return response()->json(['data' => $provider->publicConfiguration()]);
    }

    public function updateGateway(UpdatePaymentGatewayConfigRequest $request, PaymentProvider $provider): JsonResponse
    {
        PaymentGatewayConfig::query()->updateOrCreate(
            ['provider' => $provider->name()],
            $request->validated(),
        );

        return response()->json(['data' => $provider->publicConfiguration()]);
    }
}
