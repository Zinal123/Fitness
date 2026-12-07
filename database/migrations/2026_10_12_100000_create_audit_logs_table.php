<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // Who did it. Null for visitors (sign-ups, failed logins) and system actions.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // e.g. "user.updated", "membership.cancelled", "cycle.viewed", "auth.login_failed"
            $table->string('action', 60)->index();
            // What it was done to.
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description', 255);
            // {"field": ["old", "new"]}; sensitive fields are recorded as changed but never with their values.
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['subject_type', 'subject_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
