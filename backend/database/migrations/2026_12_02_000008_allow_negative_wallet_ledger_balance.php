<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->bigInteger('balance_after_paise')->change();
        });
    }

    public function down(): void
    {
        // Keep the snapshot signed: wallet debits are allowed to take balances below zero.
    }
};
