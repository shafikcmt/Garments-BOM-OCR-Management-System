<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\GsBillTracking;
use App\Models\StockPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Bill Tracker's rules: making and keeping the rows that come from
 * Receiving, checking the stage dates SCM enters, and the alert days.
 *
 * A row is keyed by supplier + challan no, so one challan received in two
 * deliveries is one bill. A receiving line with no challan no is its own bill,
 * keyed by its GRN.
 */
class BillTracker
{
    public const WARN_KEY = 'bill_tracker_warn_days';
    public const LATE_KEY = 'bill_tracker_late_days';

    public static function warnDays(): int
    {
        return max(1, (int) AppSetting::get(self::WARN_KEY, 5));
    }

    public static function lateDays(): int
    {
        return max(self::warnDays(), (int) AppSetting::get(self::LATE_KEY, 7));
    }

    /** Normalised, so "KT Corp " and "kt corp" are one supplier and "ch-1" and "CH-1 " are one challan. */
    private static function norm(?string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
    }

    /** The bill a receiving line belongs to. */
    public static function keyFor(StockPurchase $line): string
    {
        return self::keyOf($line->general_stock_supplier_id, $line->supplier_name, $line->challan_no, $line->rv_no, $line->id);
    }

    public static function keyOf(?int $supplierId, ?string $supplierName, ?string $challanNo, ?string $rvNo, ?int $lineId = null): string
    {
        $supplier = $supplierId ? 's'.$supplierId : 'n'.self::norm($supplierName);
        $challan = self::norm($challanNo);

        if ($challan !== '') {
            return 'r|'.$supplier.'|'.$challan;
        }

        return 'g|'.($rvNo ?: 'line'.$lineId);
    }

    /** Every receiving line of the bill a key names. */
    private function linesOf(string $key)
    {
        $parts = explode('|', $key, 3);

        if ($parts[0] === 'g') {
            $rv = $parts[1];

            return StockPurchase::query()->when(
                str_starts_with($rv, 'line'),
                fn ($q) => $q->whereKey((int) substr($rv, 4)),
                fn ($q) => $q->where('rv_no', $rv)->where(fn ($w) => $w->whereNull('challan_no')->orWhere('challan_no', ''))
            );
        }

        [, $supplier, $challan] = $parts;

        return StockPurchase::query()
            ->whereRaw('LOWER(TRIM(challan_no)) = ?', [$challan])
            ->where(fn ($q) => $supplier[0] === 's'
                ? $q->where('general_stock_supplier_id', (int) substr($supplier, 1))
                : $q->whereNull('general_stock_supplier_id')->whereRaw('LOWER(TRIM(supplier_name)) = ?', [substr($supplier, 1)]));
    }

    /**
     * Correct the Challan / Invoice No of a bill. A manual bill just takes the
     * new number. A bill built from receiving corrects the receiving lines too
     * (they are the source: the next sync would otherwise put the old number
     * back) and moves its dates to the new key. Returns an error message, or
     * null when done.
     */
    public function changeChallan(GsBillTracking $bill, ?string $challanNo): ?string
    {
        $challanNo = trim((string) preg_replace('/\s+/u', ' ', (string) $challanNo)) ?: null;

        if ($challanNo === ($bill->challan_no ?: null)) {
            return null;
        }

        if ($challanNo !== null && ($twin = $this->findExisting($bill->general_stock_supplier_id, $bill->supplier_name, $challanNo, $bill->id))) {
            return 'Challan / Invoice No "'.$challanNo.'" of this supplier is already in the tracker (bill #'.$twin->id.').';
        }

        if ($bill->source !== GsBillTracking::SOURCE_RECEIVING) {
            $bill->forceFill(['challan_no' => $challanNo])->save();

            return null;
        }

        if ($challanNo === null) {
            return 'A received bill needs a Challan / Invoice No.';
        }

        $lines = $this->linesOf($bill->link_key)->get();
        if ($lines->isEmpty()) {
            return 'The receiving lines of this bill were not found.';
        }

        $first = $lines->first();
        $newKey = self::keyOf($first->general_stock_supplier_id, $first->supplier_name, $challanNo, $first->rv_no, $first->id);

        if ($newKey !== $bill->link_key && GsBillTracking::where('link_key', $newKey)->exists()) {
            return 'Challan / Invoice No "'.$challanNo.'" already exists for this supplier.';
        }

        DB::transaction(function () use ($lines, $bill, $newKey, $challanNo) {
            // Query-builder update on purpose: no model events, so the bill is moved, not rebuilt.
            StockPurchase::query()->whereKey($lines->pluck('id'))->update(['challan_no' => $challanNo]);
            $bill->forceFill(['link_key' => $newKey, 'challan_no' => $challanNo])->save();
            $this->sync($newKey);
        });

        return null;
    }

    /**
     * Bring the row for one bill up to date with its receiving lines: create it,
     * refresh its supplier, challan date, GRN and PO numbers and received value,
     * or remove it when no line is left and nobody has entered anything on it.
     */
    public function sync(string $key): void
    {
        $lines = $this->linesOf($key)->get(['id', 'rv_no', 'challan_no', 'purchase_date', 'qty', 'unit_price', 'supplier_name', 'general_stock_supplier_id', 'gs_purchase_order_id']);
        $row = GsBillTracking::where('link_key', $key)->first();

        if ($lines->isEmpty()) {
            if ($row && $row->source === GsBillTracking::SOURCE_RECEIVING) {
                $touched = $row->bill_amount !== null || $row->remarks !== null
                    || collect(array_keys(GsBillTracking::STAGES))->contains(fn ($c) => $row->{$c} !== null);

                // Dates SCM entered are not thrown away with a deleted receiving.
                $touched ? $row->forceFill(['auto_amount' => 0, 'grn_nos' => null, 'po_nos' => null])->save() : $row->delete();
            }

            return;
        }

        $first = $lines->first();
        $poNos = DB::table('gs_purchase_orders')->whereIn('id', $lines->pluck('gs_purchase_order_id')->filter()->unique())->pluck('po_no');
        $values = [
            'source' => GsBillTracking::SOURCE_RECEIVING,
            'general_stock_supplier_id' => $first->general_stock_supplier_id,
            'supplier_name' => $first->supplier_name,
            'challan_no' => trim((string) $first->challan_no) ?: null,
            'challan_date' => $lines->min('purchase_date'),
            'grn_nos' => $lines->pluck('rv_no')->filter()->unique()->sort()->implode(', ') ?: null,
            'po_nos' => $poNos->unique()->sort()->implode(', ') ?: null,
            'auto_amount' => round($lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_price), 2),
        ];

        // A bill SCM already added by hand for this supplier and challan IS this bill: it takes
        // the receiving over (keeping its dates, amount and remarks) instead of a second row appearing.
        if (! $row && $values['challan_no'] !== null) {
            $row = $this->findManual($first->general_stock_supplier_id, $first->supplier_name, $values['challan_no']);
        }

        $row ? $row->forceFill($values + ['link_key' => $key])->save() : GsBillTracking::create($values + ['link_key' => $key]);
    }

    /** The bill already in the tracker for this supplier and challan / invoice no, of any source. */
    public function findExisting(?int $supplierId, ?string $supplierName, ?string $challanNo, ?int $exceptId = null): ?GsBillTracking
    {
        $challan = self::norm($challanNo);

        if ($challan === '') {
            return null;
        }

        return $this->sameSupplierAndChallan(GsBillTracking::query(), $supplierId, $supplierName, $challan)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderBy('id')
            ->first();
    }

    /**
     * Every bill already in the tracker with this challan / invoice no, for the live warning while it is typed.
     * "same" is the same supplier's (the bill would be a double entry); the rest are another supplier using the number.
     *
     * @return array{same: list<array<string, mixed>>, other: list<array<string, mixed>>}
     */
    public function matchesFor(?string $challanNo, ?int $supplierId, ?string $supplierName, ?int $exceptId = null): array
    {
        $challan = self::norm($challanNo);
        $out = ['same' => [], 'other' => []];

        if ($challan === '') {
            return $out;
        }

        $bills = GsBillTracking::query()
            ->whereRaw('LOWER(TRIM(challan_no)) = ?', [$challan])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderByDesc('challan_date')->limit(10)->get();

        foreach ($bills as $b) {
            $same = ($supplierId && (int) $b->general_stock_supplier_id === $supplierId)
                || (filled($supplierName) && self::norm($b->supplier_name) === self::norm($supplierName));

            $out[$same ? 'same' : 'other'][] = [
                'supplier' => $b->supplier_name,
                'challan_no' => $b->challan_no,
                'date' => $b->challan_date?->format('d-M-Y'),
                'amount' => number_format($b->amount(), 2),
                'source' => $b->source === GsBillTracking::SOURCE_MANUAL ? 'added by hand' : 'from Receiving',
            ];
        }

        return $out;
    }

    private function findManual(?int $supplierId, ?string $supplierName, string $challanNo): ?GsBillTracking
    {
        return $this->sameSupplierAndChallan(GsBillTracking::query()->where('source', GsBillTracking::SOURCE_MANUAL), $supplierId, $supplierName, self::norm($challanNo))
            ->orderBy('id')
            ->first();
    }

    private function sameSupplierAndChallan($query, ?int $supplierId, ?string $supplierName, string $challan)
    {
        return $query
            ->whereRaw('LOWER(TRIM(challan_no)) = ?', [$challan])
            ->where(fn ($q) => $q
                ->when($supplierId, fn ($w) => $w->where('general_stock_supplier_id', $supplierId))
                ->when($supplierId && filled($supplierName), fn ($w) => $w->orWhereRaw('LOWER(TRIM(supplier_name)) = ?', [self::norm($supplierName)]))
                ->when(! $supplierId, fn ($w) => $w->whereRaw('LOWER(TRIM(supplier_name)) = ?', [self::norm($supplierName)])));
    }

    /**
     * The bill a saved line belonged to BEFORE this save, or null for a new
     * line. Read while the model event fires: after it the model's original
     * values are the new ones.
     */
    public static function previousKeyOf(StockPurchase $line): ?string
    {
        if ($line->wasRecentlyCreated) {
            return null;
        }

        return self::keyOf(
            $line->getOriginal('general_stock_supplier_id'),
            $line->getOriginal('supplier_name'),
            $line->getOriginal('challan_no'),
            $line->getOriginal('rv_no'),
            $line->id,
        );
    }

    /** Sync the bill a line belongs to, and the one it used to belong to when its challan, supplier or GRN changed. */
    public function syncLine(StockPurchase $line, ?string $previousKey = null): void
    {
        $key = self::keyFor($line);
        $this->sync($key);

        if ($previousKey !== null && $previousKey !== $key) {
            $this->sync($previousKey);
        }
    }

    /** A delivery's challan no was corrected: the bill row follows it, keeping its dates. */
    public function renameChallan(string $oldKey, string $newKey): void
    {
        if ($oldKey === $newKey) {
            return;
        }

        $old = GsBillTracking::where('link_key', $oldKey)->first();

        if ($old && ! GsBillTracking::where('link_key', $newKey)->exists()) {
            $old->forceFill(['link_key' => $newKey])->save();
        }
    }

    /** A tracker row for every bill already received. Safe to run again. */
    public function rebuildAll(): int
    {
        $keys = StockPurchase::query()
            ->get(['id', 'rv_no', 'challan_no', 'supplier_name', 'general_stock_supplier_id'])
            ->map(fn (StockPurchase $l) => self::keyFor($l))
            ->unique();

        foreach ($keys as $key) {
            $this->sync($key);
        }

        return $keys->count();
    }

    /**
     * Check a set of stage dates before they are saved: each date on or after
     * the one before it (the challan date for the first), none today or later
     * than today, and no step dated while an earlier one is empty.
     *
     * @param  array<string, ?string>  $dates  column => Y-m-d or null
     */
    public function assertDates(GsBillTracking $bill, array $dates): void
    {
        $errors = [];
        $previous = $bill->challan_date->copy()->startOfDay();
        $previousLabel = 'the challan date ('.$previous->format('d-M-Y').')';
        $emptyBefore = null;

        foreach (GsBillTracking::STAGES as $column => $label) {
            $value = $dates[$column] ?? null;

            if ($value === null || $value === '') {
                $emptyBefore ??= $label;

                continue;
            }

            $date = \Illuminate\Support\Carbon::parse($value)->startOfDay();

            if ($emptyBefore !== null) {
                $errors[$column] = $label.' cannot be dated while '.$emptyBefore.' is empty.';
            } elseif ($date->lt($previous)) {
                $errors[$column] = $label.' cannot be before '.$previousLabel.'.';
            } elseif ($date->gt(\Illuminate\Support\Carbon::today())) {
                $errors[$column] = $label.' cannot be in the future.';
            }

            $previous = $date;
            $previousLabel = $label.' ('.$date->format('d-M-Y').')';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The daily reminder. Returns how many people were notified (0 when no bill
     * is late).
     */
    public function remindLate(): int
    {
        $late = GsBillTracking::open()->get()->filter(fn (GsBillTracking $b) => ($b->waitingDays() ?? 0) >= self::lateDays());

        if ($late->isEmpty()) {
            return 0;
        }

        $message = $late->count().' bill'.($late->count() === 1 ? ' has' : 's have').' waited '.self::lateDays().' days or more at one step.';
        $url = route('store.purchasing.bills.index', ['delay' => 'late']);
        $people = \App\Models\User::permission('store.bill_tracker.edit')->where('status', 1)->get();

        foreach ($people as $user) {
            $existing = \App\Models\AppNotification::where('user_id', $user->id)->where('type', 'bill_tracker_late')->whereNull('read_at')->first();

            $existing
                ? $existing->update(['message' => $message, 'url' => $url])
                : \App\Models\AppNotification::create([
                    'user_id' => $user->id, 'type' => 'bill_tracker_late', 'title' => 'Bills waiting too long',
                    'message' => $message, 'url' => $url,
                ]);
        }

        return $people->count();
    }
}
