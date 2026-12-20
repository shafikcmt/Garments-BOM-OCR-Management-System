<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Planned sewing quantity for one line, style and day (from the Line Plan Excel or typed in). */
class ProductionLinePlan extends Model
{
    protected $fillable = ['plan_date', 'line_no', 'buyer', 'style', 'plan_qty', 'source', 'upload_id', 'created_by'];

    protected $casts = ['plan_date' => 'date', 'line_no' => 'integer', 'plan_qty' => 'integer'];
}
