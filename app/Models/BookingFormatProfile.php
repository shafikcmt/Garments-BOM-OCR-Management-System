<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingFormatProfile extends Model
{
    protected $fillable = [
        'name', 'vendor_name', 'item_name', 'is_active', 'split_size_length',
        'column_labels', 'header_labels', 'extra_columns', 'extra_headers',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'split_size_length' => 'boolean',
        'column_labels' => 'array',
        'header_labels' => 'array',
        'extra_columns' => 'array',
        'extra_headers' => 'array',
    ];
}
