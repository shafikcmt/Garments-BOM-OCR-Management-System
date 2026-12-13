<?php

namespace App\Support;

use App\Models\BookingFormatProfile;

/**
 * How a PO sheet is laid out for one supplier: renamed headers, a separate Size and Length
 * column, and extra columns / header rows. With no matching profile the standard format is used.
 */
class BookingFormat
{
    /** Line columns a profile may rename: key => standard label. */
    public const COLUMNS = [
        'sl' => 'SL', 'style' => 'Style No', 'item' => 'Item', 'description' => 'Description',
        'color' => 'Color', 'size' => 'Size', 'length' => 'Length', 'fabric_cw' => 'Fabric CW',
        'article' => 'SAP Code / Article', 'booking_qty' => 'Booking Qty', 'pp_qty' => 'PP Qty',
        'total_qty' => 'Total Qty', 'uom' => 'UOM', 'remarks' => 'Remarks',
    ];

    /** Top-of-sheet labels a profile may rename. */
    public const HEADERS = [
        'to' => 'TO', 'po_number' => 'PO/WO/ NUMBER', 'attn' => 'ATTN', 'date' => 'DATE',
        'required_ex_mill' => 'REQUIRED EX-MILL', 'email' => 'E-MAIL', 'buyer' => 'BUYER',
        'address' => 'ADDRESS', 'season' => 'SEASON', 'from' => 'FROM', 'style_no' => 'STYLE NO',
        'incoterm' => 'INCOTERM', 'item_type' => 'ITEM TYPE', 'ship_mode' => 'SHIP MODE',
        'tolerance' => 'TOLERANCE %',
    ];

    public function __construct(private ?BookingFormatProfile $profile = null)
    {
    }

    /** The profile for the supplier named on the booking, or the standard format. */
    public static function forBooking(array $bookingData): self
    {
        $to = mb_strtolower(trim((string) ($bookingData['to'] ?? '')));

        if ($to === '') {
            return new self();
        }

        $profile = BookingFormatProfile::query()
            ->where('is_active', true)
            ->whereNotNull('vendor_name')
            ->orderBy('id')
            ->get()
            ->first(function ($p) use ($to) {
                $name = mb_strtolower(trim((string) $p->vendor_name));

                return $name !== '' && ($name === $to || str_contains($to, $name));
            });

        return new self($profile);
    }

    public function column(string $key): string
    {
        $custom = trim((string) ($this->profile?->column_labels[$key] ?? ''));

        return $custom !== '' ? $custom : (self::COLUMNS[$key] ?? $key);
    }

    public function head(string $key): string
    {
        $custom = trim((string) ($this->profile?->header_labels[$key] ?? ''));

        return $custom !== '' ? $custom : (self::HEADERS[$key] ?? $key);
    }

    public function splits(): bool
    {
        return (bool) $this->profile?->split_size_length;
    }

    /** @return list<array{label:string,value:string}> */
    public function extraColumns(): array
    {
        return $this->clean($this->profile?->extra_columns);
    }

    /** @return list<array{label:string,value:string}> */
    public function extraHeaders(): array
    {
        return $this->clean($this->profile?->extra_headers);
    }

    /** Width (mm) left for the Description column once the added columns take their share. */
    public function descriptionWidth(int $standard = 38): int
    {
        $taken = ($this->splits() ? 9 : 0) + count($this->extraColumns()) * 10;

        return max(14, $standard - $taken);
    }

    /** Number of columns the sheet has beyond the standard 13. */
    public function addedColumns(): int
    {
        return ($this->splits() ? 1 : 0) + count($this->extraColumns());
    }

    /**
     * Description / Size / Length text for a line. Without a split the standard rule applies.
     * With a split, "same as GN1681 102- 154cm" becomes Size 102, Length 154cm and the
     * description keeps only "same as GN1681".
     *
     * @return array{description:string,size:string,length:string}
     */
    public function lineText(array $item): array
    {
        $description = (string) ($item['description'] ?? '');

        if (! $this->splits()) {
            return ['description' => $description, 'size' => BookingItemText::size($item), 'length' => ''];
        }

        if (preg_match('/^(.*?)[\s,;(]*(\d+(?:\.\d+)?)\s*[-–]\s*(\d+(?:\.\d+)?\s*(?:cm|mm|in|inch|m)?)\s*\)?\s*$/iu', $description, $m)) {
            return ['description' => trim($m[1]), 'size' => $m[2], 'length' => preg_replace('/\s+/', '', $m[3])];
        }

        $size = trim((string) ($item['size'] ?? ''));
        $width = trim((string) ($item['width'] ?? ''));
        $blank = fn ($v) => in_array(mb_strtolower($v), ['', 'n/a', 'na', 'none', 'nil', '-', '--', '0'], true);

        return [
            'description' => $description,
            'size' => $blank($size) ? 'N/A' : $size,
            'length' => $blank($width) ? '' : $width,
        ];
    }

    /** @return list<array{label:string,value:string}> */
    private function clean(?array $rows): array
    {
        return collect($rows ?? [])
            ->map(fn ($r) => ['label' => trim((string) ($r['label'] ?? '')), 'value' => trim((string) ($r['value'] ?? ''))])
            ->filter(fn ($r) => $r['label'] !== '')
            ->values()
            ->all();
    }
}
