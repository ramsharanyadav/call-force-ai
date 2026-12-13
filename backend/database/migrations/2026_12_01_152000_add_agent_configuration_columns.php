<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $t): void {
            $t->string('direction', 16)->default('inbound');
            $t->string('channel', 16)->default('web');
            $t->string('voice', 100)->nullable();
            $t->json('languages')->nullable();
            $t->boolean('call_transfer_enabled')->default(false);
            $t->string('call_transfer_target', 64)->nullable();
            $t->softDeletes();
            $t->index(['organization_id', 'direction', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $t): void {
            $t->dropIndex(['organization_id', 'direction', 'channel']);
            $t->dropSoftDeletes();
            $t->dropColumn(['direction', 'channel', 'voice', 'languages', 'call_transfer_enabled', 'call_transfer_target']);
        });
    }
};
