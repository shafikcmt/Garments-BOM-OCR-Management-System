<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null = available to every buyer (all existing destinations stay that way).
        Schema::table('booking_delivery_destinations', function (Blueprint $table) {
            $table->foreignId('buyer_id')->nullable()->after('id')->constrained('buyers')->nullOnDelete();
            // ship_to (default, existing rows) or bill_to.
            $table->string('kind', 20)->default('ship_to')->after('buyer_id');
        });
    }

    public function down(): void
    {
        Schema::table('booking_delivery_destinations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('buyer_id');
            $table->dropColumn('kind');
        });
    }
};
