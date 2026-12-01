<?php

use App\Services\BillTracker;
use Illuminate\Database\Migrations\Migration;

/**
 * One tracker row for every bill already received, so the tracker starts full.
 * Safe to run again: rows are matched on supplier + challan no. down() leaves
 * the rows, which the table's own migration removes.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(BillTracker::class)->rebuildAll();
    }

    public function down(): void
    {
        //
    }
};
