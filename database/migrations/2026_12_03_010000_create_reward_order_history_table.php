<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_order_history', function (Blueprint $table) {
            $table->id();

            $table->foreignId('reward_entitlement_id')
                ->constrained('reward_entitlements')
                ->restrictOnDelete();

            $table->string('request_id', 60)->unique();
            $table->string('provider_order_id', 120)->unique();
            $table->string('provider_status', 40);
            $table->unsignedBigInteger('quoted_price_kobo');
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->string('replaced_by', 128);
            $table->json('original_redemption');
        });
    }

    public function down(): void
    {
        if (DB::table('reward_order_history')->exists()) {
            throw new RuntimeException('Cannot drop recorded reward order history.');
        }

        Schema::dropIfExists('reward_order_history');
    }
};