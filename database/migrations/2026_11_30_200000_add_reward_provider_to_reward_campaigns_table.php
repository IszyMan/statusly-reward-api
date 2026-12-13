<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reward_campaigns', function (Blueprint $table) {
            $table->string('reward_provider', 30)->default('vtpass');
        });
    }

    public function down(): void
    {
        Schema::table('reward_campaigns', function (Blueprint $table) {
            $table->dropColumn('reward_provider');
        });
    }
};