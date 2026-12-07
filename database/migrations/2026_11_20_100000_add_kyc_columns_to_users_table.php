<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sign-up approval ("KYC review"): new members start as "pending" until staff approve them.
     * Everyone who already exists (members, staff) stays "approved" through the column default.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('kyc_status', 10)->default('approved')->index()->after('is_active'); // pending | approved | rejected
            $table->timestamp('kyc_submitted_at')->nullable()->after('kyc_status');
            $table->timestamp('kyc_reviewed_at')->nullable()->after('kyc_submitted_at');
            $table->unsignedBigInteger('kyc_reviewed_by')->nullable()->after('kyc_reviewed_at');
            $table->text('kyc_rejection_reason')->nullable()->after('kyc_reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['kyc_status']);
            $table->dropColumn(['kyc_status', 'kyc_submitted_at', 'kyc_reviewed_at', 'kyc_reviewed_by', 'kyc_rejection_reason']);
        });
    }
};
