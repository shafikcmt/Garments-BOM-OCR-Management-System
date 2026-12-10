<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Production Item Master entry (a thread, a zipper, a fabric...). The SKU is given once and never changes. */
class MaterialItem extends Model
{
    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

    public const APPROVALS = ['approved' => 'Approved', 'pending' => 'Waiting for approval', 'returned' => 'Returned'];

    protected $fillable = [
        'item_type_id', 'category_id', 'name', 'name_is_custom', 'supplier_article_no', 'sap_code', 'specs', 'spec_signature',
        'stock_uom', 'purchase_uom', 'uom_conversion', 'default_wastage', 'safety_level', 'standard_price', 'status', 'remarks',
        'approval_status', 'approved_by', 'approved_at', 'approval_note', 'store_verified_by', 'store_verified_at',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'specs' => 'array', 'name_is_custom' => 'boolean', 'uom_conversion' => 'decimal:6', 'default_wastage' => 'decimal:3',
        'safety_level' => 'decimal:3', 'standard_price' => 'decimal:4', 'approved_at' => 'datetime', 'store_verified_at' => 'datetime',
    ];

    public function type()
    {
        return $this->belongsTo(MaterialItemType::class, 'item_type_id');
    }

    public function category()
    {
        return $this->belongsTo(MaterialCategory::class, 'category_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function storeVerifier()
    {
        return $this->belongsTo(User::class, 'store_verified_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Active and approved: the only items BOM, Consumption Master and the Store may pick. */
    public function scopeUsable($query)
    {
        return $query->where('status', 'active')->where('approval_status', 'approved');
    }

    /** The saved detail values with their labels, in the category's order. @return list<array{label: string, value: string}> */
    public function detailPairs(): array
    {
        $values = (array) $this->specs;

        return collect($this->category?->fields() ?? [])
            ->map(fn ($f) => ['label' => $f['label'], 'value' => trim((string) ($values[$f['key']] ?? ''))])
            ->filter(fn ($p) => $p['value'] !== '')->values()->all();
    }

    public function logs()
    {
        return $this->hasMany(MaterialItemLog::class)->latest('id');
    }
}
