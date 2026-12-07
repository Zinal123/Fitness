<?php

namespace App\Console\Commands;

use App\Models\ClassBooking;
use App\Notifications\ClassReminderNotification;
use Illuminate\Console\Command;

/**
 * Emails members with a place in a session that starts within the next few hours (see config/gym.php).
 * Runs every 15 minutes from the scheduler. Safe to run as often as you like: each booking is reminded once.
 */
class SendClassReminders extends Command
{
    protected $signature = 'gym:send-class-reminders {--dry-run : List who would be emailed without sending anything}';

    protected $description = 'Email members whose booked class starts soon';

    public function handle(): int
    {
        $hours = (int) config('gym.classes.reminder_hours_before');

        if ($hours <= 0) {
            $this->info('Class reminders are switched off (GYM_CLASS_REMINDER_HOURS).');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $sent = 0;
        $failed = 0;

        $bookings = ClassBooking::query()
            ->where('status', ClassBooking::BOOKED)
            ->whereNull('reminder_sent_at')
            ->whereHas('session', fn ($q) => $q->notCancelled()->where('starts_at', '>', now())->where('starts_at', '<=', now()->addHours($hours)))
            ->with(['customer', 'session.gymClass.trainer'])
            ->orderBy('id')
            ->get();

        foreach ($bookings as $booking) {
            $customer = $booking->customer;

            if (! $customer->is_active || ! $customer->hasVerifiedEmail()) {
                continue;
            }

            if ($dryRun) {
                $this->line("Would email {$customer->email}: {$booking->session->gymClass->name} at {$booking->session->starts_at->format('H:i')}.");
                $sent++;

                continue;
            }

            try {
                $customer->notify(new ClassReminderNotification($booking));
                $booking->forceFill(['reminder_sent_at' => now()])->save();
                $sent++;
            } catch (\Throwable $e) {
                // One bad address must not stop the others; it is retried on the next run.
                report($e);
                $failed++;
            }
        }

        $this->info(($dryRun ? 'Would send' : 'Sent')." {$sent} class reminder(s)".($failed ? ", {$failed} failed (see the log)" : '').'.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
