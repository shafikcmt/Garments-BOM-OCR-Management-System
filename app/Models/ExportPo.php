<?php

namespace App\Models;

use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** One buyer export PO (PO Tracking). */
class ExportPo extends Model
{
    public const CANCELLED = 'cancelled';

    /** In life order. */
    public const STATUSES = [
        'placed' => 'Placed',
        'booked' => 'Booked',
        'shipped' => 'Shipped',
        'documents_sent' => 'Documents sent',
        'delivered' => 'Delivered',
        self::CANCELLED => 'Cancelled',
    ];

    /** Not shipped yet, so a passed IHOD means late. */
    public const OPEN_STATUSES = ['placed', 'booked'];

    protected $fillable = [
        'buyer_id', 'po_no', 'contract_no', 'season', 'po_date', 'buyer_version', 'currency', 'status', 'remarks',
        'created_by', 'updated_by',
    ];

    protected $casts = ['po_date' => 'date'];

    protected $attributes = ['status' => 'placed', 'currency' => 'USD'];

    protected static function booted(): void
    {
        static::saving(function (ExportPo $po) {
            $po->po_no = trim((string) $po->po_no);
            $po->po_key = self::keyFor($po->po_no);
        });
    }

    /** The matching key of a PO number: upper-case, no spaces. */
    public static function keyFor(?string $poNo): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', (string) $poNo));
    }

    public function buyer()
    {
        return $this->belongsTo(Buyer::class)->withTrashed();
    }

    public function lines()
    {
        return $this->hasMany(ExportPoLine::class)->orderBy('position')->orderBy('id');
    }

    /** Newest PDF first. */
    public function files()
    {
        return $this->belongsToMany(ExportPoFile::class, 'export_po_file')->withTimestamps()->orderByDesc('export_po_files.id');
    }

    public function logs()
    {
        return $this->hasMany(ExportPoLog::class)->orderByDesc('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function totalQty(): int
    {
        return (int) $this->lines->sum('qty');
    }

    public function totalValue(): float
    {
        return round((float) $this->lines->sum(fn (ExportPoLine $l) => $l->qty * (float) $l->unit_price), 2);
    }

    public function firstIhod(): ?Carbon
    {
        return $this->lines->pluck('ihod')->filter()->min();
    }

    /** Not shipped and an IHOD has passed. */
    public function isLate(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && ($this->firstIhod()?->toDateString() ?? '9999') < LocalTime::today()->toDateString();
    }

    /** Size names used on the lines, in the order they were entered. @return list<string> */
    public function sizeNames(): array
    {
        return $this->lines->flatMap(fn (ExportPoLine $l) => array_column($l->sizes ?? [], 'size'))->unique()->values()->all();
    }
}
