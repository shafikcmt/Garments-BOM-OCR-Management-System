<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A requisition line put on hold or suspended. */
class GsTrackerHold extends Model
{
    public const STATUSES = ['Hold', 'Suspended'];

    protected $fillable = ['purchase_requisition_item_id', 'status', 'note', 'updated_by'];
}
