<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "I have watched this one": a member marks a video as watched (and can take the mark off again).
        Schema::create('video_watches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained('videos')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('watched_at');
            $table->timestamps();

            $table->unique(['video_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_watches');
    }
};
