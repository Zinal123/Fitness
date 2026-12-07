<?php

namespace App\Console\Commands;

use App\Exceptions\PaymentException;
use App\Models\Membership;
use App\Models\MembershipReminder;
use App\Notifications\MembershipExpiringNotification;
use App\Notifications\MembershipRenewalNotification;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Notifications\Notification;

/**
 * Emails members whose membership is about to end (7, 3 and 1 days before by default; see config/gym.php).
 * Runs every morning from the scheduler. Safe to run more than once a day: each reminder goes out once per end date.
 */
class SendExpiryReminders extends Command
{
    protected $signature = 'gym:send-expiry-reminders {--dry-run : List who would be emailed without sending anything}';

    protected $description = 'Email members whose membership ends soon';

    public function handle(): int
    {
        $thresholds = collect(config('gym.reminders.days_before'))->map(fn ($d) => (int) $d)->filter(fn ($d) => $d >= 0)->unique()->sort()->values();

        if ($thresholds->isEmpty()) {
            $this->info('No reminder days configured (GYM_REMINDER_DAYS).');

            return self::SUCCESS;
        }

        $today = Membership::today();
        $dryRun = (bool) $this->option('dry-run');
        $sent = 0;
        $failed = 0;

        $candidates = Membership::active()
            ->where('ends_on', '<=', $today->copy()->addDays($thresholds->max())->toDateString())
            ->with(['customer', 'plan'])
            ->orderBy('id')
            ->get();

        foreach ($candidates as $membership) {
            $daysLeft = (int) $today->diffInDays($membership->ends_on);

            // The reminder that has come due: the smallest configured number of days that is not below what is left.
            // (If the scheduler missed a day, the next run still sends the right one, once.)
            $due = $thresholds->first(fn (int $t) => $t >= $daysLeft);
            $customer = $membership->customer;

            if ($due === null || ! $customer->is_active || ! $customer->hasVerifiedEmail()) {
                continue;
            }

            // A 7-day pass should not be reminded 7 days before its end, i.e. the day it begins.
            $length = (int) $membership->starts_on->diffInDays($membership->ends_on) + 1;

            if ($due >= $length) {
                continue;
            }

            $alreadyRenewed = Membership::notCancelled()
                ->where('customer_id', $customer->id)
                ->where('id', '!=', $membership->id)
                ->where('ends_on', '>', $membership->ends_on->toDateString())
                ->exists();

            if ($alreadyRenewed) {
                continue;
            }

            $already = MembershipReminder::where('membership_id', $membership->id)
                ->where('days_before', $due)
                ->where('ends_on', $membership->ends_on->toDateString())
                ->exists();

            if ($already) {
                continue;
            }

            if ($dryRun) {
                $this->line("Would email {$customer->email}: {$membership->plan->name} ends in {$daysLeft} day(s).");
                $sent++;

                continue;
            }

            try {
                $customer->notify($this->notificationFor($membership, $daysLeft));

                MembershipReminder::create([
                    'membership_id' => $membership->id,
                    'days_before' => $due,
                    'ends_on' => $membership->ends_on,
                    'sent_at' => now(),
                ]);

                $sent++;
            } catch (\Throwable $e) {
                // One bad address or a mail hiccup must not stop everyone else's reminder; it is retried tomorrow.
                report($e);
                $failed++;
            }
        }

        $this->info(($dryRun ? 'Would send' : 'Sent')." {$sent} reminder(s)".($failed ? ", {$failed} failed (see the log)" : '').'.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Members with auto-renew on get a ready-to-pay renewal link (the normal online checkout, nothing is charged
     * until they pay). If that cannot be set up (online payments off, plan retired), they get the plain reminder.
     */
    private function notificationFor(Membership $membership, int $daysLeft): Notification
    {
        $payments = app(PaymentService::class);

        if ($membership->auto_renew && $payments->onlinePaymentsEnabled()) {
            try {
                $payment = $payments->startOnline($membership->customer, $membership->plan);

                return new MembershipRenewalNotification($membership, $daysLeft, $payment);
            } catch (PaymentException $e) {
                // Fall through to the plain reminder.
            }
        }

        return new MembershipExpiringNotification($membership, $daysLeft);
    }
}
