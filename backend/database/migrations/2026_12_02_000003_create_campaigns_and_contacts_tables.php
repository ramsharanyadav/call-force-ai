<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('agent_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('status', 16)->default('draft');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['agent_id', 'status']);
        });

        Schema::create('campaign_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('phone_e164', 16);
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedBigInteger('cost_paise')->default(0);
            $table->unsignedBigInteger('revenue_paise')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'phone_e164']);
            $table->index(['campaign_id', 'status', 'id']);
            $table->index(['phone_e164', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_contacts');
        Schema::dropIfExists('campaigns');
    }
};
