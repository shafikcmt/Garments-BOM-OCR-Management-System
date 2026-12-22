<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Days the factory did not work (holiday, unplanned closure). The missing-data alert skips them.
        Schema::create('production_off_days', function (Blueprint $t) {
            $t->id();
            $t->date('off_date')->unique();
            $t->string('reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_off_days');
    }
};
