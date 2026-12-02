<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table): void {
            $table->string('phone_number', 16)->nullable()->after('name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table): void {
            $table->dropIndex(['phone_number']);
            $table->dropColumn('phone_number');
        });
    }
};
