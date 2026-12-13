<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('contact_email')->nullable()->index();
            $t->string('contact_phone', 32)->nullable();
            $t->string('status', 16)->default('active');
            $t->boolean('sms_enabled')->default(false);
            $t->boolean('call_transfer_enabled')->default(false);
            $t->boolean('caller_memory_enabled')->default(false);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'created_at']);
            $t->index('created_at');
        });
        Schema::create('wallets', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('balance_paise')->default(0);
            $t->char('currency', 3)->default('INR');
            $t->timestamps();
        });
        Schema::create('wallet_transactions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $t->enum('type', ['credit', 'debit']);
            $t->unsignedBigInteger('amount_paise');
            $t->unsignedBigInteger('balance_after_paise');
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('idempotency_key')->nullable()->unique();
            $t->string('description')->nullable();
            $t->timestamps();
            $t->index(['wallet_id', 'created_at']);
            $t->index(['reference_type', 'reference_id']);
        });
        Schema::create('agents', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('status', 16)->default('active');
            $t->timestamps();
            $t->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('organizations');
    }
};
