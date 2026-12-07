<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The member's in-app notifications: the system notices that were only emails until now. */
    public function up(): void
    {
        Schema::create('member_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // What the notice is about; the same thing never gets a second row.
            $table->string('key', 120);
            $table->string('title', 150);
            $table->text('body');
            $table->string('url', 255)->nullable();
            // When it last said something new (the list is in this order).
            $table->timestamp('notified_at');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'key']);
            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'notified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notices');
    }
};
