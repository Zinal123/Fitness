<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // A plan with memberships can't be deleted; deactivate it instead.
            $table->foreignId('plan_id')->constrained('membership_plans')->restrictOnDelete();
            // The staff member who sold it; kept even if that account is removed.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // Inclusive dates: the member can train on both starts_on and ends_on.
            $table->date('starts_on');
            $table->date('ends_on');

            // What was actually paid (may differ from the plan price: discounts, price changes).
            $table->decimal('amount_paid', 10, 2)->default(0);
            $table->string('payment_method', 20)->default('cash');
            $table->string('notes', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'starts_on', 'ends_on']);
            $table->index('ends_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
