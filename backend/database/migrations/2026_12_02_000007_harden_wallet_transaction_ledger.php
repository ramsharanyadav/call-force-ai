<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->bigInteger('balance_paise')->default(0)->change();
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropIndex('wallet_transactions_reference_type_reference_id_index');
            $table->unique(['reference_type', 'reference_id'], 'wallet_transactions_reference_unique');
            $table->string('reference_type')->nullable(false)->change();
            $table->unsignedBigInteger('reference_id')->nullable(false)->change();
            $table->bigInteger('balance_after_paise')->change();
            $table->dropColumn('updated_at');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_amount_positive CHECK (amount_paise > 0)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT wallet_transactions_amount_positive');
        }

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropUnique('wallet_transactions_reference_unique');
            $table->index(['reference_type', 'reference_id']);
            $table->string('reference_type')->nullable()->change();
            $table->unsignedBigInteger('reference_id')->nullable()->change();
            $table->timestamp('updated_at')->nullable();
        });
    }
};
