<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appsumo_inventory', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('appsumo_inventory')->insert(['id' => 1]);

        Schema::create('appsumo_licenses', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('code_digest', 64)->unique();
            $table->ulid('batch_reference')->index();
            $table->foreignId('business_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('claimed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('monthly_email_limit');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('appsumo_licenses')->exists()) {
            throw new RuntimeException('AppSumo license history is retained. Use a reviewed forward migration.');
        }

        Schema::dropIfExists('appsumo_licenses');
        Schema::dropIfExists('appsumo_inventory');
    }
};
