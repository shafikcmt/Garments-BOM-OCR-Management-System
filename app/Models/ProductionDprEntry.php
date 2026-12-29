<?php

namespace App\Models;

use App\Models\Concerns\CountsInProductionReports;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One line's sewing result for one day: the DPR row, from Excel upload or daily entry. */
class ProductionDprEntry extends Model
{
    use CountsInProductionReports;

    protected $fillable = [
        'report_date', 'line_no', 'buyer', 'style', 'operators', 'work_hours', 'smv', 'plan_qty',
        'output_qty', 'remarks', 'source', 'status', 'upload_id', 'entered_by', 'approved_by',
    ];

    protected $casts = [
        'report_date' => 'date', 'line_no' => 'integer', 'operators' => 'integer', 'work_hours' => 'float',
        'smv' => 'float', 'plan_qty' => 'integer', 'output_qty' => 'integer',
    ];

    /** Leave out zero-output rows on a marked off day, so such a day is never the newest day of a report. */
    public function scopeNotIdleOffDay(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('output_qty', '>', 0)
            ->orWhereNotExists(fn ($s) => $s->from('production_off_days')->whereColumn('production_off_days.off_date', 'production_dpr_entries.report_date')));
    }
}
