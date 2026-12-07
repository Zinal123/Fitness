<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            // Same keys as the exercise library's muscle groups (until editable body parts exist).
            $table->string('category', 20)->index();
            $table->string('difficulty', 12)->index();
            $table->unsignedInteger('duration_seconds');
            // The video file sits on the private disk (members will watch it through the app, never by a public link).
            $table->string('video_path');
            $table->string('video_mime', 40);
            $table->unsignedBigInteger('video_size');
            // A small picture on the public disk, shown in lists.
            $table->string('thumbnail_path')->nullable();
            // Optional: the exercise this video demonstrates.
            $table->foreignId('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            // New videos start unpublished: members see only published ones.
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videos');
    }
};
