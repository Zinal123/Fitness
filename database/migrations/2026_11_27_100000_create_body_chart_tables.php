<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The body chart: body parts (upper body, lower body ...) and the muscle groups that belong to them.
     * Exercises and videos keep pointing at a muscle group by its key, so the ten groups that used to be a fixed list
     * in the code are inserted here with the same keys and the existing data keeps working.
     */
    public function up(): void
    {
        Schema::create('body_parts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('muscle_groups', function (Blueprint $table) {
            $table->id();
            // Stored on exercises and videos, so it never changes after creation (20 = the width of videos.category).
            $table->string('key', 20)->unique();
            $table->string('label', 60);
            $table->foreignId('body_part_id')->nullable()->constrained('body_parts')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            // An inactive group is not offered for new exercises and videos; the ones that use it keep it.
            $table->boolean('is_active')->default(true);
            // The built-in groups cannot be deleted (the suggestions treat cardio and mobility as timed).
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        $now = now();
        $parts = ['Upper body', 'Lower body', 'Core', 'Whole body', 'Flexibility'];
        $partIds = [];

        foreach ($parts as $i => $name) {
            $partIds[$name] = DB::table('body_parts')->insertGetId(['name' => $name, 'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $groups = [
            ['chest', 'Chest', 'Upper body'],
            ['back', 'Back', 'Upper body'],
            ['shoulders', 'Shoulders', 'Upper body'],
            ['arms', 'Arms', 'Upper body'],
            ['legs', 'Legs', 'Lower body'],
            ['glutes', 'Glutes', 'Lower body'],
            ['core', 'Core', 'Core'],
            ['cardio', 'Cardio', 'Whole body'],
            ['full_body', 'Full body', 'Whole body'],
            ['mobility', 'Mobility & stretching', 'Flexibility'],
        ];

        foreach ($groups as $i => [$key, $label, $part]) {
            DB::table('muscle_groups')->insert([
                'key' => $key, 'label' => $label, 'body_part_id' => $partIds[$part], 'sort_order' => ($i + 1) * 10,
                'is_active' => true, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('muscle_groups');
        Schema::dropIfExists('body_parts');
    }
};
