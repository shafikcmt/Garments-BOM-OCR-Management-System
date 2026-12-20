<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The Total row of one day's DPR sheet (efficiency of all lines together). Values are fractions, 0.19 = 19%. */
class ProductionDprDayTotal extends Model
{
    protected $fillable = ['report_date', 'plan_eff', 'actual_eff', 'allocated', 'upload_id'];

    protected $casts = ['report_date' => 'date', 'plan_eff' => 'float', 'actual_eff' => 'float', 'allocated' => 'float'];
}
