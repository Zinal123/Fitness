<?php

namespace App\Support;

/**
 * Small helpers for the hand-drawn SVG charts (see resources/views/components/line-chart.blade.php and bar-chart.blade.php).
 */
class Chart
{
    /** A "nice" distance between axis ticks (1, 2, 5 or 10 times a power of ten) so that about $ticks fit in $range. */
    public static function niceStep(float $range, int $ticks = 4): float
    {
        if ($range <= 0) {
            return 1.0;
        }

        $raw = $range / max(1, $ticks);
        $magnitude = 10 ** floor(log10($raw));
        $n = $raw / $magnitude;

        return ($n <= 1 ? 1 : ($n <= 2 ? 2 : ($n <= 5 ? 5 : 10))) * $magnitude;
    }

    /**
     * Axis range and ticks. Bars start at zero; lines may start higher so a small change in weight is still visible.
     *
     * @return array{min: float, max: float, step: float, ticks: array<int, float>}
     */
    public static function axis(float $min, float $max, bool $zeroBased, int $ticks = 4): array
    {
        if ($zeroBased) {
            $step = self::niceStep(max($max, 1e-9), $ticks);
            $top = max($step, ceil($max / $step) * $step);

            return ['min' => 0.0, 'max' => $top, 'step' => $step, 'ticks' => self::ticks(0.0, $top, $step)];
        }

        $pad = ($max - $min) * 0.15;
        $pad = $pad > 0 ? $pad : max(1.0, abs($max) * 0.05);
        $step = self::niceStep(($max + $pad) - ($min - $pad), $ticks);
        $lo = floor(($min - $pad) / $step) * $step;
        $hi = ceil(($max + $pad) / $step) * $step;

        return ['min' => $lo, 'max' => $hi, 'step' => $step, 'ticks' => self::ticks($lo, $hi, $step)];
    }

    /** @return array<int, float> */
    private static function ticks(float $from, float $to, float $step): array
    {
        $out = [];

        for ($v = $from; $v <= $to + $step / 1000; $v += $step) {
            $out[] = round($v, 6);
        }

        return $out;
    }

    /** 0 / 500 / 1.2K / 50K / 1.5L (lakh) / 2Cr: short enough for an axis. */
    public static function compact(float $n): string
    {
        $abs = abs($n);

        [$value, $suffix] = match (true) {
            $abs >= 10000000 => [$n / 10000000, 'Cr'],
            $abs >= 100000 => [$n / 100000, 'L'],
            $abs >= 1000 => [$n / 1000, 'K'],
            default => [$n, ''],
        };

        $text = $suffix === '' && fmod($value, 1.0) !== 0.0 ? number_format($value, 1) : number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1);

        return $text.$suffix;
    }

    /** A tick value with no more decimals than the step needs. */
    public static function tick(float $v, float $step): string
    {
        return number_format($v, $step < 1 ? 1 : 0);
    }

    /** SVG path for a column whose top corners are rounded (4px) and whose bottom sits square on the baseline. */
    public static function columnPath(float $x, float $width, float $height, float $baseline, float $radius = 4): string
    {
        $r = min($radius, $height, $width / 2);
        $top = $baseline - $height;

        return sprintf(
            'M%.1f,%.1f V%.1f Q%.1f,%.1f %.1f,%.1f H%.1f Q%.1f,%.1f %.1f,%.1f V%.1f Z',
            $x, $baseline, $top + $r, $x, $top, $x + $r, $top, $x + $width - $r, $x + $width, $top, $x + $width, $top + $r, $baseline
        );
    }
}
