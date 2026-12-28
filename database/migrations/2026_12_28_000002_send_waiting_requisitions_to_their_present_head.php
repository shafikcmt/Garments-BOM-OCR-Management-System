<?php

use App\Services\RequisitionWorkflow;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Departments such as CAD & Sample had no role of their own until today, so
 * their people sat under another department and their requisitions went to
 * that department's head. The ones no head has checked yet go to the head who
 * is set now; signed sheets are untouched. The same rule runs from now on
 * whenever Admin saves a user or a department.
 */
return new class extends Migration
{
    /** Each sheet moves in its own transaction. */
    public $withinTransaction = false;

    public function up(): void
    {
        try {
            $moved = app(RequisitionWorkflow::class)->followHeads();
            Log::info('Waiting requisitions sent to their present head: '.$moved);
        } catch (\Throwable $e) {
            // Must not stop a deploy: saving the user or department does the same.
            Log::error('Could not re-route waiting requisitions: '.$e->getMessage(), ['exception' => $e]);
        }
    }

    public function down(): void
    {
    }
};
