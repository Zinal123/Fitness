<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\FeedbackTicket;
use App\Models\Penalty;
use App\Models\User;
use App\Notifications\WeeklyReportNotification;
use App\Services\GymSettings;
use App\Services\ReportService;
use App\Support\Money;
use Illuminate\Console\Command;

/**
 * Emails the last seven days in a few lines to everyone who may see reports, when the gym turned the weekly email on
 * (Reports page). Runs on Monday morning from the scheduler.
 */
class SendWeeklyReport extends Command
{
    protected $signature = 'gym:send-weekly-report {--dry-run : List who would be emailed without sending anything} {--force : Send even if the weekly email is switched off}';

    protected $description = 'Email the weekly gym report to people who can see reports';

    public function handle(GymSettings $settings, ReportService $reports): int
    {
        if (! $settings->get('reports.weekly_email') && ! $this->option('force')) {
            $this->info('The weekly email is switched off (Reports page).');

            return self::SUCCESS;
        }

        $to = now()->subDay()->endOfDay();
        $from = now()->subDays(7)->startOfDay();
        $report = $reports->build($from, $to);

        $arrow = fn (?float $delta) => $delta === null ? '' : ' ('.($delta >= 0 ? '+' : '').$delta.'% on the week before)';

        $lines = [
            'Money received' => Money::format($report['revenue']['total']).$arrow($report['revenue']['delta']),
            'Visits' => number_format($report['attendance']['total']).$arrow($report['attendance']['delta']),
            'Memberships sold' => $report['memberships']['sold'].$arrow($report['memberships']['soldDelta']),
            'New members' => (string) $report['memberships']['newMembers'],
            'Memberships ending in 7 days' => (string) $report['memberships']['expiring'],
            'Sign-ups waiting for approval' => (string) User::where('kyc_status', 'pending')->count(),
            'Feedback waiting for a reply' => (string) FeedbackTicket::awaitingStaff()->count(),
            'Penalties waiting for the member' => (string) Penalty::awaitingMember()->count(),
        ];

        $period = $from->format('d M').' to '.$to->format('d M Y');
        $sent = 0;

        foreach ($this->recipients() as $user) {
            if ($this->option('dry-run')) {
                $this->line("Would email {$user->email}.");
                $sent++;

                continue;
            }

            try {
                $user->notify(new WeeklyReportNotification($period, $lines));
                $sent++;
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Could not email {$user->email}.");
            }
        }

        $this->info(($this->option('dry-run') ? 'Would send' : 'Sent').": {$sent}.");

        return self::SUCCESS;
    }

    /** People who may see reports: anyone holding the permission, and super-admins; live accounts with a verified email. */
    private function recipients()
    {
        return User::query()->permission('reports.view')->get()
            ->merge(User::role(RoleName::SuperAdmin->value)->get())
            ->unique('id')
            ->filter(fn (User $u) => $u->is_active && $u->hasVerifiedEmail());
    }
}
