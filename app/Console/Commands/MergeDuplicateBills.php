<?php

namespace App\Console\Commands;

use App\Models\GsBillTracking;
use App\Services\BillTracker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Bill Tracker: a bill added by hand (Manual) for the same supplier and challan / invoice no as a
 * bill made from Receiving is one bill. This folds the Manual row into the receiving one: any date,
 * bill amount or remark the receiving row does not have yet is copied across, then the Manual row
 * is removed. Without --apply it only lists what it would do.
 */
class MergeDuplicateBills extends Command
{
    protected $signature = 'bills:merge-duplicates {--apply : Really merge; without it only list}';

    protected $description = 'Fold Manual Bill Tracker rows into the receiving bill with the same supplier and challan no';

    public function handle(BillTracker $tracker): int
    {
        $apply = (bool) $this->option('apply');
        $stageColumns = array_keys(GsBillTracking::STAGES);
        $found = 0;

        GsBillTracking::query()->where('source', GsBillTracking::SOURCE_MANUAL)->whereNotNull('challan_no')->orderBy('id')->each(function (GsBillTracking $manual) use ($tracker, $apply, $stageColumns, &$found) {
            $twin = $tracker->findExisting($manual->general_stock_supplier_id, $manual->supplier_name, $manual->challan_no, $manual->id);

            if (! $twin || $twin->source !== GsBillTracking::SOURCE_RECEIVING) {
                return;
            }

            $found++;
            $this->line(sprintf('Manual #%d  %s / %s  ->  receiving bill #%d', $manual->id, $manual->supplier_name, $manual->challan_no, $twin->id));

            if (! $apply) {
                return;
            }

            DB::transaction(function () use ($manual, $twin, $stageColumns) {
                $copy = [];
                foreach ([...$stageColumns, 'bill_amount', 'remarks'] as $column) {
                    if ($twin->{$column} === null && $manual->{$column} !== null) {
                        $copy[$column] = $manual->{$column};
                    }
                }

                $copy && $twin->forceFill($copy)->save();
                $manual->delete();
            });
        });

        $this->info($found === 0 ? 'No duplicate bills.' : ($apply ? "$found duplicate bill(s) merged." : "$found duplicate bill(s) found. Run again with --apply to merge them."));

        return self::SUCCESS;
    }
}
