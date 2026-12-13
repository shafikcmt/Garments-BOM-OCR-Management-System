<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_format_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('vendor_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('split_size_length')->default(false);
            $table->json('column_labels')->nullable();
            $table->json('header_labels')->nullable();
            $table->json('extra_columns')->nullable();
            $table->json('extra_headers')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_format_profiles');
    }
};
