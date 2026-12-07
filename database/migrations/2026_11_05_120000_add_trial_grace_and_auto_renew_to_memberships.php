<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_plans', function (Blueprint $table) {
            // Days of free trial a new member may take on this plan (0 = no trial offered).
            $table->unsignedSmallInteger('trial_days')->default(0)->after('duration_days');
            // Days after the end date during which the front desk still lets the member in (0 = none).
            $table->unsignedSmallInteger('grace_days')->default(0)->after('trial_days');
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->boolean('is_trial')->default(false)->after('payment_method');
            // The member wants a ready-to-pay renewal link before this membership ends.
            $table->boolean('auto_renew')->default(false)->after('is_trial');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn(['is_trial', 'auto_renew']);
        });

        Schema::table('membership_plans', function (Blueprint $table) {
            $table->dropColumn(['trial_days', 'grace_days']);
        });
    }
};
