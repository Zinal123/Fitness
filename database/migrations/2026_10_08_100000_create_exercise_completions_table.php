<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // Removing an exercise from a customer's plan also removes its tick history.
            $table->foreignId('scheduled_exercise_id')->constrained('scheduled_exercises')->cascadeOnDelete();
            // The calendar date (app timezone) the exercise was done on.
            $table->date('completed_on');
            $table->timestamps();

            // One tick per planned exercise per day.
            $table->unique(['scheduled_exercise_id', 'completed_on'], 'completion_per_day_unique');
            $table->index(['customer_id', 'completed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_completions');
    }
};
