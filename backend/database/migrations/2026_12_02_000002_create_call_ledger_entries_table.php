<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('call_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            $table->string('call_reference', 100)->unique();
            $table->string('direction', 12);
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedBigInteger('cost_paise');
            $table->unsignedBigInteger('revenue_paise');
            $table->char('currency', 3)->default('INR');
            $table->timestamps();
            $table->index(['organization_id', 'started_at']);
            $table->index(['agent_id', 'started_at']);
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_ledger_entries');
    }
};
