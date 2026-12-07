<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;

/**
 * The gym's geo-fence: is a reported position inside the boundary?
 *
 * A browser or phone reports its own position, so this is a courtesy check, not a security control: it stops honest
 * members from using the app away from the gym, it does not stop someone who fakes a location. No coordinates are stored.
 */
class GeoFence
{
    public const INSIDE = 'inside';

    public const OUTSIDE = 'outside';

    /** The position is too vague (or right on the edge) to say. */
    public const UNKNOWN = 'unknown';

    /** A reading less precise than this (metres) says nothing, e.g. a position guessed from the network. */
    public const MAX_ACCURACY_M = 500;

    /** How long an "inside" answer lets a member watch videos before they are asked again. */
    public const PASS_MINUTES = 10;

    public function __construct(private GymSettings $settings)
    {
    }

    /** Switched on and the gym's position is known. */
    public function configured(): bool
    {
        return (bool) $this->settings->get('geo.enabled')
            && $this->settings->get('geo.latitude') !== null
            && $this->settings->get('geo.longitude') !== null;
    }

    public function radius(): int
    {
        return max(1, (int) $this->settings->get('geo.radius_m'));
    }

    /** @return array{state: string, distance: int} distance is in metres from the gym's centre */
    public function check(float $lat, float $lng, ?float $accuracy = null): array
    {
        $distance = (int) round($this->distanceMetres($lat, $lng, (float) $this->settings->get('geo.latitude'), (float) $this->settings->get('geo.longitude')));
        $accuracy = $accuracy === null ? 0.0 : max(0.0, $accuracy);

        if ($accuracy > self::MAX_ACCURACY_M) {
            return ['state' => self::UNKNOWN, 'distance' => $distance];
        }

        if ($distance <= $this->radius()) {
            return ['state' => self::INSIDE, 'distance' => $distance];
        }

        // Clearly outside even if the reading is as wrong as it says it could be.
        return ['state' => $distance - $accuracy > $this->radius() ? self::OUTSIDE : self::UNKNOWN, 'distance' => $distance];
    }

    /** Great-circle distance between two points on the earth, in metres (haversine). */
    public function distanceMetres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** Videos are limited to members at the gym. */
    public function videosNeedLocation(): bool
    {
        return $this->configured() && (bool) $this->settings->get('geo.videos_inside_only');
    }

    /** This member's page should keep reporting where they are (they are mid-visit and leaving ends it). */
    public function watching(User $member): bool
    {
        return $this->configured()
            && (bool) $this->settings->get('geo.end_visit_outside')
            && Attendance::inside()->where('customer_id', $member->id)->exists();
    }
}
