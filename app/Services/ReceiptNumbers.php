<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hands out receipt numbers (RCPT-2026-000001, 000002, ...) with no gaps.
 *
 * Call inside the database transaction that marks the payment as paid: the counter row is locked until that
 * transaction ends, so two payments never get the same number, and if the transaction is rolled back the number
 * goes back too. The counter restarts at 1 each calendar year (of the day the payment was received).
 */
class ReceiptNumbers
{
    public function next(?Carbon $paidAt = null): string
    {
        $year = (int) ($paidAt ?? now())->format('Y');

        $row = $this->lock($year);

        if (! $row) {
            // First receipt of the year (or the table was never filled): continue after the highest number already issued.
            DB::table('receipt_sequences')->insertOrIgnore(['year' => $year, 'last_number' => $this->highestIssued($year)]);

            $row = $this->lock($year);
        }

        $number = $row->last_number + 1;

        DB::table('receipt_sequences')->where('year', $year)->update(['last_number' => $number]);

        return sprintf('%s-%d-%06d', config('gym.business.receipt_prefix'), $year, $number);
    }

    private function lock(int $year): ?object
    {
        return DB::table('receipt_sequences')->where('year', $year)->lockForUpdate()->first();
    }

    private function highestIssued(int $year): int
    {
        $prefix = config('gym.business.receipt_prefix').'-'.$year.'-';

        return Payment::query()
            ->where('receipt_number', 'like', addcslashes($prefix, '%_\\').'%')
            ->pluck('receipt_number')
            ->map(fn (string $number) => (int) substr($number, strlen($prefix)))
            ->max() ?? 0;
    }
}
