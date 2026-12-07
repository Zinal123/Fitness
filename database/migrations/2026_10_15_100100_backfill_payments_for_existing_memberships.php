<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Memberships sold before online payments existed get a payment (and so a receipt) too,
 * so every rupee received can be found in one list.
 */
return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('gym.business.receipt_prefix', 'RCPT');

        DB::table('memberships')
            ->join('membership_plans', 'membership_plans.id', '=', 'memberships.plan_id')
            ->where('memberships.amount_paid', '>', 0)
            ->whereNotIn('memberships.id', DB::table('payments')->whereNotNull('membership_id')->select('membership_id'))
            ->select('memberships.*', 'membership_plans.name as plan_name')
            ->orderBy('memberships.id')
            ->each(function ($m) use ($prefix) {
                $paidAt = $m->created_at ?? now();

                $id = DB::table('payments')->insertGetId([
                    'customer_id' => $m->customer_id,
                    'membership_id' => $m->id,
                    'plan_id' => $m->plan_id,
                    'created_by' => $m->created_by,
                    'amount' => $m->amount_paid,
                    'currency' => 'INR',
                    'method' => $m->payment_method,
                    'status' => 'paid',
                    'description' => mb_substr("{$m->plan_name} membership, {$m->starts_on} to {$m->ends_on}", 0, 255),
                    'paid_at' => $paidAt,
                    'created_at' => $paidAt,
                    'updated_at' => $paidAt,
                ]);

                DB::table('payments')->where('id', $id)->update([
                    'receipt_number' => sprintf('%s-%s-%06d', $prefix, substr((string) $paidAt, 0, 4), $id),
                ]);
            });
    }

    public function down(): void
    {
        // Nothing to undo: the payments table is dropped by its own migration.
    }
};
