<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->text('description')->nullable();
            $t->unsignedBigInteger('price_paise');
            $t->unsignedBigInteger('credit_paise');
            $t->unsignedSmallInteger('validity_days')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['is_active', 'created_at']);
        });
        Schema::create('package_purchases', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->string('organization_name');
            $t->foreignId('package_id')->constrained()->restrictOnDelete();
            $t->string('package_name');
            $t->unsignedBigInteger('amount_paise');
            $t->unsignedBigInteger('credit_paise');
            $t->char('currency', 3)->default('INR');
            $t->string('status', 16)->default('pending');
            $t->string('gateway', 32)->nullable();
            $t->string('gateway_reference')->nullable()->unique();
            $t->string('idempotency_key')->nullable()->unique();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'created_at']);
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_purchases');
        Schema::dropIfExists('packages');
    }
};
