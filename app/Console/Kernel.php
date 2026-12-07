<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Keep two years of audit history, then drop older entries.
        $schedule->command('audit:prune')->monthlyOn(1, '03:00');

        // Tell members whose membership is about to end (7, 3 and 1 days before by default).
        $schedule->command('gym:send-expiry-reminders')->dailyAt(config('gym.reminders.send_at'))->onOneServer();

        // Remind members about a class they booked, a couple of hours before it starts.
        $schedule->command('gym:send-class-reminders')->everyFifteenMinutes()->onOneServer();

        // Send the announcements whose time has come (the "send later" ones).
        $schedule->command('gym:send-due-broadcasts')->everyMinute()->onOneServer()->withoutOverlapping();

        // Warn members whose visit is about to reach the session limit, and close the ones that did.
        $schedule->command('gym:enforce-session-limits')->everyFiveMinutes()->onOneServer()->withoutOverlapping();

        // The gym's week in a few lines, if the weekly email is switched on (Reports page).
        $schedule->command('gym:send-weekly-report')->weeklyOn(1, '08:00')->onOneServer();

        // Nightly backup of the database, member photos and secrets; tidy old ones; shout if the newest is too old.
        $schedule->command('backup:clean')->dailyAt('01:00')->onOneServer();
        $schedule->command('backup:run')->dailyAt('01:30')->onOneServer();
        $schedule->command('backup:monitor')->dailyAt('03:15');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
