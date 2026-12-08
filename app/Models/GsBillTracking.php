<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One supplier bill (challan / invoice) on its way from Receiving to the
 * cheque. See the table's migration. Days are worked out here, when read.
 */
class GsBillTracking extends Model
{
    public const SOURCE_RECEIVING = 'receiving';
    public const SOURCE_MANUAL = 'manual';

    /**
     * The eight steps after receiving, in order: column => label. SCM enters
     * every date. A step cannot be dated before the one before it, nor
     * without it.
     *
     * @var array<string, string>
     */
    public const STAGES = [
        'store_to_scm_date' => 'Store to SCM',
        'bill_process_date' => 'Bill Process',
        'bill_check_date' => 'Bill Check',
        'bill_release_date' => 'Bill Release',
        'audit_submission_date' => 'Audit Submission',
        'audit_release_date' => 'Audit Release',
        'account_submission_date' => 'Account Submission',
        'cheque_received_date' => 'Cheque Received',
    ];

    protected $fillable = [
        'link_key', 'source', 'general_stock_supplier_id', 'supplier_name', 'challan_no', 'challan_date',
        'grn_nos', 'po_nos', 'auto_amount', 'bill_amount',
        'store_to_scm_date', 'bill_process_date', 'bill_check_date', 'bill_release_date',
        'audit_submission_date', 'audit_release_date', 'account_submission_date', 'cheque_received_date',
        'remarks', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'challan_date' => 'date',
        'store_to_scm_date' => 'date',
        'bill_process_date' => 'date',
        'bill_check_date' => 'date',
        'bill_release_date' => 'date',
        'audit_submission_date' => 'date',
        'audit_release_date' => 'date',
        'account_submission_date' => 'date',
        'cheque_received_date' => 'date',
        'auto_amount' => 'decimal:2',
        'bill_amount' => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(GeneralStockSupplier::class, 'general_stock_supplier_id')->withTrashed();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('cheque_received_date');
    }

    /** The amount of the bill: the one typed from the supplier's bill, else what was received. */
    public function amount(): float
    {
        return (float) ($this->bill_amount ?? $this->auto_amount);
    }

    public function isOpen(): bool
    {
        return $this->cheque_received_date === null;
    }

    /** The step still to be done (a column of STAGES), or null once the cheque is received. */
    public function currentStage(): ?string
    {
        foreach (array_keys(self::STAGES) as $column) {
            if ($this->{$column} === null) {
                return $column;
            }
        }

        return null;
    }

    /** The step the bill waits for, in words. */
    public function currentStageLabel(): string
    {
        $stage = $this->currentStage();

        return $stage ? self::STAGES[$stage] : 'Completed';
    }

    /** Days from the previous date (the challan date for the first step) to this step's date. Null when the step is not done. */
    public function daysAt(string $column): ?int
    {
        if ($this->{$column} === null) {
            return null;
        }

        $columns = array_keys(self::STAGES);
        $i = array_search($column, $columns, true);
        $from = $i === 0 ? $this->challan_date : $this->{$columns[$i - 1]};

        return $from === null ? null : (int) $from->diffInDays($this->{$column}, false);
    }

    /** Days the bill has waited at its current step: today minus its last date. Null when completed. */
    public function waitingDays(?Carbon $today = null): ?int
    {
        if (! $this->isOpen()) {
            return null;
        }

        $today ??= Carbon::today();
        $last = $this->challan_date;

        foreach (array_keys(self::STAGES) as $column) {
            if ($this->{$column} === null) {
                break;
            }
            $last = $this->{$column};
        }

        return max(0, (int) $last->diffInDays($today, false));
    }

    /** Days from the challan date to the cheque, or to today while the bill is open ("Days Given"). */
    public function daysGiven(?Carbon $today = null): int
    {
        $end = $this->cheque_received_date ?? ($today ?? Carbon::today());

        return max(0, (int) $this->challan_date->diffInDays($end, false));
    }
}
