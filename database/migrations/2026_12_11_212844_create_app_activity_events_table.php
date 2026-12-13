<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_activity_events', function (Blueprint $table): void {
            $table->id();
            $table->char('installation_hash', 64);
            $table->string('event', 32);
            $table->string('screen', 32)->nullable();
            $table->string('media_type', 8)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('received_at');

            $table->index(['installation_hash', 'occurred_at']);
            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_activity_events');
    }
};