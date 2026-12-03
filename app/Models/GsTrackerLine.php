<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A requisition line from before the system (imported from the old workbook) or typed by hand. */
class GsTrackerLine extends Model
{
    public const STATUSES = ['Done', 'Pending', 'Hold', 'Suspended'];

    protected $fillable = [
        'source', 'requisition_date', 'requisition_no', 'cs_no', 'po_no', 'factory_ho', 'monthly_extra', 'requested_by',
        'item_name', 'unit', 'specification', 'item_type', 'department', 'item_used_for', 'sub_category', 'category',
        'req_qty', 'unit_price', 'required_amount', 'challan_no', 'supplier_name', 'purchase_qty', 'completion_date',
        'rcv_status', 'created_by',
    ];

    protected $casts = [
        'requisition_date' => 'date',
        'completion_date' => 'date',
        'req_qty' => 'float',
        'unit_price' => 'float',
        'required_amount' => 'float',
        'purchase_qty' => 'float',
    ];

    public function payments()
    {
        return $this->hasMany(GsTrackerPayment::class, 'gs_tracker_line_id');
    }
}
