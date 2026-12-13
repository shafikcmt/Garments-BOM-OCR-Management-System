<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PraExtraColumn extends Model
{
    protected $fillable = ['buyer_id', 'label', 'header_id', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function buyer()
    {
        return $this->belongsTo(Buyer::class);
    }

    public function header()
    {
        return $this->belongsTo(ExcelHeader::class, 'header_id');
    }
}
