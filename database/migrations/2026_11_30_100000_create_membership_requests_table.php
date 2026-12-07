<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a member asks the gym to do with their membership: pause it, cancel it, or refund a payment.
     * Nothing changes until staff approve. The member's reason and the staff note are encrypted at rest
     * (a reason for pausing is often about health).
     */
    public function up(): void
    {
        Schema::create('membership_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // pause | cancel | refund
            $table->string('type', 10);
            // The membership to pause or cancel; the payment to refund.
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            // Pause: what the member asked for.
            $table->date('starts_on')->nullable();
            $table->unsignedSmallInteger('days')->nullable();
            // Refund: how much they ask for (null = whatever can be refunded).
            $table->decimal('amount', 10, 2)->nullable();
            $table->text('reason');
            // pending -> processing (being carried out) -> approved; or declined / withdrawn
            $table->string('status', 12)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('staff_note')->nullable();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_requests');
    }
};
