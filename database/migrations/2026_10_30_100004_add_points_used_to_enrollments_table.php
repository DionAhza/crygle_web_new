<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            // Poin yang dipakai sebagai diskon pada pendaftaran ini (sudah dipotong dari saldo).
            $table->unsignedInteger('points_used')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn('points_used');
        });
    }
};
