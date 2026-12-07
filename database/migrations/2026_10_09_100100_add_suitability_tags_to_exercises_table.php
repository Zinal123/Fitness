<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            // How demanding it is: low | moderate | high
            $table->string('intensity', 10)->default('moderate')->after('equipment');
            // Who it suits: beginner | intermediate | advanced
            $table->string('difficulty', 15)->default('beginner')->after('intensity');
            // Goals it supports: ["fat_loss", "muscle_gain", ...]
            $table->json('goals')->nullable()->after('difficulty');
            // Limitations it should be avoided with: ["knee", "lower_back", ...]
            $table->json('avoid_for')->nullable()->after('goals');
        });
    }

    public function down(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn(['intensity', 'difficulty', 'goals', 'avoid_for']);
        });
    }
};
