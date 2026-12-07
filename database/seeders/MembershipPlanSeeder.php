<?php

namespace Database\Seeders;

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Database\Seeder;

class MembershipPlanSeeder extends Seeder
{
    public function run(): void
    {
        // The prices below are placeholders. On a live site the owner enters real plans in the admin panel.
        if (app()->isProduction()) {
            return;
        }

        // Starter price list in rupees. Edit freely in Admin → Membership plans.
        $plans = [
            ['Monthly', 1500, 30, false, "Full gym floor access\nLocker room & showers\nFree fitness assessment"],
            ['Quarterly', 4000, 90, true, "Everything in Monthly\nUnlimited group classes\nTrainer-built weekly schedule"],
            ['Half-yearly', 7500, 180, false, "Everything in Quarterly\n2 personal-training sessions\nDiet guidance"],
            ['Annual', 13000, 365, false, "Everything in Half-yearly\n4 personal-training sessions\nFree guest passes"],
        ];

        foreach ($plans as [$name, $price, $days, $featured, $features]) {
            MembershipPlan::firstOrCreate(['name' => $name], [
                'price' => $price,
                'duration_days' => $days,
                'is_featured' => $featured,
                'is_active' => true,
                'features' => $features,
            ]);
        }

        $this->seedDemoMembership();
    }

    /** Give the demo customer a running membership so the portal is not empty on first run. */
    private function seedDemoMembership(): void
    {
        $customer = User::where('email', 'customer@gym.test')->first();
        $admin = User::where('email', 'admin@gym.test')->first();
        $plan = MembershipPlan::where('name', 'Quarterly')->first();

        if (! $customer || ! $plan || $customer->memberships()->exists()) {
            return;
        }

        $start = now()->startOfDay()->subDays(20);

        Membership::create([
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'created_by' => $admin?->id,
            'starts_on' => $start,
            'ends_on' => $start->copy()->addDays($plan->duration_days - 1),
            'amount_paid' => $plan->price,
            'payment_method' => 'upi',
        ]);
    }
}
