<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // The membership this payment bought. The receipt outlives the membership record if staff delete it.
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('membership_plans')->nullOnDelete();
            // Staff member who took the money at the desk; null for online payments.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('INR');
            // cash / upi / card / bank_transfer / other (desk) or online (through the gateway)
            $table->string('method', 20);
            // pending: waiting for the customer to pay online, paid, failed
            $table->string('status', 12)->default('paid')->index();
            // What the receipt says was bought, frozen at the time of sale (plans get renamed and repriced).
            $table->string('description', 255);
            // Online only: the start date the customer was promised and the gateway's identifiers.
            $table->date('starts_on')->nullable();
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_order_id', 64)->nullable()->unique();
            $table->string('gateway_payment_id', 64)->nullable()->unique();
            $table->string('failure_reason', 255)->nullable();

            $table->string('receipt_number', 32)->nullable()->unique();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
