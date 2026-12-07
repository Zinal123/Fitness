<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A muscle group on the body chart. Exercises and videos refer to it by its key.
 *
 * The lookups below (options, grouped, label) are read many times per page, so the list is loaded once and kept
 * in the container; saving or deleting a body part or muscle group forgets it.
 */
class MuscleGroup extends Model
{
    use Auditable;

    /** The group's key is the first 20 characters of its slug (the width of videos.category). */
    public const KEY_LENGTH = 20;

    protected $fillable = ['key', 'label', 'body_part_id', 'sort_order', 'is_active', 'is_system'];

    protected $casts = ['is_active' => 'boolean', 'is_system' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetCatalog());
        static::deleted(fn () => self::forgetCatalog());
    }

    public function bodyPart(): BelongsTo
    {
        return $this->belongsTo(BodyPart::class);
    }

    public function auditLabel(): string
    {
        return "Muscle group #{$this->getKey()} ({$this->label})";
    }

    public static function forgetCatalog(): void
    {
        app()->forgetInstance('gym.muscle-groups');
    }

    /**
     * Every group in chart order: body part first, then the group's own position.
     *
     * @return array<int, array{key: string, label: string, active: bool, part: string|null}>
     */
    private static function catalog(): array
    {
        return app()->make('gym.muscle-groups');
    }

    /** What the catalog is built from. If the table is not there yet (a database that was not migrated) the built-in list is used. */
    public static function loadCatalog(): array
    {
        try {
            return self::query()->with('bodyPart:id,name,sort_order,is_active')->get()
                ->sortBy(fn (self $g) => sprintf('%05d-%05d-%s', $g->bodyPart?->sort_order ?? 99999, $g->sort_order, mb_strtolower($g->label)))
                ->map(fn (self $g) => ['key' => $g->key, 'label' => $g->label, 'active' => $g->is_active && ($g->bodyPart?->is_active ?? true), 'part' => $g->bodyPart?->name])
                ->values()->all();
        } catch (\Throwable) {
            return collect(Exercise::MUSCLE_GROUPS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'active' => true, 'part' => null])->values()->all();
        }
    }

    /**
     * The groups that can be picked for a new exercise or video: key => label. Pass the key already on the record being
     * edited so an inactive group it uses is still listed.
     *
     * @param  array<int, string|null>  $alsoInclude
     * @return array<string, string>
     */
    public static function options(array $alsoInclude = []): array
    {
        return collect(self::catalog())
            ->filter(fn ($g) => $g['active'] || in_array($g['key'], $alsoInclude, true))
            ->mapWithKeys(fn ($g) => [$g['key'] => $g['label']])->all();
    }

    /** Every group, active or not, for filters (old records keep their group). @return array<string, string> */
    public static function labels(): array
    {
        return collect(self::catalog())->mapWithKeys(fn ($g) => [$g['key'] => $g['label']])->all();
    }

    /**
     * Like options(), but split by body part for a <select> with option groups: part name => [key => label].
     *
     * @param  array<int, string|null>  $alsoInclude
     * @return array<string, array<string, string>>
     */
    public static function grouped(array $alsoInclude = []): array
    {
        $out = [];

        foreach (self::catalog() as $g) {
            if ($g['active'] || in_array($g['key'], $alsoInclude, true)) {
                $out[$g['part'] ?? 'Other'][$g['key']] = $g['label'];
            }
        }

        return $out;
    }

    /** The label for a stored key, even for a group that was deactivated; unknown keys are shown readably. */
    public static function label(?string $key): string
    {
        $key = (string) $key;

        return self::labels()[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }
}
