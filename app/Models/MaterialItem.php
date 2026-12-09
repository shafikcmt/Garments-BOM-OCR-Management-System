<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Production Item Master entry (a thread, a zipper, a fabric...). The SKU is given once and never changes. */
class MaterialItem extends Model
{
    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

    protected $fillable = [
        'item_type_id', 'category_id', 'name', 'name_is_custom', 'supplier_article_no', 'sap_code', 'specs', 'spec_signature',
        'stock_uom', 'purchase_uom', 'uom_conversion', 'default_wastage', 'safety_level', 'standard_price', 'status', 'remarks',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'specs' => 'array', 'name_is_custom' => 'boolean', 'uom_conversion' => 'decimal:6', 'default_wastage' => 'decimal:3',
        'safety_level' => 'decimal:3', 'standard_price' => 'decimal:4',
    ];

    public function type()
    {
        return $this->belongsTo(MaterialItemType::class, 'item_type_id');
    }

    public function category()
    {
        return $this->belongsTo(MaterialCategory::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** The saved detail values with their labels, in the category's order. @return list<array{label: string, value: string}> */
    public function detailPairs(): array
    {
        $values = (array) $this->specs;

        return collect($this->category?->fields() ?? [])
            ->map(fn ($f) => ['label' => $f['label'], 'value' => trim((string) ($values[$f['key']] ?? ''))])
            ->filter(fn ($p) => $p['value'] !== '')->values()->all();
    }
}
