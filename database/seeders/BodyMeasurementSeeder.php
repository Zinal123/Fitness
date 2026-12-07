<?php

namespace Database\Seeders;

use App\Models\BodyMeasurement;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A few months of weekly weigh-ins for the demo customer, so the progress charts have something to show. Development only.
 */
class BodyMeasurementSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $customer = User::where('email', 'customer@gym.test')->first();

        if (! $customer || BodyMeasurement::where('customer_id', $customer->id)->exists()) {
            return;
        }

        // 16 weeks of a slow, slightly bumpy loss from 84 kg and a 96 cm waist.
        $bumps = [0, -0.4, -0.9, -0.6, -1.4, -2.0, -1.8, -2.6, -3.1, -2.9, -3.8, -4.4, -4.1, -5.0, -5.4, -5.9];

        foreach ($bumps as $week => $change) {
            BodyMeasurement::create([
                'customer_id' => $customer->id,
                'measured_on' => now()->subWeeks(count($bumps) - 1 - $week)->toDateString(),
                'weight_kg' => round(84 + $change, 1),
                'waist_cm' => $week % 2 === 0 ? round(96 + $change * 0.6, 1) : null,
            ]);
        }
    }
}
