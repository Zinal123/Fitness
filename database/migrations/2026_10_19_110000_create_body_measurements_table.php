<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('body_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->date('measured_on');
            // Every figure is optional (someone may log only their waist), but a row needs at least one.
            $table->decimal('weight_kg', 5, 1)->nullable();
            $table->decimal('body_fat_pct', 4, 1)->nullable();
            $table->decimal('chest_cm', 4, 1)->nullable();
            $table->decimal('waist_cm', 4, 1)->nullable();
            $table->decimal('hips_cm', 4, 1)->nullable();
            $table->decimal('arm_cm', 4, 1)->nullable();
            $table->decimal('thigh_cm', 4, 1)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            // One entry per person per day; logging again on the same day replaces it.
            $table->unique(['customer_id', 'measured_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('body_measurements');
    }
};
