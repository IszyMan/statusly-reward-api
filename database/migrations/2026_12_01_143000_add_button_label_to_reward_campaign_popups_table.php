<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reward_campaign_popups', function (Blueprint $table) {
            $table->string('button_label', 32)->default('View rewards');
        });
    }

    public function down(): void
    {
        Schema::table('reward_campaign_popups', function (Blueprint $table) {
            $table->dropColumn('button_label');
        });
    }
};