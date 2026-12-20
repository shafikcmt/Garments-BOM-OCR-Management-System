<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One style on one ex-factory date, with how far it has got (cut, input, output, packed, shipped). */
class ProductionShipmentRow extends Model
{
    protected $fillable = ['ex_factory_date', 'ihod_date', 'buyer', 'style', 'ship_status', 'order_qty', 'cutting_qty', 'input_qty', 'output_qty', 'pack_qty', 'ship_qty', 'source', 'upload_id', 'created_by'];

    protected $casts = ['ex_factory_date' => 'date', 'ihod_date' => 'date'];
}
