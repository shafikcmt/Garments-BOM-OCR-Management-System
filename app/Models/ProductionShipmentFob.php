<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Planned and shipped FOB value for one ex-factory date (from the Summary sheet). */
class ProductionShipmentFob extends Model
{
    protected $table = 'production_shipment_fob';

    protected $fillable = ['ex_factory_date', 'order_status', 'ship_status', 'plan_fob', 'ship_fob', 'upload_id'];

    protected $casts = ['ex_factory_date' => 'date', 'plan_fob' => 'float', 'ship_fob' => 'float'];
}
