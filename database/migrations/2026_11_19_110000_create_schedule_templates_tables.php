<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A named weekly schedule a trainer saved to reuse on other clients ("Beginner fat loss, 3 days").
        Schema::create('schedule_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('schedule_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_template_id')->constrained('schedule_templates')->cascadeOnDelete();
            // Deleting an exercise from the library just drops it from the templates.
            $table->foreignId('exercise_id')->constrained('exercises')->cascadeOnDelete();
            // ISO weekday: 1 = Monday ... 7 = Sunday.
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('sets')->default(3);
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['schedule_template_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_template_items');
        Schema::dropIfExists('schedule_templates');
    }
};
