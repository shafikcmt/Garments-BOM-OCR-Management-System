<?php

namespace App\Models;

use App\Models\Concerns\CountsInProductionReports;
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
}
