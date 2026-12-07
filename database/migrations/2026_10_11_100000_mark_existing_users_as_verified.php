<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email verification became mandatory. Everyone who already has an account was created or accepted
 * by the gym before that rule existed, so they are treated as verified and are not locked out.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        // Nothing to undo: we cannot know which accounts were unverified before.
    }
};
