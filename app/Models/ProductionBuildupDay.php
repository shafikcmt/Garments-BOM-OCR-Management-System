<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Plan and actual pieces for one stage (cutting, sewing, finishing) on one day. */
class ProductionBuildupDay extends Model
{
    public const STAGES = ['cutting' => 'Cutting', 'sewing' => 'Sewing', 'finishing' => 'Finishing'];

    protected $fillable = ['report_date', 'stage', 'plan_qty', 'actual_qty', 'upload_id'];

    protected $casts = ['report_date' => 'date', 'plan_qty' => 'integer', 'actual_qty' => 'integer'];
}
