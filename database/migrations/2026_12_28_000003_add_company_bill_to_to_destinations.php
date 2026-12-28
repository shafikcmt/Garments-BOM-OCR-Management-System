<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The company Bill To was fixed text in the PO code. Put it in the saved list, open to
 * all buyers, so new POs keep it by default and Admin can edit or delete it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $title = 'Humana Apparels Private Limited';

        $exists = DB::table('booking_delivery_destinations')
            ->whereNull('buyer_id')
            ->where('kind', 'bill_to')
            ->where('title', $title)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('booking_delivery_destinations')->insert([
            'buyer_id' => null,
            'kind' => 'bill_to',
            'title' => $title,
            'details' => implode("\n", [
                'Humana Apparels Private Limited',
                'Momin Nagar, Gorai, Mirzapur, Tangail - 1941, Bangladesh',
                'Attn: Robin / Ashif Contact: +8801992371918 / +8801914650402',
                'BIN: 005635381-0406 TIN: 780096271681',
            ]),
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Left in place: Admin may have edited it.
    }
};
