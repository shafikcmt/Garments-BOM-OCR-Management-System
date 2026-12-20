<?php

namespace App\Models;

use App\Models\Concerns\CountsInProductionReports;
use Illuminate\Database\Eloquent\Model;

/** One line's quality check for one day: pieces checked, defects found and which defects. */
class ProductionDhuEntry extends Model
{
    use CountsInProductionReports;

    protected $fillable = ['report_date', 'floor', 'line_no', 'buyer', 'style', 'colour', 'check_qty', 'pass_qty', 'total_defects', 'defects', 'source', 'status', 'upload_id', 'entered_by'];

    protected $casts = ['report_date' => 'date', 'line_no' => 'integer', 'check_qty' => 'integer', 'pass_qty' => 'integer', 'total_defects' => 'integer', 'defects' => 'array'];
}
