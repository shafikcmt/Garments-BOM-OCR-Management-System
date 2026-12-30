<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adj. Qty (owner, 2026-12-30): the Store may raise or lower To Be Procured on
 * a Final Requisition. The extra month groups follow it: Adj. Qty x months.
 *
 * uses_adjustment is set on Final Requisitions merged from now on. Earlier
 * sheets keep the layout and the figures they were made with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requisitions', function (Blueprint $table) {
            $table->boolean('uses_adjustment')->default(false);
        });

        Schema::table('purchase_requisition_items', function (Blueprint $table) {
            // Null: not adjusted, To Be Procured is the calculated figure.
            $table->decimal('adjustment_qty', 18, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requisition_items', function (Blueprint $table) {
            $table->dropColumn('adjustment_qty');
        });

        Schema::table('purchase_requisitions', function (Blueprint $table) {
            $table->dropColumn('uses_adjustment');
        });
    }
};
