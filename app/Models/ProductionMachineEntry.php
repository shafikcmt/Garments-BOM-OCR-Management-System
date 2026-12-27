<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line's machines, minutes and output for one day, and why it made nothing: a row of the Machine Efficiency Excel. */
class ProductionMachineEntry extends Model
{
    protected $fillable = [
        'report_date', 'line_no', 'machines', 'season', 'buyer', 'style', 'production_type', 'smv', 'output_qty', 'available_min', 'remarks', 'upload_id',
    ];

    protected $casts = [
        'report_date' => 'date', 'line_no' => 'integer', 'machines' => 'integer', 'smv' => 'float', 'output_qty' => 'integer', 'available_min' => 'float',
    ];
}
