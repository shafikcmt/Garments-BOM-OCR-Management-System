<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A user Admin chose to approve new Material Items (all types, or one type). */
class MaterialItemApprover extends Model
{
    protected $fillable = ['user_id', 'item_type_id', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function type()
    {
        return $this->belongsTo(MaterialItemType::class, 'item_type_id');
    }
}
