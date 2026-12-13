<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extra columns an Admin adds to the Payment Request Approval sheet, for all buyers or one buyer.
        Schema::create('pra_extra_columns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('buyer_id')->nullable();
            $table->string('label', 60);
            $table->unsignedBigInteger('header_id')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pra_extra_columns');
    }
};
