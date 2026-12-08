<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One payment (or adjustment) against a requisition line. */
class GsTrackerPayment extends Model
{
    public const TYPES = ['Cash', 'BEFTN', 'Cheque', 'Other'];

    protected $fillable = [
        'purchase_requisition_item_id', 'gs_tracker_line_id', 'amount', 'paid_on', 'payment_type', 'paid_to',
        'adjusted_amount', 'adjusted_on', 'remarks', 'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'adjusted_amount' => 'float',
        'paid_on' => 'date',
        'adjusted_on' => 'date',
    ];
}
