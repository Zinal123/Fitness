<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fitness_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // What the customer wants and where they are today.
            $table->string('goal', 30)->nullable();
            $table->string('experience', 20)->nullable();
            $table->unsignedSmallInteger('height_cm')->nullable();
            $table->decimal('weight_kg', 5, 1)->nullable();
            $table->decimal('target_weight_kg', 5, 1)->nullable();
            $table->unsignedTinyInteger('days_per_week')->nullable();
            // Injuries / conditions the plan must respect: ["knee", "lower_back", ...]
            $table->json('limitations')->nullable();
            $table->text('notes')->nullable();

            // Optional, opt-in, customer-entered. Cleared if they switch it off.
            $table->boolean('tracks_cycle')->default(false);
            $table->unsignedTinyInteger('cycle_length_days')->default(28);
            $table->unsignedTinyInteger('period_length_days')->default(5);
            $table->date('last_period_start')->nullable();
            $table->boolean('cycle_irregular')->default(false);

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fitness_profiles');
    }
};
