<?php

namespace App\Services;

use App\Support\PpQty;
use App\Mail\PiMissingAlertMail;
use App\Models\AppNotification;
use App\Models\BookingPo;
use App\Models\ExcelCell;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\User;
use App\Support\Concerns\ScopesToAssignedBuyers;
use App\Support\PiAlertSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BookingPoSourceService
{
    /**
     * Buyer scoping, applied to the SEARCH and BROWSE methods only.
     *
     * WHICH METHODS, AND WHY ONLY THOSE. This service does two different jobs,
     * and only one of them is allowed to be narrowed:
     *
     *   SEARCH / BROWSE   bookingPosMatching(), browseOptionsForGroup() and
     *                     rowsMatchingGroupValue() answer "what is out there?".
     *                     They are the pickers behind Store's PO search, style
     *                     search and style-BOM lookup, and every one of them
     *                     hands back records the caller never named. Scoped.
     *                     distinctValuesForGroup(), bookingPosForGroupValue()
     *                     and itemRowsForBuyer() are compositions of
     *                     browseOptionsForGroup(), so they inherit it for free
     *                     — which is the whole reason those three were written
     *                     as compositions rather than as queries of their own.
     *
     *   PER-RECORD READ   sourceValueForBookingPo(), paymentSnapshot(),
     *                     itemRowsForBookingPo(), siblingSourceRows() answer
     *                     "what does THIS record say?" about a PO the caller
     *                     already holds and has already been authorised for.
     *                     NOT scoped, and they must not be: scoping them would
     *                     silently drop sibling BOM lines out of a PO the user
     *                     is legitimately looking at, turning an access rule
     *                     into wrong totals.
     *
     * NOBODY OUTSIDE STORE CALLS THE SCOPED SIX. Supply Chain's
     * PaymentRequestController, BackfillStockSapCode and CheckMissingPiAlerts
     * use only the per-record and pure-helper methods, so this is additive for
     * Store and invisible to every other department — checked before it was
     * added, and worth re-checking before a seventh method is scoped.
     *
     * INVISIBLE UNTIL SOMEBODY IS CONFINED. applyBuyerScope() returns at its
     * first line for a viewer who is not buyer-confined, and every user is on
     * buyer_scope_mode 'all' today. The console commands above run with no
     * authenticated user at all, where buyerScopeViewer() is null and the
     * scope is likewise a no-op — a scheduled PI alert must never depend on who
     * happened to be logged in.
     */
    use ScopesToAssignedBuyers;

    protected array $headerIdCache = [];

    protected ?Collection $poNumberHeaderIdsCache = null;

    /** @var array<string, Collection<int, int>> */
    protected array $headerIdsByGroup = [];

    public function sourceValueForBookingPo(BookingPo $bookingPo, string $group): ?string
    {
        $bookingPo->loadMissing(['excelRow.cells.header']);

        if ($bookingPo->excelRow) {
            $value = $this->sourceValueForRow($bookingPo->excelRow, $group);

            if (! $this->isBlankForGroup($group, $value)) {
                return $value;
            }
        }

        return $this->fallbackValueFromBookingPo($bookingPo, $group);
    }

    public function sourceValueForRow(ExcelRow $row, string $group): ?string
    {
        $row->loadMissing(['cells.header']);

        $aliases = collect($this->headerAliases($group))
            ->map(fn ($alias) => $this->normalize($alias))
            ->filter()
            ->unique()
            ->values()
            ->all();

        // SALES CONTRACT follows the same rule: the alias list ranks the dedicated
        // Sales Contract column ahead of the plain Contract Number fallbacks.
        //
        // MATERIALS ORDERED is the quantity Supply Chain fills in, and the alias
        // list below ranks it ahead of Materials To Be Ordered, which is only the
        // fallback. Taking whichever matching cell came first in the sheet put the
        // calculated Materials To Be Ordered (a column further left) ahead of the
        // typed figure, so PI Amount was built on the wrong quantity.
        //
        // MATERIAL COLOR: the garment (GMTS) colour is only the fallback for a sheet
        // with no material colour, though its column sits further left.
        if (in_array($group, ['materials_ordered', 'sales_contract', 'material_color'], true)) {
            foreach ($aliases as $alias) {
                foreach ($row->cells as $cell) {
                    if (! $cell->header) {
                        continue;
                    }

                    $value = trim((string) $cell->value);
                    if ($this->isBlankForGroup($group, $value)) {
                        continue;
                    }

                    if ($this->normalize($cell->header->header_key) === $alias
                        || $this->normalize($cell->header->header_name) === $alias
                        || $this->normalize($cell->header->formula_key ?? '') === $alias) {
                        return $value;
                    }
                }
            }
        }

        foreach ($row->cells as $cell) {
            if (! $cell->header) {
                continue;
            }

            $value = trim((string) $cell->value);
            if ($this->isBlankForGroup($group, $value)) {
                continue;
            }

            $headerKey = $this->normalize($cell->header->header_key);
            $headerName = $this->normalize($cell->header->header_name);
            $formulaKey = $this->normalize($cell->header->formula_key ?? '');

            if (in_array($headerKey, $aliases, true) || in_array($headerName, $aliases, true) || in_array($formulaKey, $aliases, true)) {
                return $value;
            }
        }

        foreach ($row->cells as $cell) {
            if (! $cell->header) {
                continue;
            }

            $value = trim((string) $cell->value);
            if ($this->isBlankForGroup($group, $value)) {
                continue;
            }

            $headerKey = $this->normalize($cell->header->header_key);
            $headerName = $this->normalize($cell->header->header_name);

            if ($this->fallbackMatch($group, $headerKey) || $this->fallbackMatch($group, $headerName)) {
                return $value;
            }
        }

        return null;
    }

    public function bookingPoPiStatus(BookingPo $bookingPo): string
    {
        $status = trim((string) $this->sourceValueForBookingPo($bookingPo, 'pi_status'));
        $piNumber = $this->sourceValueForBookingPo($bookingPo, 'pi_number');

        if ($this->normalizeStatus($status) === 'pi_received' || ! $this->isBlankValue($piNumber)) {
            return 'PI Received';
        }

        if ($this->hasRealPoNumber($bookingPo->po_no)) {
            return 'PI Pending';
        }

        return 'Waiting for PO';
    }

    public function bookingPoHasPiReceived(BookingPo $bookingPo): bool
    {
        return $this->bookingPoPiStatus($bookingPo) === 'PI Received';
    }

    public function bookingPoPaymentStatus(BookingPo $bookingPo): string
    {
        $status = trim((string) $this->sourceValueForBookingPo($bookingPo, 'payment_status'));
        $pmtDocNo = $this->sourceValueForBookingPo($bookingPo, 'pmt_doc_no');

        if (! $this->bookingPoHasPiReceived($bookingPo)) {
            return $this->bookingPoPiStatus($bookingPo);
        }

        if (! $this->isBlankValue($status) && ! in_array($this->normalizeStatus($status), ['pi_pending', 'waiting_for_po'], true)) {
            return $status;
        }

        return $this->isBlankValue($pmtDocNo) ? 'Pmt Pending' : 'Pmt Done';
    }

    /**
     * The PP quantity that is billed for a booking PO's own row: PP Qty, or zero
     * when the PP Qty Free column says the supplier/buyer provides it free.
     */
    protected function chargeablePpForBookingPo(BookingPo $bookingPo): float
    {
        return PpQty::chargeable(
            $this->sourceValueForBookingPo($bookingPo, 'pp_qty'),
            $this->sourceValueForBookingPo($bookingPo, 'pp_free'),
        );
    }

    protected function chargeablePpForRow(ExcelRow $row): float
    {
        return PpQty::chargeable(
            $this->sourceValueForRow($row, 'pp_qty'),
            $this->sourceValueForRow($row, 'pp_free'),
        );
    }

    /**
     * The PI Amount of one PRA line: THE WORKSPACE'S OWN PI Amount.
     *
     * The Workspace works the amount out (PI Rate x (Materials Ordered + billed
     * PP Qty), see ExcelFileController::recalculateFile) and stores it in the PI
     * Amount cell on every save. The PRA shows exactly that cell, so the two can
     * never disagree. Re-deriving it here from separately read rate / quantity /
     * PP cells gave a different figure whenever those reads picked a different
     * column than the Workspace did (Materials To Be Ordered instead of
     * Materials Ordered, a PP Qty not found), which is the mismatch this
     * replaces.
     *
     * Only when the cell holds nothing is the amount built from rate x quantity.
     */
    protected function piAmountWithPp(?float $sourceAmount, float $rate, ?float $qty, float $chargeablePp): float
    {
        if ($sourceAmount !== null) {
            return $sourceAmount;
        }

        return \App\Support\Money::floorPi($rate * (($qty ?? 0) + $chargeablePp));
    }

    /** Admin's default, read once: the pending list asks for it on every PO. */
    private ?int $defaultPiDecimals = null;

    /** Decimal places the Workspace keeps for this row's PI Amount. */
    protected function piDecimalsFor(?ExcelRow $row): int
    {
        return $row?->pi_decimals !== null
            ? (int) $row->pi_decimals
            : ($this->defaultPiDecimals ??= \App\Support\PaymentRequestSettings::piDecimals());
    }

    /**
     * Re-price one snapshot line for the PP Qty choice made on the PRA screen.
     *
     * Free: PI Amount = PI Rate x Booking Qty. Billed: PI Rate x (Booking Qty +
     * PP Qty). A line with no PP Qty, or no rate, is returned unchanged.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public function applyPpChoice(array $line, bool $free): array
    {
        $pp = (float) ($line['pp_qty_number'] ?? 0);
        $rate = (float) ($line['pi_rate'] ?? 0);

        if ($pp <= 0 || $rate <= 0) {
            return $line;
        }

        // Cut to the row's own decimals, exactly as the Workspace stores it.
        $amount = \App\Support\Money::floorTo(
            $rate * ((float) ($line['qty'] ?? 0) + ($free ? 0.0 : $pp)),
            (int) ($line['pi_decimals'] ?? 2),
        );
        $line['pp_free'] = $free;
        $line['pi_amount'] = $amount;

        return $line;
    }

    public function paymentSnapshot(BookingPo $bookingPo): array
    {
        $bookingPo->loadMissing(['excelFile.uploader', 'excelRow.cells.header', 'generatedBy']);

        $materialsOrdered = $this->numericValue(
            $this->sourceValueForBookingPo($bookingPo, 'materials_ordered')
            ?? $this->sourceValueForBookingPo($bookingPo, 'qty')
            ?? $bookingPo->qty
        );

        $piRate = $this->numericValue($this->sourceValueForBookingPo($bookingPo, 'pi_rate')) ?? 0.0;
        $sourcePiAmount = $this->numericValue($this->sourceValueForBookingPo($bookingPo, 'pi_amount'));
        $piAmount = $this->piAmountWithPp($sourcePiAmount, $piRate, $materialsOrdered, $this->chargeablePpForBookingPo($bookingPo));
        $budget = $this->numericValue($this->sourceValueForBookingPo($bookingPo, 'budget'));
        $sourceSavings = $this->numericValue($this->sourceValueForBookingPo($bookingPo, 'savings'));

        $paymentRequiredDate = $this->paymentRequiredDateForBookingPo($bookingPo);
        $contractShipment = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'contract_shipment'));
        $committedExMill = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'committed_ex_mill'));
        $pcdRequired = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'pcd_required'));
        $committedEtd = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'committed_etd'));
        $committedEta = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'committed_eta'));
        $paymentStatus = $this->bookingPoPaymentStatus($bookingPo);
        $piNumber = $this->sourceValueForBookingPo($bookingPo, 'pi_number');
        $comments = $this->sourceValueForBookingPo($bookingPo, 'comments')
            ?: $this->sourceValueForBookingPo($bookingPo, 'remarks')
            ?: $bookingPo->remarks;

        $shipmentMonth = $this->sourceValueForBookingPo($bookingPo, 'shipment_month');
        if ($this->isBlankValue($shipmentMonth)) {
            $shipmentMonth = $this->shipmentMonthFromDate($contractShipment ?? $committedExMill ?? $committedEtd);
        }

        // A generated PO can span several worksheet rows (multiple styles/lines)
        // that all share the same PO number, but only the primary row owns a
        // BookingPo record. Aggregate every sibling row that carries this same
        // PO number so PI Amount, Budget, Savings and Qty reflect the WHOLE PO
        // (matching the Booking Format total) instead of only the primary line.
        // Single-row bookings have no siblings, so their output is unchanged.
        // The style's own number first (e.g. 100247242MN). The wider 'style' group
        // also matches Contract Number columns (HAPLMACYS/SU27/09) and, reading
        // cells in sheet order, could return one of those instead of the style.
        $style = $this->sourceValueForBookingPo($bookingPo, 'style_name')
            ?: $this->sourceValueForBookingPo($bookingPo, 'style')
            ?: $bookingPo->style_name;
        $sapCode = $this->sourceValueForBookingPo($bookingPo, 'sap_code') ?: $bookingPo->supplier_article;
        $materialType = $this->sourceValueForBookingPo($bookingPo, 'material_type') ?: $bookingPo->item_type;
        $materialDescription = $this->sourceValueForBookingPo($bookingPo, 'material_description') ?: $bookingPo->description ?: $bookingPo->item_name;
        $salesContract = $this->sourceValueForBookingPo($bookingPo, 'sales_contract');

        foreach ($this->siblingSourceRows($bookingPo) as $siblingRow) {
            $rowMaterials = $this->numericValue(
                $this->sourceValueForRow($siblingRow, 'materials_ordered')
                ?? $this->sourceValueForRow($siblingRow, 'qty')
            );
            $rowRate = $this->numericValue($this->sourceValueForRow($siblingRow, 'pi_rate')) ?? 0.0;
            $rowPiAmount = $this->piAmountWithPp(
                $this->numericValue($this->sourceValueForRow($siblingRow, 'pi_amount')),
                $rowRate,
                $rowMaterials,
                $this->chargeablePpForRow($siblingRow),
            );
            $piAmount += $rowPiAmount;

            $rowBudget = $this->numericValue($this->sourceValueForRow($siblingRow, 'budget'));
            if ($rowBudget !== null) {
                $budget = ($budget ?? 0) + $rowBudget;
            }

            $rowSavings = $this->numericValue($this->sourceValueForRow($siblingRow, 'savings'));
            if ($rowSavings !== null) {
                $sourceSavings = ($sourceSavings ?? 0) + $rowSavings;
            }

            if ($rowMaterials !== null) {
                $materialsOrdered = ($materialsOrdered ?? 0) + $rowMaterials;
            }

            $piNumber = $this->joinDistinct([$piNumber, $this->sourceValueForRow($siblingRow, 'pi_number')]) ?: $piNumber;
            $style = $this->joinDistinct([$style, $this->sourceValueForRow($siblingRow, 'style_name') ?: $this->sourceValueForRow($siblingRow, 'style')]) ?: $style;
            $sapCode = $this->joinDistinct([$sapCode, $this->sourceValueForRow($siblingRow, 'sap_code')]) ?: $sapCode;
            $materialType = $this->joinDistinct([$materialType, $this->sourceValueForRow($siblingRow, 'material_type')]) ?: $materialType;
            $salesContract = $this->joinDistinct([$salesContract, $this->sourceValueForRow($siblingRow, 'sales_contract')]) ?: $salesContract;
            $materialDescription = $this->joinDistinct([$materialDescription, $this->sourceValueForRow($siblingRow, 'material_description')]) ?: $materialDescription;
        }

        $savings = $sourceSavings ?? ($budget !== null ? ($budget - $piAmount) : null);

        $snapshot = [
            'booking_po_id' => $bookingPo->id,
            'excel_file_id' => $bookingPo->excel_file_id,
            'excel_row_id' => $bookingPo->excel_row_id,
            'po_no' => $bookingPo->po_no,
            'supplier_name' => $this->sourceValueForBookingPo($bookingPo, 'vendor') ?: $bookingPo->vendor_name,
            'vendor_type' => $this->sourceValueForBookingPo($bookingPo, 'vendor_type'),
            'buyer_name' => $this->sourceValueForBookingPo($bookingPo, 'buyer') ?: $bookingPo->buyer_name,
            'season_name' => $this->sourceValueForBookingPo($bookingPo, 'season') ?: $bookingPo->season_name,
            'shipment_month' => $shipmentMonth,
            'style_name' => $style,
            'contract_shipment' => $this->formatDate($contractShipment),
            'final_status' => $this->sourceValueForBookingPo($bookingPo, 'final_status'),
            'material_type' => $materialType,
            'material_description' => $materialDescription,
            'sap_code' => $sapCode,
            'material_color' => $this->sourceValueForBookingPo($bookingPo, 'material_color') ?: $bookingPo->color,
            'size' => $this->sourceValueForBookingPo($bookingPo, 'size') ?: $bookingPo->size_width,
            'qty' => $materialsOrdered ?? $this->numericValue($bookingPo->qty),
            'pi_number' => $piNumber,
            'pi_status' => $this->bookingPoPiStatus($bookingPo),
            'sales_contract' => $salesContract,
            'pi_rate' => $piRate,
            'pi_amount' => $piAmount,
            'pp_qty_number' => PpQty::number($this->sourceValueForBookingPo($bookingPo, 'pp_qty')),
            'pp_free' => PpQty::isFree($this->sourceValueForBookingPo($bookingPo, 'pp_free')),
            'pi_decimals' => $this->piDecimalsFor($bookingPo->excelRow),
            'budget' => $budget,
            'savings' => $savings,
            'delivery_term' => $this->sourceValueForBookingPo($bookingPo, 'delivery_term'),
            'payment_term' => $this->sourceValueForBookingPo($bookingPo, 'payment_term'),
            'ship_mode' => $this->sourceValueForBookingPo($bookingPo, 'ship_mode'),
            'forwarder' => $this->sourceValueForBookingPo($bookingPo, 'forwarder'),
            'committed_ex_mill' => $this->formatDate($committedExMill),
            'committed_etd' => $this->formatDate($committedEtd),
            'committed_eta' => $this->formatDate($committedEta),
            'pcd_required' => $this->formatDate($pcdRequired),
            'payment_required_date' => $this->formatDate($paymentRequiredDate),
            'payment_status' => $paymentStatus,
            'payment_doc_no' => $this->sourceValueForBookingPo($bookingPo, 'pmt_doc_no'),
            'comments' => $comments,
            'remarks' => $comments,
            'generated_at' => optional($bookingPo->generated_at)->format('Y-m-d H:i:s'),
            'created_by_name' => optional($bookingPo->generatedBy)->name,
        ];

        $snapshot['eligible_for_payment_request'] = $this->isEligibleForPaymentRequestSnapshot($snapshot, $bookingPo);

        return $snapshot;
    }

    /**
     * The SAME PO, but one snapshot PER SOURCE WORKSHEET ROW instead of one
     * aggregated snapshot for the whole PO.
     *
     * WHY THIS EXISTS. paymentSnapshot() deliberately folds every sibling row of
     * a PO into a single record: it sums PI Amount / Budget / Qty and runs the
     * text columns through joinDistinct(). That is exactly right for the pending
     * PAYMENT LIST, which shows one line per PO. It is wrong for the PRA, which
     * is a document an approver signs line by line: there it produced one cell
     * reading "Fabric Interlining, Fabric Scrim, Fabric Scrim, ..." beside a
     * single fused amount, so no reader could tell which item cost what.
     *
     * Note the joined text also repeats itself, because joinDistinct() compares
     * each new value against the whole accumulated string rather than against
     * its parts. Splitting the rows removes the cause rather than patching that.
     *
     * NO AMOUNT IS INVENTED OR LOST. Each line carries the very component figure
     * that paymentSnapshot() adds into its total — the primary row's own amount,
     * then each sibling's — so the lines sum back to the aggregate to the cent.
     * Qty and Budget are split the same way.
     *
     * paymentSnapshot() itself is untouched, so the pending list keeps its
     * one-row-per-PO shape. A PO with no sibling rows returns that single
     * snapshot unchanged.
     */
    public function paymentSnapshotLines(BookingPo $bookingPo): array
    {
        $snapshot = $this->paymentSnapshot($bookingPo);
        $siblings = $this->siblingSourceRows($bookingPo);

        if ($siblings->isEmpty()) {
            return [$snapshot];
        }

        // The PI number of the primary row, used as each line's fallback. The
        // aggregate's pi_number may be a joined list, and copying that onto a
        // line would put the cramped cell straight back.
        $primaryPiNumber = $this->sourceValueForBookingPo($bookingPo, 'pi_number');

        $lines = [$this->paymentSnapshotLine($snapshot, $bookingPo, null, $primaryPiNumber)];

        foreach ($siblings as $siblingRow) {
            $lines[] = $this->paymentSnapshotLine($snapshot, $bookingPo, $siblingRow, $primaryPiNumber);
        }

        return $lines;
    }

    /**
     * One line of paymentSnapshotLines(): the PO-level snapshot with only the
     * per-row columns overridden. Passing $row = null builds the primary line,
     * which reads through the BookingPo so it keeps the model-column fallbacks
     * paymentSnapshot() uses.
     */
    protected function paymentSnapshotLine(array $base, BookingPo $bookingPo, ?ExcelRow $row, ?string $primaryPiNumber): array
    {
        $isPrimary = $row === null;

        $read = fn (string $group) => $isPrimary
            ? $this->sourceValueForBookingPo($bookingPo, $group)
            : $this->sourceValueForRow($row, $group);

        // Same precedence as paymentSnapshot(): source column first, then the
        // BookingPo column, and only on the primary line.
        $fallback = fn ($value) => $isPrimary ? $value : null;

        $qty = $this->numericValue($read('materials_ordered') ?? $read('qty') ?? $fallback($bookingPo->qty));
        $rate = $this->numericValue($read('pi_rate')) ?? 0.0;
        $amount = $this->piAmountWithPp(
            $this->numericValue($read('pi_amount')),
            $rate,
            $qty,
            PpQty::chargeable($read('pp_qty'), $read('pp_free')),
        );
        $budget = $this->numericValue($read('budget'));
        $savings = $this->numericValue($read('savings'))
            ?? ($budget !== null ? ($budget - $amount) : null);

        return array_replace($base, [
            'excel_row_id' => $isPrimary ? $bookingPo->excel_row_id : $row->id,
            'style_name' => $read('style_name') ?: $read('style') ?: $fallback($bookingPo->style_name),
            'sap_code' => $read('sap_code') ?: $fallback($bookingPo->supplier_article),
            'material_type' => $read('material_type') ?: $fallback($bookingPo->item_type),
            'material_description' => $read('material_description')
                ?: $fallback($bookingPo->description ?: $bookingPo->item_name),
            'material_color' => $read('material_color') ?: $fallback($bookingPo->color),
            'size' => $read('size') ?: $fallback($bookingPo->size_width),
            'qty' => $qty,
            'sales_contract' => $read('sales_contract') ?: ($base['sales_contract'] ?? null),
            'pi_rate' => $rate,
            'pi_amount' => $amount,
            'pp_qty_number' => PpQty::number($read('pp_qty')),
            'pp_free' => PpQty::isFree($read('pp_free')),
            'pi_decimals' => $isPrimary ? $base['pi_decimals'] : $this->piDecimalsFor($row),
            'budget' => $budget,
            'savings' => $savings,
            'pi_number' => $read('pi_number') ?: $primaryPiNumber,
        ]);
    }

    public function isEligibleForPaymentRequest(BookingPo $bookingPo): bool
    {
        return $this->isEligibleForPaymentRequestSnapshot($this->paymentSnapshot($bookingPo), $bookingPo);
    }

    public function notifyPiMissingForBookingPo(BookingPo $bookingPo, ?int $thresholdDays = null): int
    {
        $thresholdDays = $thresholdDays !== null ? max(1, $thresholdDays) : PiAlertSettings::days();

        $bookingPo->loadMissing(['excelFile.uploader', 'excelRow.cells.header', 'generatedBy']);

        $data = is_array($bookingPo->booking_data) ? $bookingPo->booking_data : [];
        $data['pi_alert_last_checked_at'] = now()->format('Y-m-d H:i:s');

        if ($this->bookingPoHasPiReceived($bookingPo)) {
            $data['pi_alert_resolved_at'] = $data['pi_alert_resolved_at'] ?? now()->format('Y-m-d H:i:s');
            $bookingPo->booking_data = $data;
            $bookingPo->save();

            return 0;
        }

        if (! $bookingPo->generated_at || $bookingPo->generated_at->gt(now()->subDays($thresholdDays))) {
            $bookingPo->booking_data = $data;
            $bookingPo->save();

            return 0;
        }

        if (! empty($data['pi_alert_sent_at'])) {
            $bookingPo->booking_data = $data;
            $bookingPo->save();

            return 0;
        }

        $recipients = $this->piAlertRecipientUsers($bookingPo);

        if ($recipients->isEmpty()) {
            $bookingPo->booking_data = $data;
            $bookingPo->save();

            return 0;
        }

        $snapshot = $this->paymentSnapshot($bookingPo);
        $daysOverdue = max(0, (int) $bookingPo->generated_at->diffInDays(now()));
        $notificationData = [
            'booking_po_id' => $bookingPo->id,
            'po_no' => $bookingPo->po_no,
            'generated_at' => optional($bookingPo->generated_at)->format('Y-m-d H:i:s'),
            'days_overdue' => $daysOverdue,
            'buyer' => $snapshot['buyer_name'] ?? null,
            'season' => $snapshot['season_name'] ?? null,
            'vendor' => $snapshot['supplier_name'] ?? null,
            'style' => $snapshot['style_name'] ?? null,
        ];

        $created = 0;
        foreach ($recipients as $user) {
            AppNotification::create([
                'user_id' => $user->id,
                'actor_id' => $bookingPo->generated_by,
                'excel_file_id' => $bookingPo->excel_file_id,
                'type' => 'pi_missing_alert',
                'title' => 'PI Missing Alert: ' . $bookingPo->po_no,
                'message' => 'PI has not been received yet for PO ' . $bookingPo->po_no . '. Please follow up.',
                'url' => $this->piMissingAlertUrl($user, $bookingPo),
                'data' => $notificationData,
            ]);

            $created++;
        }

        $this->sendPiMissingMail($recipients, $notificationData);

        $data['pi_alert_sent_at'] = now()->format('Y-m-d H:i:s');
        $data['pi_alert_sent_to'] = $recipients->pluck('id')->all();
        $bookingPo->booking_data = $data;
        $bookingPo->save();

        return $created;
    }

    /**
     * Resolve the users who should receive the PI missing alert, based on the
     * admin-configured department visibility setting. Falls back to the PO
     * creator and file uploader when no department is configured.
     *
     * @return Collection<int, User>
     */
    protected function piAlertRecipientUsers(BookingPo $bookingPo): Collection
    {
        $departments = PiAlertSettings::departments();

        if (! empty($departments)) {
            return User::whereHas('roles', function ($query) use ($departments) {
                    $query->whereIn('name', $departments);
                })
                ->get()
                ->unique('id')
                ->values();
        }

        $fallbackIds = collect([
                $bookingPo->generated_by,
                optional($bookingPo->excelFile)->uploaded_by,
            ])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($fallbackIds->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $fallbackIds)->get();
    }

    /**
     * Send the PI missing alert email when enabled by the admin.
     *
     * @param Collection<int, User> $recipients
     * @param array<string, mixed> $notificationData
     */
    protected function sendPiMissingMail(Collection $recipients, array $notificationData): void
    {
        if (! PiAlertSettings::mailEnabled()) {
            return;
        }

        if (PiAlertSettings::mailRecipientsMode() === 'specific') {
            $emails = PiAlertSettings::mailEmails();
        } else {
            $emails = $recipients
                ->pluck('email')
                ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
                ->unique()
                ->values()
                ->all();
        }

        if (empty($emails)) {
            return;
        }

        try {
            Mail::to($emails)->send(new PiMissingAlertMail($notificationData));
        } catch (\Throwable $e) {
            Log::error('PI missing alert mail failed: ' . $e->getMessage(), [
                'po_no' => $notificationData['po_no'] ?? null,
            ]);
        }
    }

    public function paymentRequiredDateForBookingPo(BookingPo $bookingPo): ?Carbon
    {
        $stored = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'payment_reqd_date'));
        if ($stored) {
            return $stored;
        }

        $committedExMill = $this->dateValue($this->sourceValueForBookingPo($bookingPo, 'committed_ex_mill'));

        return $committedExMill ? $committedExMill->copy()->subDays(7) : null;
    }

    public function numericValue($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);
        if ($this->isBlankValue($value)) {
            return null;
        }

        $isNegativeAccounting = preg_match('/^\(.*\)$/', $value) === 1;
        $value = str_replace(["\xC2\xA0", ',', ' ', '%', '(', ')'], '', $value);

        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $isNegativeAccounting ? -1 * $number : $number;
    }

    public function dateValue($value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy();
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if ($this->isBlankValue($value)) {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::create(1899, 12, 30)->addDays((int) $value);
            } catch (\Throwable $e) {
                return null;
            }
        }

        $value = trim((string) $value);

        if ($value === '' || $value === '-' || preg_match('/^[mdy\/-]+$/i', $value)) {
            return null;
        }

        $formats = [
            'Y-m-d', 'Y/m/d', 'd-m-Y', 'd/m/Y', 'm-d-Y', 'm/d/Y',
            'd-M-Y', 'd M Y', 'M d, Y', 'm/d/y', 'd/m/y', 'd.m.Y', 'Y.m.d',
        ];

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
                if ($date !== false) {
                    return $date;
                }
            } catch (\Throwable $e) {
                // Try the next format.
            }
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function shipmentMonthFromDate(?Carbon $date): ?string
    {
        return $date ? $date->format('M') : null;
    }

    public function formatDate(?Carbon $date): ?string
    {
        return $date ? $date->format('Y-m-d') : null;
    }

    public function normalize($value): string
    {
        $value = strtolower(trim((string) $value));
        $value = str_replace(['&', '+'], ' and ', $value);
        $value = str_replace(["'", '’'], '', $value);
        $value = preg_replace('/[^a-z0-9]+/', '_', $value);
        $value = preg_replace('/_+/', '_', $value);

        return trim($value, '_');
    }

    protected function isEligibleForPaymentRequestSnapshot(array $snapshot, BookingPo $bookingPo): bool
    {
        $status = $this->normalizeStatus($snapshot['payment_status'] ?? '');

        if (! $this->hasRealPoNumber($snapshot['po_no'] ?? $bookingPo->po_no)) {
            return false;
        }

        if ($this->isBlankValue($snapshot['pi_number'] ?? null) || $this->normalizeStatus($snapshot['pi_status'] ?? '') !== 'pi_received') {
            return false;
        }

        if (! $this->isBlankValue($snapshot['payment_doc_no'] ?? null)) {
            return false;
        }

        return ! in_array($status, ['pmt_done', 'paid', 'payment_done', 'done', 'completed', 'complete'], true);
    }

    /**
     * Every worksheet line belonging to this PO: the BookingPo's own primary row
     * plus the sibling rows that share its PO number, ordered as they appear in
     * the sheet.
     *
     * One PO number routinely covers several styles/materials, but only the
     * primary line owns a BookingPo record — so callers that need to present or
     * receive against "all items under this PO" (Store's Material Receiving)
     * must work from ExcelRow, not from booking_pos. Item-level values are then
     * read per row via sourceValueForRow().
     *
     * @return Collection<int, ExcelRow>
     */
    public function itemRowsForBookingPo(BookingPo $bookingPo): Collection
    {
        $bookingPo->loadMissing('excelRow.cells.header');

        $rows = collect();

        if ($bookingPo->excelRow) {
            $rows->push($bookingPo->excelRow);
        }

        return $rows->merge($this->siblingSourceRows($bookingPo))
            ->unique('id')
            ->sortBy('row_number')
            ->values();
    }

    /**
     * Every worksheet line under every PO belonging to one buyer, each tagged
     * with the PO it came from.
     *
     * Deliberately a composition of the two methods above rather than a query of
     * its own: bookingPosForGroupValue() already knows how to find a buyer's
     * bookings and itemRowsForBookingPo() already knows how to expand one into
     * its lines. Asking the rows first and mapping them back to POs would mean
     * resolving each row's owner in reverse, which is the hard direction — this
     * way every row arrives already knowing its booking.
     *
     * Deduplicated on the row, keeping the first PO that claims it: two bookings
     * sharing a PO number would otherwise offer the same line twice, and one
     * line can only be issued against one booking.
     *
     * @return Collection<int, array{row: ExcelRow, po: BookingPo}>
     */
    public function itemRowsForBuyer(string $buyer, int $limit = 500): Collection
    {
        $buyer = trim($buyer);

        if ($buyer === '') {
            return collect();
        }

        $out = collect();
        $seen = [];

        foreach ($this->bookingPosForGroupValue('buyer', $buyer, $limit) as $po) {
            foreach ($this->itemRowsForBookingPo($po) as $row) {
                if (isset($seen[$row->id])) {
                    continue;
                }

                $seen[$row->id] = true;
                $out->push(['row' => $row, 'po' => $po]);

                if ($out->count() >= $limit) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /**
     * Worksheet (BOM) rows whose cell for $group holds exactly $value.
     *
     * The generic form of what siblingSourceRows() does for a PO number: resolve
     * the group's header aliases, find the cells carrying the value, return
     * their rows with cells eager-loaded so callers can read further fields via
     * sourceValueForRow() without an N+1.
     *
     * Used by Store's Independent Receiving to offer the material names,
     * colours and sizes a style already has on its BOM, instead of asking the
     * user to retype them from memory.
     *
     * @return Collection<int, ExcelRow>
     */
    public function rowsMatchingGroupValue(string $group, string $value, int $limit = 500): Collection
    {
        $value = trim($value);

        if ($value === '') {
            return collect();
        }

        $headerIds = $this->headerIdsForGroup($group);

        if ($headerIds->isEmpty()) {
            return collect();
        }

        $rowIds = ExcelCell::query()
            ->whereIn('header_id', $headerIds->all())
            ->whereRaw('TRIM(value) = ?', [$value])
            ->limit($limit)
            ->pluck('row_id')
            ->unique()
            ->values();

        if ($rowIds->isEmpty()) {
            return collect();
        }

        // Scoped on the ROW's own file, not through a PO. These rows are raw BOM
        // lines — Independent Receiving reads them to suggest the materials a
        // style already carries, and a line has a buyer whether or not a PO was
        // ever generated from it. Going via booking_pos here would leak exactly
        // the lines that have no PO yet.
        return ExcelRow::query()
            ->whereIn('id', $rowIds->all())
            ->tap(fn ($query) => $this->applyBuyerScope($query))
            ->with('cells.header')
            ->orderBy('row_number')
            ->get();
    }

    /**
     * All worksheet rows that share this BookingPo's PO number, excluding the
     * BookingPo's own primary row. These are the extra booking lines (other
     * styles/materials) that were merged into the same PO at generation time
     * but never received their own BookingPo record. Returns an empty
     * collection for single-row bookings or a not-yet-generated PO number.
     */
    protected function siblingSourceRows(BookingPo $bookingPo): Collection
    {
        $bookingPo->loadMissing('excelRow');
        $primaryRowId = $bookingPo->excel_row_id;
        $poNo = trim((string) $bookingPo->po_no);

        if ($poNo === '' || ! $this->hasRealPoNumber($poNo) || ! $bookingPo->excel_file_id) {
            return collect();
        }

        $headerIds = $this->poNumberHeaderIds();
        if ($headerIds->isEmpty()) {
            return collect();
        }

        $rowIds = ExcelCell::query()
            ->whereIn('header_id', $headerIds->all())
            ->whereRaw('TRIM(value) = ?', [$poNo])
            ->pluck('row_id')
            ->reject(fn ($id) => (int) $id === (int) $primaryRowId)
            ->unique()
            ->values();

        if ($rowIds->isEmpty()) {
            return collect();
        }

        return ExcelRow::query()
            ->whereIn('id', $rowIds->all())
            ->where('excel_file_id', $bookingPo->excel_file_id)
            ->with('cells.header')
            ->orderBy('row_number')
            ->get();
    }

    /**
     * Header ids whose key/name matches a PO-number alias, resolved once per
     * request. Used to locate every worksheet row carrying a given PO number.
     */
    protected function poNumberHeaderIds(): Collection
    {
        return $this->poNumberHeaderIdsCache ??= $this->headerIdsForGroup('po_no');
    }

    /**
     * Header ids whose key/name matches any alias of the given group, resolved
     * once per request per group.
     */
    protected function headerIdsForGroup(string $group): Collection
    {
        if (isset($this->headerIdsByGroup[$group])) {
            return $this->headerIdsByGroup[$group];
        }

        $aliases = collect($this->headerAliases($group))
            ->map(fn ($alias) => $this->normalize($alias))
            ->filter()
            ->unique();

        if ($aliases->isEmpty()) {
            return $this->headerIdsByGroup[$group] = collect();
        }

        return $this->headerIdsByGroup[$group] = ExcelHeader::query()
            ->get(['id', 'header_key', 'header_name'])
            ->filter(fn ($header) => $aliases->contains($this->normalize($header->header_key))
                || $aliases->contains($this->normalize($header->header_name)))
            ->pluck('id')
            ->values();
    }

    /**
     * The browsable list of values behind one search field, newest first, so
     * Store can open the dropdown and pick rather than having to already know a
     * number.
     *
     * Returns values, not POs. A PO carries several material lines and each line
     * has its own SAP code / PI number / invoice number, so "every SAP Code"
     * genuinely means every distinct cell value — listing one per PO would hide
     * most of them. Each entry keeps the PO that owns it, which is what actually
     * gets selected.
     *
     * $limit caps the PO-facing result, not the scan: the cell query is widened
     * because several rows of one PO collapse into far fewer distinct values.
     *
     * @return Collection<int, array{value: string, po: BookingPo}>
     */
    public function browseOptionsForGroup(string $group, int $limit = 200): Collection
    {
        // PO number is a booking_pos column, so it needs none of the cell
        // mapping below.
        if ($group === 'po_no') {
            $query = BookingPo::query();

            $this->applyBuyerScope($query);

            return $query
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->map(fn (BookingPo $po) => ['value' => (string) $po->po_no, 'po' => $po])
                ->values();
        }

        $headerIds = $this->searchHeaderIds($group);

        // A group with no BOM column of its own can still be browsable through
        // the booking_pos column that carries the same value.
        if ($headerIds->isEmpty()) {
            return $this->columnBrowseOptions($group, $limit);
        }

        $cells = ExcelCell::query()
            ->whereIn('header_id', $headerIds->all())
            ->whereRaw("TRIM(COALESCE(value, '')) <> ''")
            ->orderByDesc('row_id')
            ->limit($limit * 5)
            ->get(['row_id', 'value']);

        if ($cells->isEmpty()) {
            return $this->columnBrowseOptions($group, $limit);
        }

        $rowIds = $cells->pluck('row_id')->unique()->values();

        // Same two routes back to a PO that bookingPosMatching() uses: the row is
        // a PO's own primary row, or it is a sibling line carrying that PO's
        // number. Resolved in bulk rather than per row.
        //
        // The buyer scope rides on these two lookups rather than on the $cells
        // query above, and that is deliberate: a cell whose PO resolves to
        // nothing is already dropped by the map() below as "not yet receivable".
        // Scoping the PO lookup therefore removes another buyer's values through
        // the path that already exists, instead of adding a second filter that
        // could disagree with it.
        $poByRow = BookingPo::query()
            ->whereIn('excel_row_id', $rowIds->all())
            ->tap(fn ($query) => $this->applyBuyerScope($query))
            ->get()
            ->keyBy('excel_row_id');

        $poNoByRow = ExcelCell::query()
            ->whereIn('row_id', $rowIds->all())
            ->whereIn('header_id', $this->poNumberHeaderIds()->all())
            ->get(['row_id', 'value'])
            ->mapWithKeys(fn ($cell) => [$cell->row_id => trim((string) $cell->value)])
            ->filter(fn ($poNo) => $poNo !== '');

        $poByNo = $poNoByRow->isEmpty() ? collect() : BookingPo::query()
            ->whereIn('po_no', $poNoByRow->values()->unique()->all())
            ->tap(fn ($query) => $this->applyBuyerScope($query))
            ->get()
            ->keyBy('po_no');

        return $cells
            ->map(function ($cell) use ($poByRow, $poNoByRow, $poByNo) {
                $po = $poByRow->get($cell->row_id)
                    ?? $poByNo->get($poNoByRow->get($cell->row_id));

                // A value whose row belongs to no generated PO is not yet
                // receivable, so it is left out rather than shown as unselectable.
                return $po ? ['value' => trim((string) $cell->value), 'po' => $po] : null;
            })
            ->filter()
            // A PO whose BOM cell for this group is blank still carries the
            // value on its own column, so both routes are offered.
            ->concat($this->columnBrowseOptions($group, $limit))
            // The same value under two different POs stays as two entries — they
            // are genuinely different choices.
            ->unique(fn (array $option) => mb_strtolower($option['value']).'|'.$option['po']->id)
            ->take($limit)
            ->values();
    }

    /**
     * Browse options taken from the booking_pos column behind a group, for the
     * two cases the BOM cells cannot cover: the workbook has no column of that
     * name at all (Material Name, Art. No), or a particular PO's cell is blank.
     *
     * Reads the same column fallbackValueFromBookingPo() reads, so a search
     * looks at exactly the value the picker displays.
     *
     * @return Collection<int, array{value: string, po: BookingPo}>
     */
    protected function columnBrowseOptions(string $group, int $limit): Collection
    {
        $column = $this->searchColumnForGroup($group);

        if ($column === null) {
            return collect();
        }

        // $column comes from the fixed map below, never from request input.
        // Scoped like the cell route it stands in for — this is the fallback
        // that fires when a workbook has no column of that name, so leaving it
        // open would quietly re-admit every buyer through the back door.
        return BookingPo::query()
            ->whereRaw("TRIM(COALESCE({$column}, '')) <> ''")
            ->tap(fn ($query) => $this->applyBuyerScope($query))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (BookingPo $po) => ['value' => trim((string) $po->{$column}), 'po' => $po])
            ->values();
    }

    /**
     * The booking_pos column carrying the same value as a search group, or null
     * when the group lives only in the BOM cells (PI number, invoice number).
     *
     * Deliberately the same mapping as fallbackValueFromBookingPo(): what a
     * search matches on must be what the screen shows for that field.
     */
    protected function searchColumnForGroup(string $group): ?string
    {
        return match ($group) {
            'po_no' => 'po_no',
            'buyer' => 'buyer_name',
            'season' => 'season_name',
            'vendor' => 'vendor_name',
            // No column entry for 'style' on purpose. booking_pos.style_name was
            // filled at PO-generation time through the 'style' group, so on some
            // POs it holds the contract number rather than a style name
            // (LAXR260001 → "ICN-2026-1020"). Matching it would put those
            // numbers back into the Style Number results, which is exactly the
            // overlap with PO Number that the search is meant to avoid. The
            // Style Name cells cover 613 of 614 rows on their own.
            'material_type' => 'item_type',
            'material_name' => 'item_name',
            'material_description' => 'description',
            // One column serves both handles: the workbooks carry no separate
            // Art. No column, so today the two search the same value.
            'sap_code', 'art_no' => 'supplier_article',
            'material_color', 'gmts_color' => 'color',
            'size' => 'size_width',
            default => null,
        };
    }

    /**
     * Header ids a search scans for a group — its own aliases, plus a documented
     * stand-in where the workbooks carry no column of that name.
     *
     * Kept separate from headerIdsForGroup() so widening a *search* never
     * changes which cell the picker, the ledger or an export reads for that
     * field.
     */
    protected function searchHeaderIds(string $group): Collection
    {
        $ids = $this->headerIdsForGroup($group);

        // No "Material Name" column exists in the current workbooks. Material
        // Type is the column Store reads as the material's name, and is what
        // booking_pos.item_name is filled from.
        if ($group === 'material_name') {
            $ids = $ids->merge($this->headerIdsForGroup('material_type'))->unique()->values();
        }

        // A Style Number search looks at the style columns only. The 'style'
        // group also reads Initial Contract Number / Sales Contract as a
        // display fallback, and those numbers now have their own PO Number
        // search — two options returning the same rows would only confuse.
        if ($group === 'style') {
            $ids = $this->headerIdsForGroup('style_name');
        }

        return $ids;
    }

    /**
     * Step 1 of the two-step picker: the distinct values behind one search
     * field, each with how many bookings sit under it.
     *
     * Built on browseOptionsForGroup(), which already resolves any group to
     * value/PO pairs through the header aliases and the booking_pos column
     * fallback. Collapsing those pairs by value is the whole of step 1, so a
     * group added to headerAliases() becomes browsable in both steps with no
     * code here — that is the point of routing both steps through one primitive.
     *
     * Case-insensitive collapse: "Hugo Boss" and "HUGO BOSS" are one season's
     * worth of bookings, not two entries in a list meant to be scanned.
     *
     * @return Collection<int, array{value: string, count: int}>
     */
    public function distinctValuesForGroup(string $group, int $limit = 500): Collection
    {
        return $this->browseOptionsForGroup($group, $limit)
            ->groupBy(fn (array $option) => mb_strtolower(trim($option['value'])))
            ->map(fn (Collection $sharing) => [
                // The first spelling seen wins the label; the count is of
                // distinct bookings, so one PO carrying the value on several of
                // its lines still counts once.
                'value' => trim($sharing->first()['value']),
                'count' => $sharing->pluck('po.id')->unique()->count(),
            ])
            ->sortBy('value', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Step 2: every booking sitting under one exact value of that field.
     *
     * Exact, not LIKE — the value came from the step 1 list, so a partial match
     * here would fold neighbouring values ("Black" pulling in "Black Melange")
     * into a list the user believes is one value's worth of bookings.
     *
     * @return Collection<int, BookingPo>
     */
    public function bookingPosForGroupValue(string $group, string $value, int $limit = 500): Collection
    {
        $needle = mb_strtolower(trim($value));

        if ($needle === '') {
            return collect();
        }

        return $this->browseOptionsForGroup($group, $limit)
            ->filter(fn (array $option) => mb_strtolower(trim($option['value'])) === $needle)
            ->pluck('po')
            ->unique('id')
            ->values();
    }

    /**
     * Booking POs reachable by a partial, case-insensitive search on one field.
     *
     * Store knows a delivery by different handles depending on the paperwork in
     * front of them — the PO number, the vendor's PI number, or the SAP code of
     * the material. All three resolve to the same booking record here.
     *
     * PO number is a booking_pos column, so it matches directly. SAP code and PI
     * number live in the BOM cells, so the match runs over ExcelCell and is then
     * mapped back to the owning PO — either because the matched row IS a PO's
     * primary row, or because it carries that PO's number (a sibling line).
     *
     * A value may legitimately reach more than one PO (one SAP code can appear
     * under several POs), so this returns a list and the caller decides.
     *
     * @return Collection<int, BookingPo>
     */
    public function bookingPosMatching(string $group, string $term, int $limit = 50): Collection
    {
        $term = trim($term);

        if ($term === '') {
            return collect();
        }

        $like = '%'.mb_strtolower($term).'%';

        if ($group === 'po_no') {
            $query = BookingPo::query()->whereRaw('LOWER(po_no) LIKE ?', [$like]);

            $this->applyBuyerScope($query);

            return $query->orderByDesc('id')->limit($limit)->get();
        }

        $headerIds = $this->searchHeaderIds($group);

        $rowIds = $headerIds->isEmpty() ? collect() : ExcelCell::query()
            ->whereIn('header_id', $headerIds->all())
            ->whereRaw('LOWER(TRIM(value)) LIKE ?', [$like])
            ->pluck('row_id')
            ->unique()
            ->values();

        // PO numbers carried by the matched rows — this is what links a sibling
        // line back to the PO that owns it.
        $poNos = $rowIds->isEmpty() ? collect() : ExcelCell::query()
            ->whereIn('row_id', $rowIds->all())
            ->whereIn('header_id', $this->poNumberHeaderIds()->all())
            ->pluck('value')
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->unique()
            ->values();

        $query = BookingPo::query();
        $matched = false;

        // The three match routes are ORed together INSIDE one group. They used
        // to sit bare on the query, which was equivalent while they were the
        // only conditions on it — but the buyer scope is ANDed on below, and
        // `scope AND a OR b OR c` parses as `(scope AND a) OR b OR c`, which
        // would hand back other buyers' POs through the second and third route.
        $query->where(function ($match) use ($rowIds, $poNos, $group, $like, &$matched) {
            if ($rowIds->isNotEmpty()) {
                $match->whereIn('excel_row_id', $rowIds->all());
                $matched = true;
            }

            if ($poNos->isNotEmpty()) {
                $matched
                    ? $match->orWhereIn('po_no', $poNos->all())
                    : $match->whereIn('po_no', $poNos->all());
                $matched = true;
            }

            // Several groups also have a dedicated booking_pos column (SAP code,
            // buyer, season, style, material name…), so a PO still matches when its
            // BOM cell is blank — or when the workbook has no such column at all.
            // $column is from a fixed map, never from request input.
            if ($column = $this->searchColumnForGroup($group)) {
                $matched
                    ? $match->orWhereRaw("LOWER({$column}) LIKE ?", [$like])
                    : $match->whereRaw("LOWER({$column}) LIKE ?", [$like]);
                $matched = true;
            }
        });

        if (! $matched) {
            return collect();
        }

        $this->applyBuyerScope($query);

        return $query->orderByDesc('id')->limit($limit)->get();
    }

    /**
     * Comma-join distinct, non-blank values (case-insensitive). Returns null
     * when nothing is left, so callers can fall back to the original value.
     */
    protected function joinDistinct(array $values): ?string
    {
        $joined = collect($values)
            ->map(fn ($value) => trim((string) $value))
            ->reject(fn ($value) => $value === '')
            ->unique(fn ($value) => mb_strtolower($value))
            ->values();

        return $joined->isEmpty() ? null : $joined->implode(', ');
    }

    protected function fallbackValueFromBookingPo(BookingPo $bookingPo, string $group): ?string
    {
        return match ($group) {
            'po_no' => $bookingPo->po_no,
            'buyer' => $bookingPo->buyer_name,
            'season' => $bookingPo->season_name,
            'vendor' => $bookingPo->vendor_name,
            'style' => $bookingPo->style_name,
            'material_type' => $bookingPo->item_type,
            'material_description', 'item' => $bookingPo->description ?: $bookingPo->item_name,
            'material_name' => $bookingPo->item_name ?: $bookingPo->description,
            'sap_code' => $bookingPo->supplier_article,
            'art_no' => $bookingPo->supplier_article,
            // No dedicated GMTS-colour column on booking_pos — the material
            // colour is the closest available value.
            'material_color', 'color', 'gmts_color' => $bookingPo->color,
            'size' => $bookingPo->size_width,
            'uom' => $bookingPo->uom,
            'qty', 'materials_ordered' => $bookingPo->qty !== null ? (string) $bookingPo->qty : null,
            'remarks' => $bookingPo->remarks,
            default => null,
        };
    }

    protected function piMissingAlertUrl(User $user, BookingPo $bookingPo): string
    {
        if ($user->hasRole('supply_chain')) {
            return route('supply_chain.bookings.show', $bookingPo);
        }

        if ($user->hasRole('merchant') && $bookingPo->excel_file_id) {
            return route('uploaded-files.show', $bookingPo->excel_file_id);
        }

        return route('dashboard');
    }

    protected function hasRealPoNumber($value): bool
    {
        if ($this->isBlankValue($value)) {
            return false;
        }

        return ! in_array($this->normalizeStatus($value), [
            'na', 'n_a', 'none', 'nil', 'no', 'not_available', 'pending', 'po_pending',
            'waiting_for_po', 'wait_for_po', 'blank', 'empty', '0', '-', '--', '.',
        ], true);
    }

    /**
     * "No" and "0" mean "nothing entered" in most columns, but in PP Qty Free they
     * are the answer that bills the PP Qty. Reading them as blank showed a billed
     * line as Free on the PRA.
     */
    protected function isBlankForGroup(string $group, $value): bool
    {
        return $group === 'pp_free' ? trim((string) $value) === '' : $this->isBlankValue($value);
    }

    protected function isBlankValue($value): bool
    {
        if ($value === null) {
            return true;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return true;
        }

        $normalized = $this->normalizeStatus($value);

        if ($normalized === '') {
            return true;
        }

        return in_array($normalized, [
            'na', 'n_a', 'n/a', 'none', 'nil', 'no', 'not_available', 'blank', 'empty',
            '0', '-', '--', '.', 'mm/dd/yyyy', 'dd/mm/yyyy', 'yyyy_mm_dd', 'yyyy-mm-dd',
        ], true);
    }

    protected function normalizeStatus($value): string
    {
        return $this->normalize($value);
    }

    protected function fallbackMatch(string $group, string $header): bool
    {
        return match ($group) {
            'buyer' => str_contains($header, 'buyer') && ! str_contains($header, 'liability') && ! str_contains($header, 'value'),
            'season' => str_contains($header, 'season'),
            'mother_style' => str_contains($header, 'mother_style') || str_contains($header, 'parent_style'),
            'division' => $header === 'division' || $header === 'product_group',
            'vendor' => str_contains($header, 'vendor') || str_contains($header, 'supplier'),
            'style' => str_contains($header, 'style') || str_contains($header, 'contract_number') || str_contains($header, 'sales_contract'),
            'shipment_month' => str_contains($header, 'shipment_month') || str_contains($header, 'ship_month'),
            'vendor_type' => str_contains($header, 'vendor_type') || str_contains($header, 'supplier_type'),
            'final_status' => str_contains($header, 'final_status'),
            'material_type' => str_contains($header, 'material_type') || str_contains($header, 'item_type'),
            'material_description' => str_contains($header, 'material_description') || $header === 'description' || str_contains($header, 'description'),
            'sap_code' => str_contains($header, 'sap_code'),
            'material_name' => str_contains($header, 'material_name') || str_contains($header, 'item_name'),
            'art_no' => str_contains($header, 'art_no') || str_contains($header, 'article_no') || str_contains($header, 'artical_no') || str_contains($header, 'supplier_article'),
            // Garment colour only — must not swallow a plain "Material Color" header.
            'gmts_color' => str_contains($header, 'gmts_color') || str_contains($header, 'gmts_colour') || str_contains($header, 'garments_color') || str_contains($header, 'garment_color'),
            'material_color' => str_contains($header, 'material_color') || str_contains($header, 'gmts_color') || str_contains($header, 'color') || str_contains($header, 'colour'),
            'size' => (str_contains($header, 'size') || str_contains($header, 'gmts_size')) && ! str_contains($header, 'width') && ! str_contains($header, 'size_width'),
            'uom' => $header === 'uom' || $header === 'unit' || str_contains($header, 'unit_of_measure'),
            'materials_ordered' => str_contains($header, 'materials_ordered') || str_contains($header, 'material_ordered') || str_contains($header, 'materials_to_be_ordered'),
            'qty' => str_contains($header, 'qty') || str_contains($header, 'quantity'),
            'pi_number' => str_contains($header, 'pi_number') || str_contains($header, 'vendor_pi_number'),
            'pi_status' => str_contains($header, 'pi_status'),
            'pi_rate' => str_contains($header, 'pi_rate') || str_contains($header, 'invoiced_rate_scm') || $header === 'invoiced_rate',
            'pi_amount' => str_contains($header, 'pi_amount'),
            'sales_contract' => str_contains($header, 'sales_contract'),
            'payment_reqd_date' => str_contains($header, 'payment_reqd_date') || str_contains($header, 'payment_required_date') || str_contains($header, 'payment_due_date'),
            'pcd_required' => str_contains($header, 'pcd_required') || str_contains($header, 'pcd_req') || str_contains($header, 'pcd_date'),
            'payment_status' => str_contains($header, 'payment_status'),
            'pmt_doc_no' => str_contains($header, 'pmt_doc_no') || str_contains($header, 'payment_doc_no') || str_contains($header, 'payment_reference_number') || str_contains($header, 'payment_ref_no'),
            'delivery_term' => str_contains($header, 'delivery_term'),
            'payment_term' => str_contains($header, 'payment_term'),
            'ship_mode' => str_contains($header, 'ship_mode'),
            'forwarder' => str_contains($header, 'forwarder'),
            'contract_shipment' => str_contains($header, 'contract_shipment') || str_contains($header, 'shipment_date'),
            'committed_etd' => str_contains($header, 'committed_etd') || str_contains($header, 'commited_etd'),
            'committed_eta' => str_contains($header, 'committed_eta'),
            'committed_ex_mill' => str_contains($header, 'committed_ex_mill') || str_contains($header, 'committed_x_fty') || str_contains($header, 'committed_ex_fty') || str_contains($header, 'committed_exmill'),
            'budget' => str_contains($header, 'budget') || str_contains($header, 'buget'),
            'savings' => str_contains($header, 'saving'),
            'comments' => $header === 'comments' || str_contains($header, 'comments'),
            'remarks' => str_contains($header, 'remarks') || str_contains($header, 'comments'),
            default => false,
        };
    }

    protected function headerAliases(string $group): array
    {
        return match ($group) {
            'po_no' => ['material_po_number', 'material_po_no', 'material_purchase_order_number', 'material_purchase_order_no', 'PO Number'],
            // The buyer's order/contract PO (4800093964, ICN-2026-1020) — a
            // SEPARATE identifier from po_no above, which carries the
            // system-generated material PO (HB26FA0004) mirrored onto
            // booking_pos.po_no. The two never share a value.
            //
            // GMNTS PO Number (Store-owned) and Initial Contract Number
            // (Merchant-owned) are listed together because they are the same
            // number kept in two departments' columns: across the current data
            // all 614 rows hold identical values in both, with no exception.
            //
            // The Merchant-owned "Garments PO" column (12458787) is a third,
            // different number and is NOT part of this group. It is no longer
            // offered as a search handle — it was filled on 4 of 614 rows, so it
            // found almost nothing while reading as a duplicate of this option.
            // The column and its data are untouched.
            'contract_po' => ['gmnts_po_number', 'gmts_po_number', 'gmt_po_number', 'initial_contract_number', 'contract_number', 'po_number', 'GMNTS PO Number', 'Initial Contract Number', 'PO Number'],
            'buyer' => ['buyer_name', 'buyer', 'Buyer Name'],
            'season' => ['season_name', 'season', 'Season Name'],
            // The style family a style belongs to, when the buyer's sheet states it
            // in its own column. Optional: BomTableSync falls back to the style code.
            'mother_style' => ['mother_style', 'mother_style_no', 'mother_style_name', 'parent_style', 'main_style', 'Mother Style'],
            // Product group / division of the style (Denim, Outerwear...), kept on the mother style.
            'division' => ['division', 'product_group', 'product_division', 'Division', 'Product Group'],
            'vendor' => ['vendor_name', 'supplier_name', 'supplier', 'vendor', 'Vendor Name'],
            'style' => ['style_name', 'style_no', 'style_order', 'order_style_no', 'order_style', 'initial_contract_number', 'contract_number', 'sales_contract', 'Style Name'],
            // The style's own name/number, without the contract-number columns
            // the 'style' group falls back to when a sheet carries no style
            // column. Used by searching only, so a Style Number search cannot
            // return the same rows the PO Number search already covers.
            'style_name' => ['style_name', 'style_no', 'style_order', 'order_style_no', 'order_style', 'Style Name'],
            'shipment_month' => ['shipment_month', 'shipment_mth', 'ship_month', 'Shipment Month'],
            'vendor_type' => ['vendor_type', 'supplier_type', 'Vendor Type', 'Supplier Type'],
            'final_status' => ['final_status', 'Final Status'],
            'material_type' => ['material_type', 'item_type', 'material_category', 'Material Type', 'Item Type'],
            'item' => ['material_type', 'item_name', 'item', 'material_description', 'description'],
            'material_description' => ['material_description', 'description', 'Material Description', 'Description'],
            'material_name' => ['material_name', 'item_name', 'material', 'Material Name', 'Item Name'],
            'sap_code' => ['sap_code', 'supplier_article', 'SAP Code'],
            'material_color' => ['material_color', 'gmts_color_name', 'gmts_colour_name', 'color', 'colour', 'Material Color'],
            // Garment (GMTS) colour, kept separate from the material's own colour —
            // the Receiving sheet carries both columns side by side.
            'gmts_color' => ['gmts_color_name', 'gmts_colour_name', 'gmts_color', 'gmts_colour', 'garments_color', 'garments_colour', 'garment_color', 'GMTS Color Name', 'Garments Color'],
            'art_no' => ['art_no', 'article_no', 'artical_no', 'art_number', 'article_number', 'supplier_article', 'supplier_article_no', 'Art. No', 'Art No', 'Article No'],
            'size' => ['size', 'item_size', 'material_size', 'gmts_size', 'Size', 'Item Size', 'Material Size'],
            // No UOM column exists in the current workbooks — these aliases are
            // here so a future file that carries one resolves per row; until
            // then it falls back to the booking_pos.uom column.
            'uom' => ['uom', 'unit', 'unit_of_measure', 'unit_of_measurement', 'UOM', 'Unit'],
            'qty' => ['materials_to_be_ordered', 'material_to_be_ordered', 'materials_ordered', 'material_ordered', 'materials_to_be_order', 'booking_qty', 'booking_quantity', 'qty'],
            'materials_ordered' => ['materials_ordered', 'material_ordered', 'materials_to_be_ordered', 'material_to_be_ordered', 'materials_order_qty', 'material_order_qty', 'Materials Ordered'],
            'pi_number' => ['material_pi_number', 'pi_number', 'vendor_pi_number', 'Material PI Number', 'PI Number', 'Vendor PI Number'],
            // Both departments' invoice columns are searched: Store knows a
            // delivery by whichever invoice number reached it, and SCM and
            // Commercial each record their own on the same BOM line.
            'invoice_no' => ['invoice_number_scm', 'invoice_number_commercial', 'invoice_number', 'invoice_no', 'Invoice Number(SCM)', 'Invoice Number(Commercial)', 'Invoice Number', 'Invoice No'],
            'pi_status' => ['pi_status', 'PI Status'],
            'pi_rate' => ['pi_rate', 'invoiced_rate_scm', 'invoiced_rate', 'PI Rate', 'Invoiced Rate(SCM)', 'Invoiced Rate'],
            'pi_amount' => ['pi_amount', 'PI Amount'],
            // The buyer's sales contract number printed on the PRA. A dedicated
            // Sales Contract column wins; the Initial / plain Contract Number
            // columns are the fallback, in that order.
            'sales_contract' => ['sales_contract', 'sales_contract_no', 'sales_contract_number', 'buyer_sales_contract', 'sales_contract_no_', 'Sales Contract', 'Sales Contract No', 'Sales Contract Number', 'Buyer Sales Contract', 'initial_contract_number', 'contract_number', 'Initial Contract Number', 'Contract Number'],
            // PP (pre-production) quantity and the Yes/No column that marks it free.
            'pp_qty' => ['pp_qty', 'p_p_qty', 'pp_quantity', 'p_p_quantity', 'PP Qty', 'P/P Qty'],
            'pp_free' => ['pp_qty_free', 'pp_free', 'free_pp_qty', 'PP Qty Free', 'PP Free'],
            'payment_reqd_date' => ['payment_reqd_date', 'payment_req_d_date', 'payment_required_date', 'payment_due_date', "Payment Req'd Date", 'Payment Reqd Date', 'Payment Required Date', 'Payment Due Date'],
            'pcd_required' => ['pcd_required', 'pcd_required_date', 'pcd_req_date', 'pcd_date', 'PCD Required', 'PCD Required Date'],
            'payment_status' => ['payment_status', 'Payment Status'],
            'pmt_doc_no' => ['pmt_doc_no', 'payment_doc_no', 'payment_reference_number', 'payment_ref_no', 'Pmt Doc No', 'Payment Doc No', 'Payment Reference Number'],
            'delivery_term' => ['delivery_term', 'Delivery Term'],
            'payment_term' => ['payment_term', 'Payment Term'],
            'ship_mode' => ['ship_mode', 'Ship Mode'],
            'forwarder' => ['forwarder', 'Forwarder'],
            'contract_shipment' => ['contract_shipment', 'contract_shipment_date', 'shipment_date', 'Contract Shipment', 'Contract Shipment Date'],
            'committed_etd' => ['committed_etd', 'commited_etd', 'Committed ETD', 'Commited ETD'],
            'committed_eta' => ['committed_eta', 'Committed ETA'],
            'committed_ex_mill' => ['committed_ex_mill', 'committed_x_fty_date', 'committed_ex_fty_date', 'committed_x_fty', 'committed_ex_fty', 'Committed Ex Mill', 'Committed Ex-Mill'],
            'budget' => ['budget', 'buget', 'budget_amount', 'buget_amount', 'Budget', 'Buget', 'Budget Amount', 'Buget Amount'],
            'savings' => ['savings', 'saving', 'savings_amount', 'saving_amount', 'Savings', 'Savings Amount'],
            'comments' => ['comments', 'Comments'],
            'remarks' => ['remarks', 'comments', 'merchant_remarks', 'supply_chain_remarks', 'Supply Chain Remarks', 'Comments'],
            default => [],
        };
    }
}
