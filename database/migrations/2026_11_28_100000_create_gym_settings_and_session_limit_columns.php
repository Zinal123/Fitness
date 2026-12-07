<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Settings staff change on screen (gym location, geo-fence, session limit): one row per key.
     * And two columns on visits: why the system ended a visit, and when the member was warned about the session limit.
     */
    public function up(): void
    {
        Schema::create('gym_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('attendances', function (Blueprint $table) {
            // session_limit | left_area. Null = checked out by a person (or still inside).
            $table->string('checkout_reason', 20)->nullable()->after('checked_out_at');
            $table->timestamp('limit_alerted_at')->nullable()->after('checkout_reason');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['checkout_reason', 'limit_alerted_at']);
        });

        Schema::dropIfExists('gym_settings');
    }
};
