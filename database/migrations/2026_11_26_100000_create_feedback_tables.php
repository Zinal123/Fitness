<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Feedback and complaints a member sends to the gym, with a status and a thread of replies.
     * Subject and texts are encrypted at rest: a complaint can name staff or other members.
     */
    public function up(): void
    {
        Schema::create('feedback_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // feedback | complaint
            $table->string('kind', 12)->default('feedback');
            $table->text('subject');
            $table->text('body');
            // open -> in_progress -> resolved | closed. A member's reply to a resolved ticket opens it again.
            $table->string('status', 12)->default('open');
            // Who wrote last, so staff can see which tickets wait for them.
            $table->string('last_reply_from', 8)->default('member');
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['status', 'last_reply_from']);
        });

        Schema::create('feedback_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('feedback_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_staff')->default(false);
            $table->text('body');
            $table->timestamps();

            $table->index(['ticket_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_replies');
        Schema::dropIfExists('feedback_tickets');
    }
};
