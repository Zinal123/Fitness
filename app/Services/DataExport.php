<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\ClassBooking;
use App\Models\ClientMessage;
use App\Models\DataRequest;
use App\Models\DietPlan;
use App\Models\ExerciseCompletion;
use App\Models\FeedbackTicket;
use App\Models\FitnessProfile;
use App\Models\KycDetail;
use App\Models\MemberNotice;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\Penalty;
use App\Models\PromoRedemption;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Models\VideoWatch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * A member's own copy of their data: one ZIP with data.json and the files that are theirs.
 *
 * Only this member's records go in. Internal numbers, file locations, secrets (password, two-step login) and the names
 * of staff behind actions are left out, as are the notes written for staff only (client notes, desk notes on a
 * membership, the reason a visit was let in).
 */
class DataExport
{
    /** @return string path of the finished ZIP; the caller sends it and deletes it */
    public function build(User $member): string
    {
        $directory = storage_path('app/tmp');

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        $path = $directory.'/export-'.bin2hex(random_bytes(16)).'.zip';
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('The export file could not be created.');
        }

        $missing = [];

        foreach ($this->files($member) as $name => [$disk, $file]) {
            if (Storage::disk($disk)->exists($file)) {
                $zip->addFromString('files/'.$name, Storage::disk($disk)->get($file));
            } else {
                $missing[] = $name;
            }
        }

        $zip->addFromString('data.json', json_encode($this->data($member), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $zip->addFromString('README.txt', $this->readme($missing));
        $zip->close();

        return $path;
    }

    /** @return array<string, array{0: string, 1: string}> name in the ZIP => [disk, path] */
    private function files(User $member): array
    {
        $files = [];
        $add = function (string $name, string $disk, ?string $path) use (&$files) {
            if ($path) {
                $files[$name.'.'.(pathinfo($path, PATHINFO_EXTENSION) ?: 'bin')] = [$disk, $path];
            }
        };

        $add('profile-picture', 'public', $member->avatar);

        $kyc = KycDetail::where('user_id', $member->id)->first();
        $add('id-proof', KycDetail::DISK, $kyc?->id_proof_path);
        $add('photo', KycDetail::DISK, $kyc?->photo_path);
        $add('signature', KycDetail::DISK, $kyc?->signature_path);

        foreach (Penalty::where('customer_id', $member->id)->whereNotNull('proof_path')->orderBy('id')->get() as $i => $penalty) {
            $add('penalty-proof-'.($i + 1), Penalty::PROOF_DISK, $penalty->proof_path);
        }

        return $files;
    }

    /** @return array<string, mixed> */
    public function data(User $member): array
    {
        $mine = fn (string $model) => $model::query()->where('customer_id', $member->id)->orderBy('id');
        $profile = FitnessProfile::where('user_id', $member->id)->first();
        $kyc = KycDetail::where('user_id', $member->id)->first();

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'gender' => $member->gender,
                'date_of_birth' => $member->date_of_birth?->toDateString(),
                'address' => $member->address,
                'registered_at' => $member->created_at?->toIso8601String(),
                'email_confirmed_at' => $member->email_verified_at?->toIso8601String(),
                'last_sign_in_at' => $member->last_login_at?->toIso8601String(),
                'sign_up_approval' => $member->kyc_status,
                'trainer' => $member->trainer?->name,
            ],
            'sign_up_details' => $kyc ? $this->clean($kyc) : null,
            'fitness_profile' => $profile ? $this->clean($profile) + ($profile->tracks_cycle ? ['cycle' => [
                'last_period_start' => $profile->last_period_start?->toDateString(),
                'cycle_length_days' => $profile->cycle_length_days,
                'period_length_days' => $profile->period_length_days,
                'irregular' => $profile->cycle_irregular,
            ]] : []) : null,
            'body_measurements' => $mine(BodyMeasurement::class)->get()->map(fn ($m) => $this->clean($m))->all(),
            'memberships' => $mine(Membership::class)->with(['plan', 'freezes'])->get()->map(fn (Membership $m) => ['plan' => $m->plan?->name]
                + $this->clean($m, ['notes'])
                + ['pauses' => $m->freezes->map(fn ($f) => $this->clean($f))->all()])->all(),
            'payments' => $mine(Payment::class)->with('refunds')->get()->map(fn (Payment $p) => $this->clean($p, ['gateway'])
                + ['refunds' => $p->refunds->map(fn ($r) => $this->clean($r))->all()])->all(),
            'promo_codes_used' => $mine(PromoRedemption::class)->with('promoCode')->get()->map(fn ($r) => ['code' => $r->promoCode?->code] + $this->clean($r))->all(),
            'visits' => $mine(Attendance::class)->get()->map(fn ($a) => $this->clean($a, ['override_reason']))->all(),
            'class_bookings' => $mine(ClassBooking::class)->with('session.gymClass')->get()->map(fn (ClassBooking $b) => [
                'class' => $b->session?->gymClass?->name,
                'starts_at' => $b->session?->starts_at?->toIso8601String(),
            ] + $this->clean($b))->all(),
            'workout_plan' => $mine(ScheduledExercise::class)->with('exercise')->get()->map(fn (ScheduledExercise $i) => ['exercise' => $i->exercise?->name]
                + $this->clean($i))->all(),
            'exercises_done' => $mine(ExerciseCompletion::class)->with('scheduledExercise.exercise')->get()->map(fn ($c) => [
                'exercise' => $c->scheduledExercise?->exercise?->name,
                'done_on' => $c->completed_on->toDateString(),
            ])->all(),
            'diet_plans' => DietPlan::where('customer_id', $member->id)->with('meals.completions')->get()->map(fn (DietPlan $plan) => $this->clean($plan)
                + ['meals' => $plan->meals->map(fn ($meal) => $this->clean($meal)
                    + ['eaten_on' => $meal->completions->map(fn ($c) => $c->completed_on->toDateString())->all()])->all()])->all(),
            'videos_watched' => $mine(VideoWatch::class)->with('video')->get()->map(fn ($w) => ['video' => $w->video?->title] + $this->clean($w))->all(),
            'messages_from_the_gym' => $mine(ClientMessage::class)->get()->map(fn ($m) => $this->clean($m))->all(),
            'notifications' => MemberNotice::where('user_id', $member->id)->orderBy('id')->get()->map(fn ($n) => $this->clean($n, ['key', 'url']))->all(),
            'penalties' => $mine(Penalty::class)->get()->map(fn ($p) => $this->clean($p))->all(),
            'feedback' => $mine(FeedbackTicket::class)->with('replies')->get()->map(fn (FeedbackTicket $t) => $this->clean($t)
                + ['replies' => $t->replies->map(fn ($r) => $this->clean($r))->all()])->all(),
            'membership_requests' => $mine(MembershipRequest::class)->get()->map(fn ($r) => $this->clean($r))->all(),
            'account_deletion_requests' => $mine(DataRequest::class)->get()->map(fn ($r) => $this->clean($r, ['summary']))->all(),
            // Things this person did, with the address and browser they did them from.
            'account_activity' => AuditLog::where('user_id', $member->id)->orderBy('id')->get()->map(fn (AuditLog $log) => [
                'at' => $log->created_at?->toIso8601String(),
                'action' => $log->action,
                'ip_address' => $log->ip_address,
                'browser' => $log->user_agent,
            ])->all(),
        ];
    }

    /**
     * A record as the member may have it: encrypted fields come out readable; internal numbers, file locations and
     * who-did-it columns are dropped.
     *
     * @param  array<int, string>  $without
     * @return array<string, mixed>
     */
    private function clean(Model $model, array $without = []): array
    {
        return collect($model->attributesToArray())
            ->reject(fn ($value, string $key) => $key === 'id' || preg_match('/(_id|_by|_path)$/', $key) === 1 || in_array($key, $without, true))
            ->all();
    }

    /** @param  array<int, string>  $missing */
    private function readme(array $missing): string
    {
        $text = "Your data from ".config('app.name')."\r\n\r\n"
            ."data.json holds your records. The files folder holds the pictures and documents that are yours.\r\n"
            ."Times are written with their time zone.\r\n\r\n"
            ."Not included: your password and two-step login secrets, internal record numbers, and notes the staff\r\n"
            ."write for each other. Ask the gym if you need more.\r\n\r\n"
            ."Keep this file somewhere safe: it can contain health details and identity documents.\r\n";

        return $missing === [] ? $text : $text."\r\nThese files were on record but could not be found: ".implode(', ', $missing)."\r\n";
    }
}
