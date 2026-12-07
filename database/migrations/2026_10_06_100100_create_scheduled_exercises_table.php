<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // The trainer who assigned it; kept even if that account is later removed.
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('exercise_id')->constrained('exercises')->restrictOnDelete();

            // ISO weekday: 1 = Monday ... 7 = Sunday. The schedule repeats every week.
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->unsignedTinyInteger('sets')->default(3);
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'exercise_id', 'day_of_week'], 'customer_exercise_day_unique');
            $table->index(['customer_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_exercises');
    }
};
