<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One style / colour / destination of an export PO. */
class ExportPoLine extends Model
{
    public const SHIP_MODES = ['sea' => 'Sea', 'air' => 'Air', 'sea_air' => 'Sea-Air', 'courier' => 'Courier'];

    protected $fillable = [
        'export_po_id', 'position', 'item_no', 'style_no', 'style_name', 'color', 'destination', 'ship_mode',
        'ihod', 'sizes', 'qty', 'unit_price',
    ];

    /** sizes is a list of {size, qty}: a JSON object would lose the size order. */
    protected $casts = ['ihod' => 'date', 'sizes' => 'array', 'qty' => 'integer', 'unit_price' => 'decimal:4'];

    public function po()
    {
        return $this->belongsTo(ExportPo::class, 'export_po_id');
    }

    public function shipModeLabel(): ?string
    {
        return self::SHIP_MODES[$this->ship_mode] ?? $this->ship_mode;
    }

    /** The ship mode a text such as "Ocean Freight" means. */
    public static function modeFrom(?string $value): ?string
    {
        $value = strtolower((string) $value);

        return match (true) {
            (bool) preg_match('/sea.*air/', $value) => 'sea_air',
            (bool) preg_match('/courier|currier|dhl/', $value) => 'courier',
            (bool) preg_match('/\bair/', $value) => 'air',
            (bool) preg_match('/\bsea\b|ocean/', $value) => 'sea',
            default => null,
        };
    }

    public function sizeQty(string $size): ?int
    {
        foreach ($this->sizes ?? [] as $row) {
            if ((string) $row['size'] === $size) {
                return (int) $row['qty'];
            }
        }

        return null;
    }
}
