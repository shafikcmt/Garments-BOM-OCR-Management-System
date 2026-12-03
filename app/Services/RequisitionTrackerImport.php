<?php

namespace App\Services;

use App\Models\GsTrackerLine;
use App\Models\GsTrackerPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Brings the lines of the old "Requisition Tracker" workbook (sheet "Entry") into the tracker.
 *
 * Only typed cells are read. The workbook's formula columns (Required Amount, Amount Paid, Days ...)
 * are worked out here from the typed ones: Required = Req. Qty x Unit price, and a line with a
 * Purchase Qty counts as paid at Purchase Qty x Unit price, in the Procure Type the workbook names.
 * An earlier import is replaced, so running it twice never doubles the lines.
 */
class RequisitionTrackerImport
{
    /** heading (lower case) => field */
    private const COLUMNS = [
        'requisition date' => 'requisition_date', 'requition number' => 'requisition_no', 'requisition number' => 'requisition_no',
        'cs number' => 'cs_no', 'po number/rv' => 'po_no', 'factory / ho' => 'factory_ho', 'monthly / extra' => 'monthly_extra',
        'requesition by' => 'requested_by', 'requisition by' => 'requested_by', 'item name' => 'item_name', 'unit' => 'unit',
        'specification / brand & model' => 'specification', 'type (replace/ new)' => 'item_type', 'department' => 'department',
        'item used for' => 'item_used_for', 'sub category' => 'sub_category', 'item category' => 'category',
        'req. quantity' => 'req_qty', 'unit price' => 'unit_price', 'required amount' => 'required_amount',
        'challan/ bill number' => 'challan_no', 'supplier name' => 'supplier_name', 'procure type' => 'procure_type',
        'purchase quantity' => 'purchase_qty', 'amount paid' => 'amount_paid', 'amount paid on' => 'paid_on',
        'completion date' => 'completion_date', 'material rcv status' => 'rcv_status',
        'amount adjusted' => 'adjusted_amount', 'adjusted on' => 'adjusted_on',
    ];

    /** @return array{lines: int, payments: int, skipped: int} */
    public function run(string $path, int $userId): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $sheet = $book->sheetNameExists('Entry') ? $book->getSheetByName('Entry') : $book->getSheet(0);
        $grid = $sheet->toArray(null, false, false, false);

        $head = null;
        $map = [];
        foreach (array_slice($grid, 0, 20, true) as $i => $row) {
            $found = [];
            foreach ($row as $col => $value) {
                $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
                if (isset(self::COLUMNS[$name])) {
                    $found[self::COLUMNS[$name]] = $col;
                }
            }
            if (isset($found['requisition_date'], $found['item_name'])) {
                $head = $i;
                $map = $found;
                break;
            }
        }

        if ($head === null) {
            throw new \InvalidArgumentException('The sheet needs a heading row with "Requisition Date" and "Item Name". Choose the Requisition Tracker workbook.');
        }

        $lines = $payments = $skipped = 0;

        DB::transaction(function () use ($grid, $head, $map, $userId, &$lines, &$payments, &$skipped) {
            $old = GsTrackerLine::where('source', 'import')->pluck('id');
            GsTrackerPayment::whereIn('gs_tracker_line_id', $old)->delete();
            GsTrackerLine::whereIn('id', $old)->delete();

            foreach (array_slice($grid, $head + 1) as $row) {
                $get = fn (string $field) => isset($map[$field]) ? ($row[$map[$field]] ?? null) : null;
                $item = $this->text($get('item_name'));

                if ($item === null) {
                    if ($this->text($get('requisition_no')) !== null || $this->date($get('requisition_date')) !== null) {
                        $skipped++;
                    }

                    continue;
                }

                $reqQty = $this->number($get('req_qty'));
                $price = $this->number($get('unit_price'));
                $buyQty = $this->number($get('purchase_qty'));
                $status = mb_strtolower((string) $get('rcv_status'));

                $line = GsTrackerLine::create([
                    'source' => 'import',
                    'requisition_date' => $this->date($get('requisition_date')),
                    'requisition_no' => $this->text($get('requisition_no')),
                    'cs_no' => $this->text($get('cs_no')),
                    'po_no' => $this->text($get('po_no')),
                    'factory_ho' => $this->text($get('factory_ho')),
                    'monthly_extra' => $this->text($get('monthly_extra')),
                    'requested_by' => $this->text($get('requested_by')),
                    'item_name' => mb_substr($item, 0, 255),
                    'unit' => $this->text($get('unit')),
                    'specification' => $this->text($get('specification')),
                    'item_type' => $this->itemType($get('item_type')),
                    'department' => RequisitionTracker::department($get('department')) ?: null,
                    'item_used_for' => $this->text($get('item_used_for')),
                    'sub_category' => $this->text($get('sub_category')),
                    'category' => $this->text($get('category')),
                    'req_qty' => $reqQty,
                    'unit_price' => $price,
                    'required_amount' => $this->number($get('required_amount')) ?? ($reqQty !== null && $price !== null ? round($reqQty * $price, 2) : null),
                    'challan_no' => $this->text($get('challan_no')),
                    'supplier_name' => $this->text($get('supplier_name')),
                    'purchase_qty' => $buyQty,
                    'completion_date' => $this->date($get('completion_date')),
                    'rcv_status' => match (true) {
                        str_contains($status, 'done') => 'Done',
                        str_contains($status, 'hold') => 'Hold',
                        str_contains($status, 'susp') => 'Suspended',
                        default => 'Pending',
                    },
                    'created_by' => $userId,
                ]);
                $lines++;

                $paid = $this->number($get('amount_paid'));
                $paid = $paid !== null && $paid > 0 ? $paid : ($buyQty !== null && $price !== null ? round($buyQty * $price, 2) : 0);

                if ($paid > 0) {
                    GsTrackerPayment::create([
                        'gs_tracker_line_id' => $line->id,
                        'amount' => $paid,
                        'paid_on' => $this->date($get('paid_on')),
                        'payment_type' => RequisitionTracker::paymentType($get('procure_type')),
                        'adjusted_amount' => $this->number($get('adjusted_amount')),
                        'adjusted_on' => $this->date($get('adjusted_on')),
                        'remarks' => 'Imported from the old requisition tracker',
                        'created_by' => $userId,
                    ]);
                    $payments++;
                }
            }
        });

        return ['lines' => $lines, 'payments' => $payments, 'skipped' => $skipped];
    }

    /** A typed text; a formula, "-" or blank is nothing. */
    private function text(mixed $v): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }

        $t = trim((string) preg_replace('/\s+/u', ' ', (string) $v));

        return $t === '' || $t === '-' || str_starts_with($t, '=') ? null : $t;
    }

    private function number(mixed $v): ?float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }

        $t = $this->text($v);

        return $t !== null && is_numeric(str_replace(',', '', $t)) ? (float) str_replace(',', '', $t) : null;
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '' || (is_string($v) && str_starts_with(trim($v), '='))) {
            return null;
        }

        try {
            if (is_numeric($v)) {
                return (float) $v > 20000 ? Carbon::instance(Date::excelToDateTimeObject((float) $v))->toDateString() : null;
            }

            return Carbon::parse((string) $v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function itemType(mixed $v): ?string
    {
        $t = mb_strtolower((string) $this->text($v));

        return match (true) {
            $t === '' => null,
            str_contains($t, 'replace') => 'Replace',
            str_contains($t, 'new') => 'New',
            default => null,
        };
    }
}
