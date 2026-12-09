<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A suggested value for a detail field (for example Color: Navy). */
class MaterialOption extends Model
{
    protected $fillable = ['field_key', 'category_id', 'value', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
