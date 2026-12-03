<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('monthly_finance_reports', function (Blueprint $table): void {
            $table->id();
            $table->date('period_start')->unique();
            $table->date('period_end');
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('recipient_count')->default(0);
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamps();

            $table->index(['status', 'dispatched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_finance_reports');
    }
};
