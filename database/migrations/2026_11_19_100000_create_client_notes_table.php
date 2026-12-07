<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Staff-only notes about a client (session notes, injuries seen, goals reached). The customer never sees them.
        // The text is stored encrypted: it often describes injuries and other health details.
        Schema::create('client_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // The trainer or admin who wrote it. The note stays if that account is deleted.
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // session / injury / goal / general
            $table->string('type', 12)->index();
            $table->date('noted_on');
            $table->text('body');
            $table->timestamps();

            $table->index(['customer_id', 'noted_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_notes');
    }
};
