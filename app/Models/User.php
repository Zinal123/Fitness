<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Models\Concerns\Auditable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** Audit log: ignore noisy fields; record that the password changed, never the password itself. */
    protected array $auditExcept = ['last_login_at', 'remember_token', 'two_factor_last_timestamp', 'sessions_revoked_at'];

    protected array $auditRedact = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'gender',
        'date_of_birth',
        'address',
        'avatar',
        'is_active',
        'trainer_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'date_of_birth' => 'date',
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'sessions_revoked_at' => 'datetime',
        'erased_at' => 'datetime',
        'kyc_submitted_at' => 'datetime',
        'kyc_reviewed_at' => 'datetime',
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
    ];

    /** The sign-up details the member gave for staff to check (ID proof, photo, signature, emergency contact, ...). */
    public function kycDetail(): HasOne
    {
        return $this->hasOne(KycDetail::class);
    }

    /** The staff member who approved or rejected this sign-up. */
    public function kycReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kyc_reviewed_by')->withTrashed();
    }

    /** A member whose sign-up is still waiting for approval, or was rejected, only gets the approval-status page. Staff are never held back. */
    public function mustWaitForKyc(): bool
    {
        return ($this->kyc_status ?? 'approved') !== 'approved' && $this->hasRole(RoleName::Customer->value);
    }

    /** Has set up and confirmed an authenticator app, so a code is asked for at every sign-in. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** The gym requires two-step login for this person's role (and the rule is switched on). */
    public function mustUseTwoFactor(): bool
    {
        return config('gym.two_factor.enforce') && $this->hasAnyRole(config('gym.two_factor.required_roles'));
    }

    /** The trainer looking after this customer (null = not assigned yet). */
    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id')->withTrashed();
    }

    /** Customers assigned to this trainer. */
    public function clients(): HasMany
    {
        return $this->hasMany(User::class, 'trainer_id');
    }

    /**
     * Staff who may work with every customer ("schedules.all", e.g. admins) are not limited;
     * everyone else (trainers) only reaches the customers assigned to them.
     */
    public function canManageClient(User $customer): bool
    {
        return $this->can('schedules.all') || $customer->trainer_id === $this->id;
    }

    /** Narrows a customer query to the ones this staff member may work with. */
    public function scopeManagedBy(Builder $query, User $staff): Builder
    {
        return $query->when(! $staff->can('schedules.all'), fn (Builder $q) => $q->where('users.trainer_id', $staff->id));
    }

    /** This user's week (as a customer): what the trainer assigned and what they added themselves (see ScheduledExercise). */
    public function scheduledExercises(): HasMany
    {
        return $this->hasMany(ScheduledExercise::class, 'customer_id');
    }

    /** Ticks this user made on their planned exercises. */
    public function exerciseCompletions(): HasMany
    {
        return $this->hasMany(ExerciseCompletion::class, 'customer_id');
    }

    /** Diet plans of this customer: the one staff wrote and the one they made themselves. */
    public function dietPlans(): HasMany
    {
        return $this->hasMany(DietPlan::class, 'customer_id');
    }

    /** Videos this user marked as watched. */
    public function videoWatches(): HasMany
    {
        return $this->hasMany(VideoWatch::class, 'customer_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'customer_id');
    }

    public function fitnessProfile(): HasOne
    {
        return $this->hasOne(FitnessProfile::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'customer_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'customer_id');
    }

    /** The running membership, else a paused one, else the next upcoming one, else the most recent one. */
    public function currentMembership(): ?Membership
    {
        return $this->memberships()->with(['plan', 'freezes'])->active()->latest('ends_on')->first()
            ?? $this->memberships()->with(['plan', 'freezes'])->frozen()->latest('ends_on')->first()
            ?? $this->memberships()->with(['plan', 'freezes'])->upcoming()->oldest('starts_on')->first()
            ?? $this->memberships()->with(['plan', 'freezes'])->notCancelled()->latest('ends_on')->first();
    }

    /**
     * A member whose membership has run out: they had one, but none is running (or paused), coming up, or still in the plan's grace period.
     * They only get the renew screen. Staff, and members who never had a membership (nothing to renew yet), are never locked out.
     */
    public function mustRenewMembership(): bool
    {
        if (! $this->hasRole(RoleName::Customer->value) || ! $this->memberships()->exists()) {
            return false;
        }

        if ($this->memberships()->runningByDates()->exists() || $this->memberships()->upcoming()->exists()) {
            return false;
        }

        return app(\App\Services\CheckInService::class)->graceMembership($this) === null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin->value);
    }

    /** Public URL of the uploaded avatar, or a generated initials avatar. */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn () => $this->avatar
            ? Storage::disk('public')->url($this->avatar)
            : 'https://ui-avatars.com/api/?background=4f46e5&color=fff&name='.urlencode($this->name));
    }

    /** Free-text search over name, email and phone. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $query->when($term !== '', function (Builder $q) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';

            $q->where(fn (Builder $w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like));
        });
    }

    /** Filter by "active", "inactive" or "deleted" (soft-deleted). */
    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            'deleted' => $query->onlyTrashed(),
            default => $query,
        };
    }

    /**
     * Filter customers by membership: "active", "frozen", "upcoming", "expired" (latest one ran out)
     * or "none" (never had one). Matches the status shown in the users list.
     */
    public function scopeWithSubscription(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'active' => $query->whereHas('memberships', fn ($m) => $m->active()),
            'frozen' => $query->whereHas('memberships', fn ($m) => $m->frozen()),
            'upcoming' => $query->whereHas('memberships', fn ($m) => $m->upcoming())->whereDoesntHave('memberships', fn ($m) => $m->runningByDates()),
            'expired' => $query->whereHas('memberships', fn ($m) => $m->expired())
                ->whereDoesntHave('memberships', fn ($m) => $m->runningByDates())
                ->whereDoesntHave('memberships', fn ($m) => $m->upcoming()),
            'none' => $query->whereDoesntHave('memberships', fn ($m) => $m->notCancelled()),
            default => $query,
        };
    }

    /**
     * What to show in the users list: the status of the membership that matters today.
     * Uses the memberships (with their freezes) when already loaded, so a list costs no extra queries per row.
     */
    public function subscriptionStatus(): string
    {
        $memberships = $this->relationLoaded('memberships') ? $this->memberships : $this->memberships()->with('freezes')->get();
        $statuses = $memberships->map->status;

        foreach (['active', 'frozen', 'upcoming', 'expired'] as $status) {
            if ($statuses->contains($status)) {
                return $status;
            }
        }

        return 'none';
    }

    /** Filter by sign-up approval: "pending", "approved" or "rejected". */
    public function scopeWithKyc(Builder $query, ?string $status): Builder
    {
        return $query->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn (Builder $q) => $q->where('users.kyc_status', $status));
    }

    public function scopeWithoutSuperAdmins(Builder $query): Builder
    {
        return $query->whereDoesntHave('roles', fn (Builder $q) => $q->where('name', RoleName::SuperAdmin->value));
    }
}
