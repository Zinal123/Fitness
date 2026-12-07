<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One counter per calendar year. Receipt numbers are taken from it inside the transaction that marks a payment
        // as paid, so a checkout that is abandoned or fails never uses up a number and the sequence has no gaps.
        Schema::create('receipt_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        // Numbers already issued (they embed the payment row id) stay as they are; new ones continue after the highest of each year.
        $highest = [];

        foreach (DB::table('payments')->whereNotNull('receipt_number')->pluck('receipt_number') as $number) {
            if (preg_match('/-(\d{4})-(\d+)$/', (string) $number, $m)) {
                $highest[(int) $m[1]] = max($highest[(int) $m[1]] ?? 0, (int) $m[2]);
            }
        }

        foreach ($highest as $year => $last) {
            DB::table('receipt_sequences')->insert(['year' => $year, 'last_number' => $last]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_sequences');
    }
};
