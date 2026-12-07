<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Diet plans: a weekly list of meals per member. A member has at most one plan written by staff ("trainer")
     * and one they made themselves ("member"). The weekly plan repeats every week, like the workout schedule.
     */
    public function up(): void
    {
        Schema::create('diet_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // trainer = written by staff, member = made by the member
            $table->string('source', 8);
            // The staff member who wrote it (the plan stays if that account is deleted).
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 80);
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('daily_calories')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'source']);
        });

        Schema::create('diet_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diet_plan_id')->constrained('diet_plans')->cascadeOnDelete();
            // ISO weekday: 1 = Monday ... 7 = Sunday
            $table->unsignedTinyInteger('day_of_week');
            // breakfast / morning_snack / lunch / evening_snack / dinner
            $table->string('meal_type', 14);
            $table->string('description', 300);
            $table->unsignedSmallInteger('calories')->nullable();
            $table->unsignedSmallInteger('protein_g')->nullable();
            $table->unsignedSmallInteger('carbs_g')->nullable();
            $table->unsignedSmallInteger('fat_g')->nullable();
            $table->timestamps();

            $table->index(['diet_plan_id', 'day_of_week']);
        });

        Schema::create('diet_meal_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('diet_meal_id')->constrained('diet_meals')->cascadeOnDelete();
            // The calendar date (app timezone) the meal was eaten.
            $table->date('completed_on');
            $table->timestamps();

            $table->unique(['diet_meal_id', 'completed_on']);
            $table->index(['customer_id', 'completed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diet_meal_completions');
        Schema::dropIfExists('diet_meals');
        Schema::dropIfExists('diet_plans');
    }
};
