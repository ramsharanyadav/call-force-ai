<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->string('outbound_number', 16)->nullable()->after('name');
        });

        Schema::table('campaign_contacts', function (Blueprint $table): void {
            $table->text('context')->nullable()->after('name');
            $table->json('custom_fields')->nullable()->after('context');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_contacts', function (Blueprint $table): void {
            $table->dropColumn(['context', 'custom_fields']);
        });

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('outbound_number');
        });
    }
};
