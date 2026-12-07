<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member's weekly diet plan. Either written by staff for them ("trainer") or made by the member ("member").
 */
class DietPlan extends Model
{
    use Auditable;

    public const TRAINER = 'trainer';

    public const MEMBER = 'member';

    /** Most meals one plan can hold, so a plan cannot grow without limit. */
    public const MAX_MEALS = 200;

    // Diet details can point to health conditions: the audit log says what changed, never the text.
    protected bool $auditRedactAll = true;

    protected $fillable = ['customer_id', 'source', 'created_by', 'name', 'notes', 'daily_calories'];

    protected $casts = ['daily_calories' => 'integer'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function meals(): HasMany
    {
        return $this->hasMany(DietMeal::class);
    }

    public function auditLabel(): string
    {
        return "Diet plan #{$this->getKey()} of customer #{$this->customer_id}";
    }

    public function isByTrainer(): bool
    {
        return $this->source === self::TRAINER;
    }

    /**
     * The meals grouped by weekday, each day in breakfast-to-dinner order.
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, DietMeal>>
     */
    public function mealsByDay(): \Illuminate\Support\Collection
    {
        $order = array_flip(array_keys(DietMeal::TYPES));

        return $this->meals()->get()
            ->sortBy(fn (DietMeal $m) => [$order[$m->meal_type] ?? 99, $m->id])
            ->groupBy('day_of_week');
    }
}
