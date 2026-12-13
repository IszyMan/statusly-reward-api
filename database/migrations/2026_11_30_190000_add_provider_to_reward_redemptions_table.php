<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->string('provider', 30)->default('vtpass');
            $table->string('provider_order_id', 120)->nullable();

            $table->unique(
                ['provider', 'environment', 'provider_order_id'],
                'reward_redemptions_provider_order_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('reward_redemptions', function (Blueprint $table) {
            $table->dropUnique('reward_redemptions_provider_order_unique');
            $table->dropColumn(['provider', 'provider_order_id']);
        });
    }
};