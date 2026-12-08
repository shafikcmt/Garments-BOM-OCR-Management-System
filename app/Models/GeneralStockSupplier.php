<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * General Stock's own supplier list — the local vendors the store buys
 * consumables from.
 *
 * Deliberately NOT the Buyer/Style `Supplier` model. That one holds nominated
 * fabric and trim suppliers tied to bookings, with incoterms, ship modes and
 * tolerances; this one is a plain vendor list. They are different business
 * relationships and share no table and no data.
 */
class GeneralStockSupplier extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Name, plus the contact details the store needs to reach a vendor before
     * placing a purchase. All optional - Name is the only thing required to
     * add a supplier, and the list predates these fields.
     */
    protected $fillable = [
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
        'bank_name',
        'bank_branch',
        'bank_account_name',
        'bank_account_number',
        'bank_routing_number',
        'bank_swift_code',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function purchases()
    {
        return $this->hasMany(StockPurchase::class, 'general_stock_supplier_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Rows offered in the Record Purchase dropdown: active, alphabetical. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('name');
    }

    /**
     * Every receiving recorded against this supplier, newest first, with its totals.
     * Shared by the Store and the Purchasing supplier pages.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array<string, mixed>}
     */
    public function purchaseHistory(): array
    {
        $purchases = $this->purchases()
            ->with('stockItem:id,name,uom')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get();

        return [$purchases, [
            'lines' => $purchases->count(),
            'deliveries' => $purchases->pluck('rv_no')->filter()->unique()->count(),
            'total' => $purchases->sum(fn ($p) => (float) $p->qty * (float) $p->unit_price),
            'last_date' => optional($purchases->first())->purchase_date,
        ]];
    }

    /** Everything the shared Edit Supplier dialog fills in, as one array for a data attribute. */
    public function editPayload(): array
    {
        return $this->only([
            'name', 'contact_person', 'phone', 'email', 'address', 'bank_name', 'bank_branch',
            'bank_account_name', 'bank_account_number', 'bank_routing_number', 'bank_swift_code',
        ]) + [
            'is_active' => (bool) $this->is_active,
            'url' => route('store.stock.purchase-setup.update', $this->id),
        ];
    }
}
