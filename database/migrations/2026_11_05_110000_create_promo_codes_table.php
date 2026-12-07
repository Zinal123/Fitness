<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            // Stored in capitals; customers may type it in any case.
            $table->string('code', 32)->unique();
            $table->string('description', 255)->nullable();
            // percent: "value" is a percentage (1-100); fixed: "value" is a rupee amount off.
            $table->string('type', 10);
            $table->decimal('value', 10, 2);
            // Caps the rupees taken off by a percentage code (e.g. 20% off, but at most 500).
            $table->decimal('max_discount', 10, 2)->nullable();
            // Null = works on every plan.
            $table->foreignId('plan_id')->nullable()->constrained('membership_plans')->nullOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('expires_on')->nullable();
            // Null = no limit.
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->default(1);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row per time a code was used. Counting these is how limits are enforced.
        Schema::create('promo_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_code_id')->constrained('promo_codes')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->decimal('discount_amount', 10, 2);
            $table->timestamps();

            $table->index(['promo_code_id', 'customer_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Online checkout: the code the customer entered and the rupees it took off, kept until the payment is confirmed.
            $table->foreignId('promo_code_id')->nullable()->after('plan_id')->constrained('promo_codes')->nullOnDelete();
            $table->decimal('discount_amount', 10, 2)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promo_code_id');
            $table->dropColumn('discount_amount');
        });

        Schema::dropIfExists('promo_redemptions');
        Schema::dropIfExists('promo_codes');
    }
};
