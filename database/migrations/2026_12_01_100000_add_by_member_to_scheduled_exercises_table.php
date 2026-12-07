<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A member can add their own exercises to their week. They share the table with the trainer's plan (same ticks, same
     * weekly progress) and are told apart by this flag: trainer_id alone cannot say it, because it also empties when a
     * trainer's account is removed. Everything already scheduled is the trainer's.
     */
    public function up(): void
    {
        Schema::table('scheduled_exercises', function (Blueprint $table) {
            $table->boolean('by_member')->default(false)->after('trainer_id');
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_exercises', function (Blueprint $table) {
            $table->dropColumn('by_member');
        });
    }
};
