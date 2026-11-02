<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending | successful
            $table->unsignedInteger('points_awarded')->default(0);
            $table->timestamps();
        });

        Schema::create('point_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('amount'); // positif = masuk, negatif = keluar
            $table->string('type', 30); // referral_bonus | course_discount | merch_redeem
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
        });

        Schema::create('merchandises', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('points_required');
            $table->unsignedInteger('stock')->default(0);
            $table->string('image_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('merchandise_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('merchandise_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('points_spent')->default(0);
            $table->string('status', 20)->default('pending'); // pending | shipped
            $table->text('shipping_address');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchandise_redemptions');
        Schema::dropIfExists('merchandises');
        Schema::dropIfExists('point_histories');
        Schema::dropIfExists('referrals');
    }
};
