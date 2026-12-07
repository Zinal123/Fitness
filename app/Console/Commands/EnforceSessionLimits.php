<?php

namespace App\Console\Commands;

use App\Services\SessionLimits;
use Illuminate\Console\Command;

/**
 * Warns members whose visit is about to pass the session limit, and closes the ones that did (if the gym turned that on).
 * Runs every five minutes from the scheduler. Each visit is warned once.
 */
class EnforceSessionLimits extends Command
{
    protected $signature = 'gym:enforce-session-limits {--dry-run : Show what would happen without warning or closing anything}';

    protected $description = 'Warn about and close gym visits that reach the session limit';

    public function handle(SessionLimits $limits): int
    {
        if ($limits->limitMinutes() === 0) {
            $this->info('There is no session limit (set one under Location and access).');

            return self::SUCCESS;
        }

        $result = $limits->enforce((bool) $this->option('dry-run'));

        $this->info(($this->option('dry-run') ? 'Would warn' : 'Warned').": {$result['warned']}, ".($this->option('dry-run') ? 'would close' : 'closed').": {$result['closed']}.");

        return self::SUCCESS;
    }
}
