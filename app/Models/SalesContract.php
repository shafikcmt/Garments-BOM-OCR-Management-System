<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An export Sales Contract / LC and its back-to-back limit (Accounts). */
class SalesContract extends Model
{
    protected $fillable = [
        'sc_no', 'sc_key', 'buyer_name', 'season_name', 'importer', 'amount', 'lc_date',
        'last_shipment_date', 'btb_percent', 'lien_bank', 'status', 'shipped_qty', 'shipped_value',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'btb_percent' => 'decimal:2',
        'lc_date' => 'date',
        'last_shipment_date' => 'date',
        'shipped_qty' => 'decimal:2',
        'shipped_value' => 'decimal:2',
    ];

    /** The matching key of an SC/LC number: trimmed, upper-case, inner spaces collapsed. */
    public static function keyFor(?string $scNo): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim((string) $scNo)));
    }

    protected static function booted(): void
    {
        static::saving(function (SalesContract $contract) {
            $contract->sc_no = trim((string) $contract->sc_no);
            $contract->sc_key = self::keyFor($contract->sc_no);
        });
    }
}
