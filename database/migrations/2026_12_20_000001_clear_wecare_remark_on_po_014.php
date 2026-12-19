<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-off data fix, approved by the owner: PO DEC-26-MKC-HS-014 printed "Wecare" in its
 * item Remarks. That text was copied from the requisition's Specification by the old
 * Direct PO code; the maker never typed it. Clears only that exact value on that PO.
 * Safe to run anywhere: it matches nothing where the PO does not exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        $poIds = DB::table('gs_purchase_orders')->where('po_no', 'DEC-26-MKC-HS-014')->pluck('id');

        if ($poIds->isEmpty()) {
            return;
        }

        DB::table('gs_purchase_order_items')
            ->whereIn('gs_purchase_order_id', $poIds)
            ->where('remarks', 'Wecare')
            ->update(['remarks' => null]);
    }

    public function down(): void
    {
        // The cleared text was copied data, not something to restore.
    }
};
