<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a received item has no Internal PO. Receivings recorded before the PO
 * became required have neither a PO nor a reason, and stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_purchases', function (Blueprint $table) {
            $table->string('no_po_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_purchases', function (Blueprint $table) {
            $table->dropColumn('no_po_reason');
        });
    }
};
