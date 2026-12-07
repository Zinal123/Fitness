<?php

namespace App\Services;

use App\Exceptions\ClassBookingException;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\ClassBooking;
use App\Models\ClientMessage;
use App\Models\ClientNote;
use App\Models\DataRequest;
use App\Models\DietMeal;
use App\Models\DietPlan;
use App\Models\ExerciseCompletion;
use App\Models\FeedbackReply;
use App\Models\FeedbackTicket;
use App\Models\FitnessProfile;
use App\Models\KycDetail;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\Penalty;
use App\Models\PromoRedemption;
use App\Models\Refund;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Models\VideoWatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Erases a member's personal data. It cannot be undone (only a backup still holds the data).
 *
 * Deleted: health, body, cycle and diet data, ID documents and photos, the workout plan, messages, staff notes about
 * them, penalties, feedback, membership requests, video marks, and the files that belong to these.
 * Kept without the personal details: memberships, payments, receipts, refunds, promo uses (the gym's accounts), and
 * visits and class bookings (the gym's attendance figures). The account row stays, renamed "Deleted member #id", so
 * those records still add up. Audit entries about the member keep who did what and when, but lose their wording.
 *
 * Rows are removed with plain queries on purpose: model events would write the member's name into the audit log again.
 */
class AccountEraser
{
    private const REMOVED = 'Details removed: the member\'s data was erased';

    public function __construct(private ClassBookingService $bookings)
    {
    }

    /**
     * Call this outside any transaction of your own: the files are deleted as soon as its transaction commits.
     *
     * @param  \Closure(array<string, int>): void|null  $alongside  runs inside the same transaction, so it commits or rolls back with the erase
     * @return array<string, int> how many records of each kind were deleted
     */
    public function erase(User $member, User $staff, ?\Closure $alongside = null): array
    {
        $this->releaseClassPlaces($member, $staff);

        $name = (string) $member->name;
        $email = (string) $member->email;
        $files = $this->filesOf($member);

        $summary = DB::transaction(function () use ($member, $name, $email, $alongside) {
            // Collected first: the audit log is matched on these after the rows are gone.
            $records = $this->recordIds($member);
            $summary = $this->deletePersonalRecords($member);

            $this->clearFreeText($member);
            $this->endRunningThings($member);
            $this->anonymise($member);
            $this->scrubAuditLog($member, $records, $name, $email);

            DB::table('password_reset_tokens')->where('email', $email)->delete();

            if ($alongside) {
                $alongside($summary);
            }

            return $summary;
        });

        // Only after the database has committed: a rolled-back erase must not have lost the files.
        $this->deleteFiles($member, $files);

        return $summary;
    }

    /** Upcoming class places go back to the others (the waiting list moves up and is told, as for any cancellation). */
    private function releaseClassPlaces(User $member, User $staff): void
    {
        $upcoming = ClassBooking::query()->where('customer_id', $member->id)->whereIn('status', ClassBooking::HOLDING)
            ->whereHas('session', fn ($q) => $q->where('starts_at', '>', now()))->get();

        foreach ($upcoming as $booking) {
            try {
                $this->bookings->cancel($booking, $staff);
            } catch (ClassBookingException) {
                // It was not holding a place any more.
            }
        }
    }

    /** @return array{public: array<int, string>, private: array<int, string>} */
    private function filesOf(User $member): array
    {
        $kyc = KycDetail::where('user_id', $member->id)->first();

        return [
            'public' => array_values(array_filter([$member->avatar])),
            'private' => array_values(array_filter(array_merge(
                [$kyc?->id_proof_path, $kyc?->photo_path, $kyc?->signature_path],
                Penalty::where('customer_id', $member->id)->pluck('proof_path')->all(),
            ))),
        ];
    }

    /** @param  array{public: array<int, string>, private: array<int, string>}  $files */
    private function deleteFiles(User $member, array $files): void
    {
        try {
            Storage::disk('public')->delete($files['public']);
            Storage::disk(KycDetail::DISK)->delete($files['private']);
            // Also anything left behind by earlier uploads.
            Storage::disk(KycDetail::DISK)->deleteDirectory('kyc/'.$member->id);
            Storage::disk(Penalty::PROOF_DISK)->deleteDirectory('penalties/'.$member->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, array<int, int>> audit subject type => ids that belong to this member */
    private function recordIds(User $member): array
    {
        $mine = fn (string $model, string $column = 'customer_id') => $model::query()->where($column, $member->id)->pluck('id')->all();
        $memberships = $mine(Membership::class);
        $tickets = $mine(FeedbackTicket::class);
        $plans = $mine(DietPlan::class);

        $ids = [
            User::class => [$member->id],
            Membership::class => $memberships,
            MembershipFreeze::class => MembershipFreeze::whereIn('membership_id', $memberships)->pluck('id')->all(),
            Payment::class => $mine(Payment::class),
            Refund::class => $mine(Refund::class),
            PromoRedemption::class => $mine(PromoRedemption::class),
            Attendance::class => $mine(Attendance::class),
            ClassBooking::class => $mine(ClassBooking::class),
            FitnessProfile::class => $mine(FitnessProfile::class, 'user_id'),
            KycDetail::class => $mine(KycDetail::class, 'user_id'),
            BodyMeasurement::class => $mine(BodyMeasurement::class),
            ScheduledExercise::class => $mine(ScheduledExercise::class),
            DietPlan::class => $plans,
            DietMeal::class => DietMeal::whereIn('diet_plan_id', $plans)->pluck('id')->all(),
            ClientNote::class => $mine(ClientNote::class),
            ClientMessage::class => $mine(ClientMessage::class),
            Penalty::class => $mine(Penalty::class),
            FeedbackTicket::class => $tickets,
            FeedbackReply::class => FeedbackReply::whereIn('ticket_id', $tickets)->pluck('id')->all(),
            MembershipRequest::class => $mine(MembershipRequest::class),
            DataRequest::class => $mine(DataRequest::class),
        ];

        $out = [];

        foreach ($ids as $class => $list) {
            if ($list !== []) {
                $out[(new $class)->getMorphClass()] = $list;
            }
        }

        return $out;
    }

    /** @return array<string, int> */
    private function deletePersonalRecords(User $member): array
    {
        // Children before parents.
        $tables = [
            'fitness_profiles' => 'user_id',
            'kyc_details' => 'user_id',
            'body_measurements' => 'customer_id',
            'exercise_completions' => 'customer_id',
            'scheduled_exercises' => 'customer_id',
            'diet_meal_completions' => 'customer_id',
            'diet_plans' => 'customer_id',
            'video_watches' => 'customer_id',
            'client_notes' => 'customer_id',
            'client_messages' => 'customer_id',
            'penalties' => 'customer_id',
            'feedback_tickets' => 'customer_id',
            'membership_requests' => 'customer_id',
            'member_notices' => 'user_id',
        ];

        $summary = [];

        foreach ($tables as $table => $column) {
            $summary[$table] = DB::table($table)->where($column, $member->id)->delete();
        }

        $member->tokens()->delete();

        return array_filter($summary);
    }

    /** What people typed on the records that stay. */
    private function clearFreeText(User $member): void
    {
        $memberships = DB::table('memberships')->where('customer_id', $member->id)->pluck('id');

        DB::table('memberships')->where('customer_id', $member->id)->update(['notes' => null, 'auto_renew' => false]);
        DB::table('membership_freezes')->whereIn('membership_id', $memberships)->update(['reason' => null]);
        DB::table('attendances')->where('customer_id', $member->id)->update(['override_reason' => null]);
        DB::table('refunds')->where('customer_id', $member->id)->update(['reason' => 'Removed: member data erased']);
        DB::table('payments')->where('customer_id', $member->id)->update(['failure_reason' => null]);
        // An earlier request that was declined or withdrawn may say why.
        DB::table('data_requests')->where('customer_id', $member->id)->update(['reason' => null, 'staff_note' => null]);
    }

    /** A membership still running is cancelled (no money is refunded by this) and an open visit is closed. */
    private function endRunningThings(User $member): void
    {
        DB::table('memberships')->where('customer_id', $member->id)->whereNull('cancelled_at')
            ->where('ends_on', '>=', Membership::today()->toDateString())->update(['cancelled_at' => now()]);

        DB::table('attendances')->where('customer_id', $member->id)->whereNull('checked_out_at')->update(['checked_out_at' => now()]);
    }

    private function anonymise(User $member): void
    {
        DB::table('users')->where('id', $member->id)->update([
            'name' => 'Deleted member #'.$member->id,
            // Frees the real address; ".invalid" can never receive mail.
            'email' => 'erased-'.$member->id.'@deleted.invalid',
            'email_verified_at' => null,
            'password' => Hash::make(Str::random(64)),
            'remember_token' => null,
            'phone' => null,
            'gender' => null,
            'date_of_birth' => null,
            'address' => null,
            'avatar' => null,
            'trainer_id' => null,
            'is_active' => false,
            'last_login_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestamp' => null,
            'kyc_rejection_reason' => null,
            'sessions_revoked_at' => now(),
            'erased_at' => now(),
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Entries the member made, entries about their records, and entries that mention their email or full name keep the
     * action, the time and (for staff) who did it. The wording and the changed values go; so do the member's own address
     * and browser details.
     *
     * @param  array<string, array<int, int>>  $records
     */
    private function scrubAuditLog(User $member, array $records, string $name, string $email): void
    {
        $ids = AuditLog::query()->where(function ($q) use ($member, $records) {
            $q->where('user_id', $member->id);

            foreach ($records as $type => $list) {
                $q->orWhere(fn ($w) => $w->where('subject_type', $type)->whereIn('subject_id', $list));
            }
        })->pluck('id')->all();

        // A single-word name ("Ann") would match ordinary words, so only a full name is searched for.
        $searchName = str_contains(trim($name), ' ') ? trim($name) : null;
        $namePattern = $searchName === null ? null : '/(?<![\pL\pN])'.preg_quote($searchName, '/').'(?![\pL\pN])/iu';

        $mentions = AuditLog::query()->where(function ($q) use ($email, $searchName) {
            $q->where('description', 'like', "%{$email}%")->orWhere('changes', 'like', "%{$email}%");

            if ($searchName !== null) {
                $q->orWhere('description', 'like', "%{$searchName}%");
            }
        })->get(['id', 'description', 'changes'])
            // "like" treats _ as any character, so every hit is checked again.
            ->filter(fn (AuditLog $log) => stripos($log->description.' '.json_encode($log->changes), $email) !== false
                || ($namePattern !== null && preg_match($namePattern, $log->description) === 1))
            ->pluck('id')->all();

        foreach (array_chunk(array_values(array_unique(array_merge($ids, $mentions))), 500) as $chunk) {
            DB::table('audit_logs')->whereIn('id', $chunk)->update(['description' => self::REMOVED, 'changes' => null]);
            DB::table('audit_logs')->whereIn('id', $chunk)
                ->where(fn ($q) => $q->where('user_id', $member->id)->orWhereNull('user_id'))
                ->update(['ip_address' => null, 'user_agent' => null]);
        }
    }
}
