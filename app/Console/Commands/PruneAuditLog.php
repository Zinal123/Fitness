<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class PruneAuditLog extends Command
{
    protected $signature = 'audit:prune {--days=730 : Delete entries older than this many days}';

    protected $description = 'Delete audit log entries older than a retention period (default two years)';

    public function handle(): int
    {
        $days = max(30, (int) $this->option('days')); // never allow wiping recent history by accident

        $deleted = AuditLog::where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Deleted {$deleted} audit entries older than {$days} days.");

        return self::SUCCESS;
    }
}
