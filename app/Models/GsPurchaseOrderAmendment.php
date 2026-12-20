<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One correction made to a PO after it was checked or issued: who, why, and what changed. */
class GsPurchaseOrderAmendment extends Model
{
    protected $table = 'gs_purchase_order_amendments';

    protected $fillable = ['gs_purchase_order_id', 'user_id', 'user_name', 'status_at_time', 'reason', 'changes'];

    protected $casts = ['changes' => 'array'];
}
