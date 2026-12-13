<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A user's unfinished booking preview (edits, removed lines, highlights), kept until the PO is made.
        Schema::create('booking_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('draft_key', 64);
            $table->text('payload');
            $table->timestamps();
            $table->unique(['user_id', 'draft_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_drafts');
    }
};
