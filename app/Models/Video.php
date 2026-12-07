<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A training video the gym uploaded. Members only ever see published ones.
 */
class Video extends Model
{
    use Auditable;

    public const VIDEO_DISK = 'local';

    public const THUMBNAIL_DISK = 'public';

    /** Accepted file types: extension => MIME type the browser sends. */
    public const TYPES = [
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
    ];

    protected $fillable = [
        'title',
        'description',
        'category',
        'difficulty',
        'duration_seconds',
        'video_path',
        'video_mime',
        'video_size',
        'thumbnail_path',
        'exercise_id',
        'is_published',
        'published_at',
        'created_by',
    ];

    protected $casts = [
        'duration_seconds' => 'integer',
        'video_size' => 'integer',
        'is_published' => 'boolean',
        'published_at' => 'datetime',
    ];

    // File locations mean nothing to a person reading the audit log.
    protected array $auditExcept = ['video_path', 'video_mime', 'video_size', 'thumbnail_path'];

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function watches(): HasMany
    {
        return $this->hasMany(VideoWatch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Video #{$this->getKey()} ({$this->title})";
    }

    public function getCategoryLabelAttribute(): string
    {
        return MuscleGroup::label($this->category);
    }

    public function getDifficultyLabelAttribute(): string
    {
        return Exercise::DIFFICULTIES[$this->difficulty] ?? ucfirst($this->difficulty);
    }

    /** 95 => "1:35", 3725 => "1:02:05". */
    public function getDurationLabelAttribute(): string
    {
        $s = $this->duration_seconds;

        return $s >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60)
            : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }

    /** "38.4 MB", "820 KB". */
    public function getSizeLabelAttribute(): string
    {
        return $this->video_size >= 1048576
            ? number_format($this->video_size / 1048576, 1).' MB'
            : number_format(max(1, $this->video_size / 1024)).' KB';
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->thumbnail_path ? Storage::disk(self::THUMBNAIL_DISK)->url($this->thumbnail_path) : null;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /** Length groups members can filter by: short under 5 minutes, medium 5 to 15, long over 15. */
    public const LENGTHS = [
        'short' => 'Short (under 5 min)',
        'medium' => 'Medium (5 to 15 min)',
        'long' => 'Long (over 15 min)',
    ];

    public function scopeOfLength(Builder $query, ?string $length): Builder
    {
        return match ($length) {
            'short' => $query->where('duration_seconds', '<', 300),
            'medium' => $query->whereBetween('duration_seconds', [300, 900]),
            'long' => $query->where('duration_seconds', '>', 900),
            default => $query,
        };
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $query->when($term !== '', function (Builder $q) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';

            $q->where(fn (Builder $w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like));
        });
    }
}
