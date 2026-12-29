<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Days the factory worked although the Line Plan has nothing on them (a duty Friday). The missing-data alert asks for them.
        Schema::create('production_duty_days', function (Blueprint $t) {
            $t->id();
            $t->date('duty_date')->unique();
            $t->string('reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_duty_days');
    }
};
