<?php

namespace App\Services;

use App\Models\BodyMeasurement;
use App\Models\User;

/**
 * Everything the progress screens show for one customer and one measurement: the customer's own page
 * and the read-only page trainers open for their clients.
 */
class ProgressReport
{
    /** @return array<string, mixed> variables for the "partials.progress-summary" view */
    public static function for(User $customer, ?string $metric): array
    {
        $metric = array_key_exists((string) $metric, BodyMeasurement::FIELDS) ? $metric : 'weight_kg';

        $entries = BodyMeasurement::where('customer_id', $customer->id)->orderBy('measured_on')->get();

        // The chosen figure over time, skipping days where it was not logged.
        $series = $entries->whereNotNull($metric)->values();
        $first = $series->first();
        $latest = $series->last();

        return [
            'metric' => $metric,
            'fields' => BodyMeasurement::FIELDS,
            'points' => $series->map(fn (BodyMeasurement $m) => [
                'x' => $m->measured_on->timestamp,
                'y' => $m->{$metric},
                'label' => $m->measured_on->format('D, d M Y'),
                'value' => self::format($metric, $m->{$metric}),
            ])->all(),
            'latest' => $latest?->{$metric},
            'latestOn' => $latest?->measured_on,
            'change' => ($first && $latest && $series->count() > 1) ? round($latest->{$metric} - $first->{$metric}, 1) : null,
            'firstOn' => $first?->measured_on,
            'target' => $metric === 'weight_kg' ? $customer->fitnessProfile?->target_weight_kg : null,
            'history' => $entries->reverse()->take(30)->values(),
            'entryCount' => $entries->count(),
            'lastEntry' => $entries->last(),
        ];
    }

    /** 72.5 => "72.5 kg", 18 => "18 %". */
    public static function format(string $field, float|int|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        $unit = BodyMeasurement::FIELDS[$field]['unit'];

        return rtrim(rtrim(number_format((float) $value, 1), '0'), '.').($unit === '%' ? '%' : ' '.$unit);
    }
}
