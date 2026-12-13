<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_activity_installations', function (Blueprint $table): void {
            $table->string('country', 100)->nullable();
            $table->string('city', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_activity_installations', function (Blueprint $table): void {
            $table->dropColumn(['country', 'city']);
        });
    }
};