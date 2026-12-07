<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Members' requests to have their account and personal data erased, and a mark on accounts that were:
     * an erased account can never be restored, because there is nothing left to restore.
     */
    public function up(): void
    {
        Schema::create('data_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // Encrypted: the reason can be personal.
            $table->text('reason')->nullable();
            // pending -> processing -> completed, or declined / withdrawn
            $table->string('status', 12)->default('pending');
            $table->text('staff_note')->nullable();
            // Encrypted: the name behind the member's receipts, for the accounts only.
            $table->text('billing_name')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            // How many records of each kind were deleted.
            $table->json('summary')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'status']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('erased_at')->nullable()->after('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('erased_at');
        });

        Schema::dropIfExists('data_requests');
    }
};
