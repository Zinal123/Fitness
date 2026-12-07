<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Announcements (the "notification manager"): staff write one message, pick who gets it (all members, members whose
     * membership ends soon, ...), send it now or at a set time, and see how many received and read it.
     * Each recipient gets an ordinary row in client_messages (their inbox), so delivery and read counts come from there.
     */
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('body');
            // all / active_membership / expiring / expired / frozen / no_membership / trainer
            $table->string('audience', 20);
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('send_email')->default(true);
            // scheduled -> sending -> sent (or failed); a scheduled one can be cancelled
            $table->string('status', 10)->default('scheduled');
            $table->timestamp('scheduled_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        // Texts staff reuse (a class cancelled, the gym closes for a holiday, ...).
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('title', 120);
            $table->text('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('client_messages', function (Blueprint $table) {
            $table->string('title', 120)->nullable()->after('sender_id');
            $table->foreignId('broadcast_id')->nullable()->after('title')->constrained('broadcasts')->nullOnDelete();
            // One announcement reaches a member once, even if a send is run twice.
            $table->unique(['broadcast_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('client_messages', function (Blueprint $table) {
            $table->dropUnique(['broadcast_id', 'customer_id']);
            $table->dropConstrainedForeignId('broadcast_id');
            $table->dropColumn('title');
        });

        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('broadcasts');
    }
};
