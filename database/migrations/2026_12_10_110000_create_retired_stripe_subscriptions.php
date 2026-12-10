<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retired_stripe_subscriptions', function (Blueprint $table) {
            $table->string('provider_subscription_id')->primary();
            $table->foreignId('business_subscription_id')->constrained()->restrictOnDelete();
            $table->string('provider_customer_id');
            $table->json('terms');
            $table->timestamp('retired_at');
        });
    }

    public function down(): void
    {
        if (DB::table('retired_stripe_subscriptions')->exists()) {
            throw new RuntimeException('Retired Stripe subscription history must be retained.');
        }

        Schema::dropIfExists('retired_stripe_subscriptions');
    }
};
