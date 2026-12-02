<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\CallLedgerEntry;
use App\Models\PackagePurchase;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class WalletService
{
    public function credit(Organization $organization, int $amount, Model $reference, ?string $description = null): WalletTransaction
    {
        return $this->apply($organization, $amount, $reference, 'credit', $description);
    }

    public function debit(Organization $organization, int $amount, Model $reference, ?string $description = null): WalletTransaction
    {
        return $this->apply($organization, $amount, $reference, 'debit', $description);
    }

    private function apply(Organization $organization, int $amount, Model $reference, string $type, ?string $description): WalletTransaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Wallet transaction amounts must be positive integers.');
        }
        if (! $reference instanceof PackagePurchase && ! $reference instanceof CallLedgerEntry) {
            throw new InvalidArgumentException('Wallet entries must reference a package purchase or call ledger entry.');
        }
        if (! $reference->exists || ! $reference->getKey()) {
            throw new InvalidArgumentException('Wallet entries require a saved reference model.');
        }
        if ((int) $reference->organization_id !== (int) $organization->id) {
            throw new InvalidArgumentException('The wallet reference must belong to the organization being charged.');
        }

        $referenceType = $reference->getMorphClass();
        $referenceId = (int) $reference->getKey();
        $idempotencyKey = $this->idempotencyKey($reference, $referenceType, $referenceId);

        try {
            return DB::transaction(function () use ($organization, $amount, $reference, $referenceType, $referenceId, $idempotencyKey, $type, $description): WalletTransaction {
                $wallet = Wallet::query()->firstOrCreate(
                    ['organization_id' => $organization->id],
                    ['balance_paise' => 0, 'currency' => 'INR'],
                );
                $wallet = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

                $existing = WalletTransaction::query()
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->first();

                if ($existing) {
                    return $existing;
                }
                $legacyOrDuplicate = WalletTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($legacyOrDuplicate) {
                    return $legacyOrDuplicate;
                }

                // Calls are billed even when they push the organization below zero.
                $balanceAfter = $type === 'credit'
                    ? $wallet->balance_paise + $amount
                    : $wallet->balance_paise - $amount;

                $wallet->forceFill(['balance_paise' => $balanceAfter])->save();

                return WalletTransaction::query()->create([
                    'wallet_id' => $wallet->id,
                    'type' => $type,
                    'amount_paise' => $amount,
                    'balance_after_paise' => $balanceAfter,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'idempotency_key' => $idempotencyKey,
                    'description' => $description,
                ]);
            }, attempts: 3);
        } catch (QueryException $exception) {
            // The composite unique index is the final guard for concurrent duplicate references.
            $existing = WalletTransaction::query()
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->orWhere('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function idempotencyKey(Model $reference, string $referenceType, int $referenceId): string
    {
        if ($reference instanceof PackagePurchase) {
            return 'purchase:'.$referenceId;
        }

        if (preg_match('/^campaign-contact-(\d+)(?:-attempt-\d+)?$/', $reference->call_reference, $matches)) {
            return 'campaign-contact:'.$matches[1];
        }

        return 'wallet:'.$referenceType.':'.$referenceId;
    }
}
