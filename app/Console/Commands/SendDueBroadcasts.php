<?php

namespace App\Console\Commands;

use App\Jobs\SendBroadcast;
use App\Models\Broadcast;
use Illuminate\Console\Command;

/** Sends the announcements whose time has come. Runs every minute from the scheduler. */
class SendDueBroadcasts extends Command
{
    protected $signature = 'gym:send-due-broadcasts';

    protected $description = 'Send announcements scheduled for now or earlier';

    public function handle(): int
    {
        $due = Broadcast::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->get();

        foreach ($due as $broadcast) {
            SendBroadcast::dispatch($broadcast);
        }

        $this->info($due->count().' announcement(s) sent.');

        return self::SUCCESS;
    }
}
