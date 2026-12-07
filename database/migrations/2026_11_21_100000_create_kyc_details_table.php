<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The details a new member gives at sign-up for staff to check: ID proof, a photo, a signature, an emergency contact,
     * married status and consent to biometric check-in. The files live on the private disk, never on a public link.
     * Also lets a member pick several goals (fitness_profiles.goals); the old single "goal" stays as the first one.
     */
    public function up(): void
    {
        Schema::create('kyc_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('id_type', 20)->nullable();
            $table->string('id_proof_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('emergency_contact_name', 100)->nullable();
            $table->string('emergency_contact_phone', 20)->nullable();
            $table->string('marital_status', 10)->nullable();
            $table->boolean('biometric_consent')->default(false);
            $table->timestamp('biometric_consented_at')->nullable();
            $table->timestamps();
        });

        Schema::table('fitness_profiles', function (Blueprint $table) {
            $table->json('goals')->nullable()->after('goal');
        });

        // Everyone who already chose a goal keeps it as their one selected goal.
        DB::table('fitness_profiles')->whereNotNull('goal')->orderBy('id')->each(function ($row) {
            DB::table('fitness_profiles')->where('id', $row->id)->update(['goals' => json_encode([$row->goal])]);
        });
    }

    public function down(): void
    {
        Schema::table('fitness_profiles', function (Blueprint $table) {
            $table->dropColumn('goals');
        });

        Schema::dropIfExists('kyc_details');
    }
};
