<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A saved weekly workout that can be applied to any client in one step.
 * Templates are shared by all trainers; the person who saved one (or staff who work with every client) can delete it.
 */
class ScheduleTemplate extends Model
{
    use Auditable;

    protected $fillable = ['name', 'description', 'created_by'];

    public function items(): HasMany
    {
        return $this->hasMany(ScheduleTemplateItem::class)->orderBy('day_of_week')->orderBy('sort_order')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Schedule template #{$this->getKey()} ({$this->name})";
    }
}
