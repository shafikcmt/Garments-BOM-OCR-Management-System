<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A category under an item type (Thread, Zipper...). Carries its own list of
 * detail fields, so every category records what matters for it.
 */
class MaterialCategory extends Model
{
    protected $fillable = ['item_type_id', 'name', 'short_code', 'default_uom', 'examples', 'spec_fields', 'sort_order', 'is_active'];

    protected $casts = ['spec_fields' => 'array', 'is_active' => 'boolean'];

    public function type()
    {
        return $this->belongsTo(MaterialItemType::class, 'item_type_id');
    }

    public function items()
    {
        return $this->hasMany(MaterialItem::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** @return list<array{key: string, label: string}> */
    public function fields(): array
    {
        return collect($this->spec_fields ?? [])->filter(fn ($f) => ! empty($f['key']) && ! empty($f['label']))->values()->all();
    }
}
