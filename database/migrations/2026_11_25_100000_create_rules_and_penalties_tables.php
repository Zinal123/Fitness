<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gym rules (what members agree to) and penalties (what staff issue to a member who broke one).
     * A penalty can carry a proof file (private disk), the member acknowledges it, and staff can waive it.
     * The text of a penalty is encrypted at rest: it describes a person's behaviour.
     */
    public function up(): void
    {
        Schema::create('gym_rules', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('body');
            $table->unsignedSmallInteger('sort_order')->default(0);
            // Only active rules are shown to members.
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('penalties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // The rule that was broken. Its title is copied, so the history still reads right if the rule is edited or deleted.
            $table->foreignId('rule_id')->nullable()->constrained('gym_rules')->nullOnDelete();
            $table->string('rule_title', 120)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            // Optional fine. Collecting it is done at the front desk (recorded here only).
            $table->decimal('amount', 10, 2)->nullable();
            // A photo or PDF kept on the private disk.
            $table->string('proof_path')->nullable();
            // issued -> acknowledged (by the member), or waived (by staff)
            $table->string('status', 12)->default('issued');
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('member_response')->nullable();
            $table->timestamp('waived_at')->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('waive_reason')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penalties');
        Schema::dropIfExists('gym_rules');
    }
};
