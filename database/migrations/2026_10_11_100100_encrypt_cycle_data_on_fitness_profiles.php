<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menstrual-cycle details are health data. Instead of plain columns they are kept in one
 * encrypted JSON block ("cycle_data", encrypted with the app key). Existing rows are converted.
 *
 * Only values that differ from the defaults are stored (28-day cycle, 5-day period, regular),
 * so a profile with cycle tracking switched off has no cycle data at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fitness_profiles', function (Blueprint $table) {
            $table->text('cycle_data')->nullable()->after('tracks_cycle');
        });

        foreach (DB::table('fitness_profiles')->get() as $row) {
            $data = array_filter([
                'last_period_start' => $row->last_period_start ? substr((string) $row->last_period_start, 0, 10) : null,
                'cycle_length_days' => (int) $row->cycle_length_days !== 28 ? (int) $row->cycle_length_days : null,
                'period_length_days' => (int) $row->period_length_days !== 5 ? (int) $row->period_length_days : null,
                'cycle_irregular' => $row->cycle_irregular ? true : null,
            ], fn ($value) => $value !== null);

            // Same format as Laravel's "encrypted:array" cast.
            DB::table('fitness_profiles')->where('id', $row->id)->update([
                'cycle_data' => $data ? Crypt::encryptString(json_encode($data)) : null,
            ]);
        }

        Schema::table('fitness_profiles', function (Blueprint $table) {
            $table->dropColumn(['last_period_start', 'cycle_length_days', 'period_length_days', 'cycle_irregular']);
        });
    }

    public function down(): void
    {
        Schema::table('fitness_profiles', function (Blueprint $table) {
            $table->unsignedTinyInteger('cycle_length_days')->default(28)->after('tracks_cycle');
            $table->unsignedTinyInteger('period_length_days')->default(5)->after('cycle_length_days');
            $table->date('last_period_start')->nullable()->after('period_length_days');
            $table->boolean('cycle_irregular')->default(false)->after('last_period_start');
        });

        foreach (DB::table('fitness_profiles')->whereNotNull('cycle_data')->get() as $row) {
            $data = json_decode(Crypt::decryptString($row->cycle_data), true) ?: [];

            DB::table('fitness_profiles')->where('id', $row->id)->update([
                'last_period_start' => $data['last_period_start'] ?? null,
                'cycle_length_days' => $data['cycle_length_days'] ?? 28,
                'period_length_days' => $data['period_length_days'] ?? 5,
                'cycle_irregular' => $data['cycle_irregular'] ?? false,
            ]);
        }

        Schema::table('fitness_profiles', function (Blueprint $table) {
            $table->dropColumn('cycle_data');
        });
    }
};
