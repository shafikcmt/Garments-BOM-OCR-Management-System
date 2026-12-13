<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Some POs kept only their first line's quantity after an edit; set it to the PO Grand Total. */
    public function up(): void
    {
        if (! Schema::hasTable('booking_pos')) {
            return;
        }

        DB::table('booking_pos')->whereNotNull('booking_data')->orderBy('id')->chunkById(200, function ($pos) {
            foreach ($pos as $po) {
                $data = json_decode($po->booking_data, true);
                $items = is_array($data) ? ($data['items'] ?? []) : [];
                if (empty($items) || ! is_array($items)) {
                    continue;
                }

                $num = fn ($v) => is_numeric($c = str_replace(',', '', trim((string) $v))) ? (float) $c : 0.0;
                $total = 0.0;
                foreach ($items as $item) {
                    $total += $num($item['booking_qty'] ?? null) + $num($item['pp_qty'] ?? null);
                }

                if ($total > 0 && abs($total - (float) $po->qty) > 0.0001) {
                    DB::table('booking_pos')->where('id', $po->id)->update(['qty' => round($total, 4)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Not reversible: the earlier values were the inconsistent ones.
    }
};
