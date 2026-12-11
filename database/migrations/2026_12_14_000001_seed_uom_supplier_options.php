<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_options')) {
            return;
        }

        $order = (int) DB::table('supplier_options')->where('type', 'uom')->max('sort_order');
        $have = DB::table('supplier_options')->where('type', 'uom')->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();

        foreach (['Pcs', 'Mtr', 'Yds', 'Kg', 'Cone', 'Set', 'Roll', 'Ctn'] as $name) {
            if (in_array(mb_strtolower($name), $have, true)) {
                continue;
            }
            DB::table('supplier_options')->insert([
                'type' => 'uom', 'name' => $name, 'sort_order' => ++$order,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Units may have been added by users; nothing to undo.
    }
};
