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

    /** Colour of the status mark. */
    public const TONES = ['booked' => 'info', 'shipped' => 'primary', 'documents_sent' => 'primary', 'delivered' => 'success', self::CANCELLED => 'danger'];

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

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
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

    /** Days from today to the first IHOD, below 0 when it has passed; null when shipped or without an IHOD. */
    public function daysToShip(): ?int
    {
        $ihod = $this->firstIhod();

        return $ihod === null || ! in_array($this->status, self::OPEN_STATUSES, true) ? null
            : (int) Carbon::parse(LocalTime::today()->toDateString())->diffInDays(Carbon::parse($ihod->toDateString()), false);
    }

    /** "in 10 days", "today", "5 days late". */
    public function shipHint(): ?string
    {
        $days = $this->daysToShip();

        return match (true) {
            $days === null => null,
            $days === 0 => 'today',
            $days > 0 => 'in ' . $days . ($days === 1 ? ' day' : ' days'),
            default => -$days . ($days === -1 ? ' day' : ' days') . ' late',
        };
    }

    /** Size names used on the lines, in the order they were entered. @return list<string> */
    public function sizeNames(): array
    {
        return $this->lines->flatMap(fn (ExportPoLine $l) => array_column($l->sizes ?? [], 'size'))->unique()->values()->all();
    }
}
