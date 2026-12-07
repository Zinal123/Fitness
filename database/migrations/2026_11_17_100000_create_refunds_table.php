<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money paid back. A payment keeps its "paid" status (it was income on its day); refunds are recorded
        // beside it, so reports can subtract them on the day they were made and a payment can be refunded in parts.
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            // "razorpay" when the gateway paid it back to the customer's own card/UPI/bank; otherwise how staff handed it over (cash, upi, ...).
            $table->string('method', 20);
            $table->string('reason', 255);
            $table->string('gateway_refund_id', 64)->nullable()->unique();
            // Razorpay's own word for it (pending / processed); null for refunds made by hand.
            $table->string('gateway_status', 20)->nullable();
            $table->boolean('membership_cancelled')->default(false);
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
