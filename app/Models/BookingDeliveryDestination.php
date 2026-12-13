<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingDeliveryDestination extends Model
{
    use HasFactory;

    protected $fillable = [
        'buyer_id',
        'kind',
        'title',
        'details',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function buyer()
    {
        return $this->belongsTo(Buyer::class)->withTrashed();
    }
}
