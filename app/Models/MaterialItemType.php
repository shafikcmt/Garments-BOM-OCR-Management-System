<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Production Item Master: the top level (Fabric, Sewing Trim, Packing Trim, Interlining & Filling). */
class MaterialItemType extends Model
{
    protected $fillable = ['code', 'name', 'description', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function categories()
    {
        return $this->hasMany(MaterialCategory::class, 'item_type_id')->orderBy('sort_order')->orderBy('name');
    }

    public function items()
    {
        return $this->hasMany(MaterialItem::class, 'item_type_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
