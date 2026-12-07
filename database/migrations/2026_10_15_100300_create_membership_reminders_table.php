<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            // Which reminder of the series this was (7, 3 or 1 days before the end).
            $table->unsignedSmallInteger('days_before');
            // The end date it was about: a freeze moves the end, and then a fresh reminder is allowed.
            $table->date('ends_on');
            $table->timestamp('sent_at');

            $table->unique(['membership_id', 'days_before', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_reminders');
    }
};
