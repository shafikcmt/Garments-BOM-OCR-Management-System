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

    /**
     * The Ship To address as printed under the bold name: when the saved address starts
     * with that same name, the first line is left out so the name shows once.
     */
    public static function shipToDetails(?string $name, ?string $details): string
    {
        $key = fn (string $text) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($text, " \t\n\r.,")));
        $details = trim((string) $details);
        $lines = preg_split('/\R/u', $details, 2);

        return $key((string) $name) !== '' && $key($lines[0]) === $key((string) $name)
            ? trim($lines[1] ?? '')
            : $details;
    }

    public function __construct(private ?BookingFormatProfile $profile = null)
    {
    }

    /**
     * The format for a booking. A format can be set for an item (e.g. Drawcord), a supplier,
     * or both. It applies only when everything it names matches; the most specific wins
     * (item + supplier, then item only, then supplier only). Otherwise the standard format.
     */
    public static function forBooking(array $bookingData): self
    {
        $to = mb_strtolower(trim((string) ($bookingData['to'] ?? '')));
        $itemNames = collect([(string) ($bookingData['item_type'] ?? '')])
            ->merge(collect($bookingData['items'] ?? [])->flatMap(fn ($i) => [(string) ($i['item_name'] ?? ''), (string) ($i['item_type'] ?? '')]))
            ->map(fn ($v) => mb_strtolower(trim($v)))->filter()->unique()->values();

        $best = null;
        $bestScore = 0;

        foreach (BookingFormatProfile::query()->where('is_active', true)->orderBy('id')->get() as $p) {
            $vendor = mb_strtolower(trim((string) $p->vendor_name));
            $item = mb_strtolower(trim((string) $p->item_name));

            if ($vendor === '' && $item === '') {
                continue;
            }
            if ($vendor !== '' && ! ($to !== '' && ($vendor === $to || str_contains($to, $vendor)))) {
                continue;
            }
            if ($item !== '' && ! $itemNames->contains(fn ($n) => $n === $item || str_contains($n, $item))) {
                continue;
            }

            $score = ($item !== '' ? 2 : 0) + ($vendor !== '' ? 1 : 0);
            if ($score > $bestScore) {
                $best = $p;
                $bestScore = $score;
            }
        }

        return new self($best);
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

    /**
     * Sub total per colour: for the last line of each colour group (style + item + colour)
     * with two or more lines, the label and the summed quantities. Keyed by line position.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{label:string,booking:float,pp:float,total:float}>
     */
    public static function colourSubtotals(array $items): array
    {
        $items = array_values($items);
        $key = fn ($i) => mb_strtolower(trim((string) ($i['style_order'] ?? '')) . '|' . trim((string) ($i['item_name'] ?? '')) . '|' . trim((string) ($i['color'] ?? '')));
        $num = fn ($v) => is_numeric($c = str_replace(',', '', trim((string) $v))) ? (float) $c : 0.0;
        $out = [];
        $start = 0;

        foreach ($items as $i => $item) {
            $last = ! isset($items[$i + 1]) || $key($items[$i + 1]) !== $key($item);
            if (! $last) {
                continue;
            }
            if ($i > $start) {
                $slice = array_slice($items, $start, $i - $start + 1);
                $booking = array_sum(array_map(fn ($l) => $num($l['booking_qty'] ?? 0), $slice));
                $pp = array_sum(array_map(fn ($l) => $num($l['pp_qty'] ?? 0), $slice));
                $out[$i] = ['label' => trim((string) ($item['color'] ?? '')), 'booking' => $booking, 'pp' => $pp, 'total' => $booking + $pp];
            }
            $start = $i + 1;
        }

        return $out;
    }

    /**
     * Column widths (in %, summing to 100) that follow the text each column really holds, so a
     * column of short values is narrow and a long Description gets the room. Each column is
     * at least as wide as the longest word of its heading.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, float>  keys: sl, style, item, description, color, size, length, fabric_cw, article,
     *                               booking_qty, pp_qty, total_qty, uom, remarks, x0..xN (extra columns)
     */
    public function columnWidths(array $items): array
    {
        $len = fn ($v) => mb_strlen(trim((string) $v));
        $num = fn ($v) => is_numeric($c = str_replace(',', '', trim((string) $v))) ? (float) $c : 0.0;
        $word = fn (string $label) => collect(preg_split('/\s+/', trim($label)))->map(fn ($w) => mb_strlen($w))->max() ?: 3;

        $content = ['sl' => 2, 'style' => 0, 'item' => 0, 'description' => 0, 'color' => 0, 'size' => 0, 'length' => 0,
            'fabric_cw' => 0, 'article' => 0, 'booking_qty' => 0, 'pp_qty' => 0, 'total_qty' => 0, 'uom' => 0, 'remarks' => 0];
        $extras = $this->extraColumns();
        foreach ($extras as $i => $_) {
            $content['x' . $i] = 0;
        }

        foreach (array_values($items) as $i => $item) {
            $t = $this->lineText($item);
            $content['sl'] = max($content['sl'], $len($i + 1));
            $content['style'] = max($content['style'], $len($item['style_order'] ?? ''));
            $content['item'] = max($content['item'], $len($item['item_name'] ?? ''));
            $content['description'] = max($content['description'], $len($t['description']));
            $content['color'] = max($content['color'], $len($item['color'] ?? ''));
            $content['size'] = max($content['size'], $len($t['size']));
            $content['length'] = max($content['length'], $len($t['length']));
            $content['fabric_cw'] = max($content['fabric_cw'], $len($item['fabric_cw'] ?? ''));
            $content['article'] = max($content['article'], $len($item['supplier_article'] ?? ''));
            $content['booking_qty'] = max($content['booking_qty'], $len($item['booking_qty'] ?? ''));
            $content['pp_qty'] = max($content['pp_qty'], $len($item['pp_qty'] ?? ''));
            $content['total_qty'] = max($content['total_qty'], $len(number_format($num($item['booking_qty'] ?? 0) + $num($item['pp_qty'] ?? 0), 2)));
            $content['uom'] = max($content['uom'], $len($item['uom'] ?? ''));
            $content['remarks'] = max($content['remarks'], $len($item['remarks'] ?? ''));
        }
        foreach ($extras as $i => $x) {
            $content['x' . $i] = $len($x['value']);
        }

        $labels = [];
        foreach (array_keys(self::COLUMNS) as $key) {
            $labels[$key] = $this->column($key);
        }
        foreach ($extras as $i => $x) {
            $labels['x' . $i] = $x['label'];
        }

        $caps = ['description' => 40, 'remarks' => 24, 'style' => 22, 'item' => 20, 'article' => 16];
        $weights = [];
        foreach ($content as $key => $chars) {
            if ($key === 'length' && ! $this->splits()) {
                continue;
            }
            $cap = $caps[$key] ?? 14;
            $weights[$key] = max(min($chars, $cap), $word($labels[$key] ?? $key)) + 2.2;
        }
        // Remarks stays a usable writing space even when it is empty.
        $weights['remarks'] = max($weights['remarks'], 9);

        $sum = array_sum($weights);

        return array_map(fn ($w) => round($w / $sum * 100, 2), $weights);
    }
}
