<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_activity_installations', function (Blueprint $table): void {
            $table->char('installation_hash', 64)->primary();
            $table->string('device_name', 80)->nullable();
            $table->string('device_model', 100)->nullable();
            $table->string('app_version', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_activity_installations');
    }
};