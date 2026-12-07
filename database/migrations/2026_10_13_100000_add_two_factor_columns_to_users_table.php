<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Encrypted with the app key. Present but unconfirmed while the user is still setting it up.
            $table->text('two_factor_secret')->nullable()->after('remember_token');
            // Encrypted list of SHA-256 hashes of the one-time recovery codes (the codes themselves are never stored).
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            // Set when the user proved they can generate a code; until then the secret is not enforced at login.
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            // Time-step of the last accepted code, so the same code cannot be used twice.
            $table->unsignedBigInteger('two_factor_last_timestamp')->nullable()->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_timestamp']);
        });
    }
};
