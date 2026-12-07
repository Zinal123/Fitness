<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Settings the gym's staff change on screen (location, session limit ...), kept in the gym_settings table.
 * Every key is declared in SCHEMA with its type and default, so unknown keys are ignored and a missing row gives the default.
 *
 * The table is read once per request (it is a singleton in the container) and forgotten when a value is saved.
 */
class GymSettings
{
    /** @var array<string, array{type: string, default: mixed}> */
    public const SCHEMA = [
        // Where the gym is and how far from there still counts as "at the gym".
        'geo.enabled' => ['type' => 'bool', 'default' => false],
        'geo.latitude' => ['type' => 'float', 'default' => null],
        'geo.longitude' => ['type' => 'float', 'default' => null],
        'geo.radius_m' => ['type' => 'int', 'default' => 150],
        // Training videos play only for a member who is at the gym.
        'geo.videos_inside_only' => ['type' => 'bool', 'default' => false],
        // A member who leaves the gym area during a visit is checked out and logged out.
        'geo.end_visit_outside' => ['type' => 'bool', 'default' => false],
        // One visit may last this long (0 = no limit); the member is warned shortly before, and the visit may be closed at the limit.
        'session.limit_minutes' => ['type' => 'int', 'default' => 120],
        'session.alert_minutes' => ['type' => 'int', 'default' => 15],
        'session.auto_checkout' => ['type' => 'bool', 'default' => true],
        // Email the weekly summary (Monday morning) to everyone who can see reports.
        'reports.weekly_email' => ['type' => 'bool', 'default' => false],
        // Global controls: emergency switches (see GlobalControls).
        'controls.members_blocked' => ['type' => 'bool', 'default' => false],
        'controls.members_message' => ['type' => 'string', 'default' => null],
        'controls.maintenance' => ['type' => 'bool', 'default' => false],
        'controls.maintenance_message' => ['type' => 'string', 'default' => null],
        'controls.notice' => ['type' => 'string', 'default' => null],
        'controls.notice_at' => ['type' => 'string', 'default' => null],
    ];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function get(string $key): mixed
    {
        $schema = self::SCHEMA[$key] ?? throw new \InvalidArgumentException("Unknown setting {$key}");

        return $this->all()[$key] ?? $schema['default'];
    }

    /** @return array<string, mixed> every setting, defaults filled in */
    public function all(): array
    {
        if ($this->cache === null) {
            $stored = [];

            try {
                $stored = DB::table('gym_settings')->pluck('value', 'key')->all();
            } catch (\Throwable) {
                // The table is not there yet (a database that was not migrated): the defaults apply.
            }

            $this->cache = [];

            foreach (self::SCHEMA as $key => $def) {
                $this->cache[$key] = array_key_exists($key, $stored) ? $this->cast($def['type'], $stored[$key], $def['default']) : $def['default'];
            }
        }

        return $this->cache;
    }

    /** @param  array<string, mixed>  $values  only declared keys are saved */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! isset(self::SCHEMA[$key])) {
                continue;
            }

            DB::table('gym_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value === null ? null : (is_bool($value) ? ($value ? '1' : '0') : (string) $value), 'updated_at' => now(), 'created_at' => now()],
            );
        }

        $this->cache = null;
    }

    private function cast(string $type, ?string $raw, mixed $default): mixed
    {
        if ($raw === null || $raw === '') {
            return $default;
        }

        return match ($type) {
            'bool' => $raw === '1',
            'int' => (int) $raw,
            'float' => (float) $raw,
            default => $raw,
        };
    }
}
