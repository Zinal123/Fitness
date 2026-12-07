<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    /** Two weeks of morning visits for the demo customer, so "My attendance" and the streak have something to show. */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $customer = User::where('email', 'customer@gym.test')->first();
        $admin = User::where('email', 'admin@gym.test')->first();

        if (! $customer || $customer->attendances()->exists()) {
            return;
        }

        $membership = $customer->memberships()->latest('starts_on')->first();

        foreach (range(1, 14) as $daysAgo) {
            $day = now()->startOfDay()->subDays($daysAgo);

            // Rest on Sundays and every fifth day so it looks like a real person.
            if ($day->isSunday() || $daysAgo % 5 === 0) {
                continue;
            }

            $in = $day->copy()->setTime(7, 15 + ($daysAgo * 7) % 40);

            Attendance::create([
                'customer_id' => $customer->id,
                'membership_id' => $membership?->id,
                'checked_in_by' => $admin?->id,
                'checked_in_at' => $in,
                'checked_out_at' => $in->copy()->addMinutes(55 + ($daysAgo * 11) % 35),
            ]);
        }
    }
}
