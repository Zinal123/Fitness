<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // Which membership let them in (kept if known; null for override visits without one).
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            // The staff member at the desk; kept even if that account is later removed.
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();

            $table->dateTime('checked_in_at');
            $table->dateTime('checked_out_at')->nullable();

            // Staff let them in although the membership was not valid; the reason is mandatory.
            $table->boolean('was_override')->default(false);
            $table->string('override_reason', 200)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'checked_in_at']);
            $table->index('checked_in_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
