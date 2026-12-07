<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The trainer looking after this customer. Trainers only see and plan for their own clients.
            $table->foreignId('trainer_id')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
        });

        // Customers who already have a schedule keep working with the trainer who built it (the most recent one).
        $latest = DB::table('scheduled_exercises')
            ->whereNotNull('trainer_id')
            ->selectRaw('customer_id, max(id) as last_id')
            ->groupBy('customer_id')
            ->get();

        foreach ($latest as $row) {
            $trainerId = DB::table('scheduled_exercises')->where('id', $row->last_id)->value('trainer_id');

            DB::table('users')->where('id', $row->customer_id)->whereNull('trainer_id')->update(['trainer_id' => $trainerId]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trainer_id');
        });
    }
};
