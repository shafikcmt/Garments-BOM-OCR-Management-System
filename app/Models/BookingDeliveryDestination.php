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

    /** Bill To a new PO starts with: the buyer's first one, else the first open to all buyers. */
    public static function defaultBillTo(?int $buyerId): ?self
    {
        $active = fn () => static::query()
            ->where('is_active', true)
            ->where('kind', 'bill_to')
            ->orderBy('sort_order')
            ->orderBy('title');

        return ($buyerId ? $active()->where('buyer_id', $buyerId)->first() : null)
            ?? $active()->whereNull('buyer_id')->first();
    }

    /**
     * Ship To a new PO starts with: the buyer's own, only when there is exactly one.
     * With several, or only all-buyer places, the user chooses.
     */
    public static function defaultShipTo(?int $buyerId): ?self
    {
        if (! $buyerId) {
            return null;
        }

        $own = static::query()
            ->where('is_active', true)
            ->where('kind', 'ship_to')
            ->where('buyer_id', $buyerId)
            ->limit(2)
            ->get();

        return $own->count() === 1 ? $own->first() : null;
    }
}
