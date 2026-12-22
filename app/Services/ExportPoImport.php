<?php

namespace App\Services;

use App\Models\ExportPo;
use App\Models\ExportPoLine;
use App\Models\ExportPoLog;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\SheetPaste;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Brings earlier tracking data from Excel into PO Tracking.
 *
 * Any sheet with a heading row works: columns are found by their titles, never by their
 * place or by the buyer. read() only reads, plan() says what would be added for the chosen
 * buyers, save() adds it. A PO that is already entered is never touched, and a PO with a
 * row that cannot be read is left out whole, so its quantity is never wrong in silence.
 */
class ExportPoImport
{
    /** field => headings, in lower case without spaces and signs */
    private const COLUMNS = [
        'buyer' => ['buyer', 'buyername', 'customer'],
        'season' => ['season'],
        'style_no' => ['style', 'styleno', 'stylenumber'],
        'style_name' => ['stylename'],
        'color' => ['color', 'colour'],
        'po_no' => ['ponumber', 'pono', 'po'],
        'contract_no' => ['contractno', 'contractnumber'],
        'item_no' => ['itemnumber', 'itemno', 'item'],
        'qty' => ['totalporeceivedqty', 'totalqty', 'poqty', 'orderqty', 'quantity', 'qty', 'total'],
        'ihod' => ['ihod', 'exfactory', 'exfactorydate'],
        'previous_ihod' => ['previousihod'],
        'invoice' => ['invoiceno', 'invoicenumber'],
        'ship_mode' => ['shipmode', 'mode'],
        'destination' => ['destination'],
        'type' => ['type', 'ordertype'],
        'price' => ['price', 'unitprice', 'fob'],
        'status' => ['status'],
    ];

    private const NEEDED = ['buyer' => 'Buyer', 'style_no' => 'Style', 'po_no' => 'PO Number', 'qty' => 'Total Qty'];

    /** Longest text the PO tables take. */
    private const LENGTHS = ['po_no' => 80, 'contract_no' => 80, 'season' => 40, 'item_no' => 40, 'style_no' => 80, 'style_name' => 160, 'color' => 120, 'destination' => 120];

    private const LABELS = ['po_no' => 'PO number', 'contract_no' => 'contract no', 'season' => 'season', 'item_no' => 'item number', 'style_no' => 'style', 'style_name' => 'style name', 'color' => 'colour', 'destination' => 'destination'];

    private const MAX_ROWS = 20000;

    /**
     * @return array{sheet: string, buyers: list<array{key: string, name: string}>, pos: list<array<string, mixed>>, skipped: list<array{rows: list<int>, po_no: ?string, text: string}>}
     */
    public function read(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);

        $best = null;
        foreach ($book->getAllSheets() as $sheet) {
            $found = $this->headings($sheet);
            if ($found !== null && count($found['map']) > count($best['map'] ?? [])) {
                $best = $found + ['sheet' => $sheet];
            }
        }
        if ($best === null) {
            throw new \InvalidArgumentException('No sheet has a heading row with ' . implode(', ', self::NEEDED) . '. Check the column titles in the Excel file.');
        }

        /** @var Worksheet $sheet */
        ['sheet' => $sheet, 'map' => $map, 'sizes' => $sizes, 'row' => $head] = $best;
        $last = $sheet->getHighestDataRow();
        if ($last - $head > self::MAX_ROWS) {
            throw new \InvalidArgumentException('The sheet has more than ' . number_format(self::MAX_ROWS) . ' rows. Split it into smaller files.');
        }

        $buyers = $groups = $skipped = [];
        for ($r = $head + 1; $r <= $last; $r++) {
            $raw = array_map(fn ($col) => $this->cell($sheet, $col, $r), $map);
            $text = array_map(fn ($v) => $this->text($v), $raw);
            if (array_filter($text, fn ($v) => $v !== null) === []) {
                continue;
            }
            if (($text['style_no'] ?? null) === null && ($text['qty'] ?? null) === null) {
                $skipped[] = ['rows' => [$r], 'po_no' => null, 'text' => 'Not an order line: no style and no quantity. If it holds size names, check the sizes of the rows below it.'];

                continue;
            }

            $sizeCells = array_map(fn ($col) => $this->cell($sheet, $col, $r), $sizes);
            $line = $this->line($r, $raw, $text, $sizeCells);
            $buyer = $text['buyer'] ?? null;
            if ($buyer === null || ($text['po_no'] ?? null) === null) {
                $skipped[] = ['rows' => [$r], 'po_no' => $text['po_no'] ?? null, 'text' => $buyer === null ? 'No buyer.' : 'No PO number.'];

                continue;
            }

            $key = $this->plain($buyer);
            $buyers[$key] ??= ['key' => $key, 'name' => $buyer];
            $groups[$key . '|' . ExportPo::keyFor($text['po_no'])][] = $line + ['buyer' => $key, 'po_no' => $text['po_no']];
        }

        return [
            'sheet' => $sheet->getTitle(), 'buyers' => array_values($buyers),
            'pos' => array_map(fn ($lines) => $this->po($lines), array_values($groups)), 'skipped' => $skipped,
        ];
    }

    /**
     * What would happen with these buyers.
     *
     * @param  array<string, int>  $buyerIds  Excel buyer key => buyer id; a buyer left out is not imported
     * @return array{add: list<array<string, mixed>>, entered: list<array<string, mixed>>, problems: list<array<string, mixed>>, unmatched: int}
     */
    public function plan(array $data, array $buyerIds): array
    {
        $known = [];
        foreach (array_unique($buyerIds) as $id) {
            foreach (ExportPo::where('buyer_id', $id)->pluck('po_key') as $key) {
                $known[$id . '|' . $key] = true;
            }
        }

        $plan = ['add' => [], 'entered' => [], 'problems' => [], 'unmatched' => 0];
        foreach ($data['pos'] as $po) {
            $id = $buyerIds[$po['buyer']] ?? null;
            if ($id === null) {
                $plan['unmatched']++;

                continue;
            }
            $key = $id . '|' . ExportPo::keyFor($po['po_no']);
            if (isset($known[$key])) {
                $plan['entered'][] = $po;
            } elseif ($po['problems'] !== []) {
                $plan['problems'][] = $po;
            } else {
                $known[$key] = true;
                $plan['add'][] = $po + ['buyer_id' => $id];
            }
        }

        return $plan;
    }

    /**
     * @param  array<string, int>  $buyerIds
     * @param  array<string, string>  $currencies  Excel buyer key => currency
     * @return int POs added
     */
    public function save(array $data, array $buyerIds, array $currencies, string $batch, User $user): int
    {
        return DB::transaction(function () use ($data, $buyerIds, $currencies, $batch, $user) {
            // Latest IHOD last, because the list shows the newest entry first.
            $add = collect($this->plan($data, $buyerIds)['add'])->sortBy(fn ($po) => $this->firstIhod($po) ?? '')->values();
            $now = now();
            $lines = $logs = [];

            foreach ($add as $row) {
                $po = new ExportPo([
                    'buyer_id' => $row['buyer_id'], 'po_no' => $row['po_no'], 'contract_no' => $row['contract_no'], 'season' => $row['season'],
                    'currency' => $currencies[$row['buyer']] ?? 'USD', 'status' => $row['status'], 'remarks' => $row['remarks'],
                    'created_by' => $user->id, 'updated_by' => $user->id,
                ]);
                $po->import_batch = $batch;
                $po->save();

                foreach ($row['lines'] as $i => $line) {
                    $lines[] = ['export_po_id' => $po->id, 'position' => $i, 'sizes' => $line['sizes'] === null ? null : json_encode($line['sizes']), 'created_at' => $now, 'updated_at' => $now]
                        + array_diff_key($line, ['row' => true]);
                }
                $logs[] = ['export_po_id' => $po->id, 'user_id' => $user->id, 'action' => 'imported', 'changes' => '[]', 'created_at' => $now, 'updated_at' => $now];
            }

            foreach (array_chunk($lines, 200) as $chunk) {
                ExportPoLine::insert($chunk);
            }
            foreach (array_chunk($logs, 200) as $chunk) {
                ExportPoLog::insert($chunk);
            }

            return $add->count();
        });
    }

    /** Imports this person may take back, newest first. */
    public function batches(User $user): Collection
    {
        return $this->mine($user)->selectRaw('import_batch, created_by, count(*) as pos, min(created_at) as imported_at')
            ->groupBy('import_batch', 'created_by')->orderByDesc('imported_at')->limit(10)->with('creator:id,name')->get();
    }

    /** Deletes the POs of an import. A PO changed or given a PDF since then is kept. @return array{deleted: int, kept: int} */
    public function undo(string $batch, User $user): array
    {
        return DB::transaction(function () use ($batch, $user) {
            $all = $this->mine($user)->where('import_batch', $batch);
            abort_if((clone $all)->doesntExist(), 404);
            $deleted = (clone $all)->doesntHave('files')->whereDoesntHave('logs', fn ($q) => $q->where('action', '!=', 'imported'))->delete();

            return ['deleted' => $deleted, 'kept' => $all->count()];
        });
    }

    public function firstIhod(array $po): ?string
    {
        return collect($po['lines'])->pluck('ihod')->filter()->min();
    }

    /** The system buyer an Excel buyer name most likely means: the same name, or its initials. */
    public function guessBuyer(string $name, Collection $buyers): ?int
    {
        $same = $buyers->filter(fn ($b) => $this->plain($b->buyer_name) === $this->plain($name));
        if ($same->isEmpty()) {
            $same = $buyers->filter(function ($b) use ($name) {
                $words = preg_split('/[^\pL\pN]+/u', $b->buyer_name, -1, PREG_SPLIT_NO_EMPTY);

                return count($words) > 1 && mb_strtolower(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), $words))) === $this->plain($name);
            });
        }

        return $same->count() === 1 ? (int) $same->first()->id : null;
    }

    // ------------------------------------------------------------------

    private function mine(User $user)
    {
        return ExportPo::whereNotNull('import_batch')
            ->when(! $user->can('po_tracking.delete'), fn ($q) => $q->where('created_by', $user->id))
            ->when($user->isBuyerConfined(), fn ($q) => $q->whereIn('buyer_id', $user->scopedBuyerIds()));
    }

    /** The heading row in the first 20 rows; the size columns are the titled ones left of the total. */
    private function headings(Worksheet $sheet): ?array
    {
        $width = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($r = 1; $r <= min(20, $sheet->getHighestDataRow()); $r++) {
            $map = $titles = [];
            for ($c = 1; $c <= $width; $c++) {
                $title = $this->text($this->cell($sheet, $c, $r));
                if ($title === null) {
                    continue;
                }
                $titles[$c] = $title;
                foreach (self::COLUMNS as $field => $names) {
                    // The first column of a title counts; summaries beside the table repeat them.
                    if (! isset($map[$field]) && in_array($this->plain($title), $names, true)) {
                        $map[$field] = $c;
                        break;
                    }
                }
            }
            if (array_diff_key(self::NEEDED, $map) !== []) {
                continue;
            }

            $sizes = [];
            for ($c = $map['qty'] - 1; $c > 0 && ! in_array($c, $map, true); $c--) {
                if (isset($titles[$c]) && mb_strlen($titles[$c]) <= 20) {
                    $sizes = [$titles[$c] => $c] + $sizes;
                }
            }

            return ['row' => $r, 'map' => $map, 'sizes' => $sizes];
        }

        return null;
    }

    /** One Excel row as a PO line, with what is wrong (problems) and what to look at (notes). */
    private function line(int $row, array $raw, array $text, array $sizeCells): array
    {
        $problems = $notes = [];
        foreach (self::LENGTHS as $field => $max) {
            $value = $text[$field] ?? null;
            if ($value !== null && str_starts_with($value, '=')) {
                $problems[] = 'the ' . self::LABELS[$field] . ' is a formula, not a value';
            } elseif ($value !== null && mb_strlen($value) > $max) {
                $problems[] = 'the ' . self::LABELS[$field] . ' is too long';
            }
        }
        if (($text['style_no'] ?? null) === null) {
            $problems[] = 'no style';
        }

        $qty = $this->whole($raw['qty'] ?? null);
        if ($qty === null || $qty <= 0 || $qty > 99999999) {
            $problems[] = ($text['qty'] ?? null) === null ? 'no quantity' : 'the total quantity is not a whole number above 0';
        }

        $ihod = $this->date($raw['ihod'] ?? null);
        if ($ihod === null && ($text['ihod'] ?? null) !== null) {
            $problems[] = 'the IHOD is not a clear date';
        }

        // Sizes that do not add up are left out: the total is what the buyer ordered.
        $sizes = [];
        $clean = true;
        foreach ($sizeCells as $size => $value) {
            if ($this->text($value) === null || (is_numeric($value) && (float) $value === 0.0)) {
                continue;
            }
            $n = $this->whole($value);
            $clean = $clean && $n !== null && $n > 0;
            $sizes[] = ['size' => (string) $size, 'qty' => (int) $n];
        }
        if ($sizes !== [] && (! $clean || array_sum(array_column($sizes, 'qty')) !== $qty)) {
            $notes[] = 'the sizes do not add up to the total, so only the total is added';
            $sizes = [];
        }

        $price = is_numeric($raw['price'] ?? null) ? (float) $raw['price'] : SheetPaste::number($text['price'] ?? null);
        if ($price !== null && ($price < 0 || $price > 99999999)) {
            $problems[] = 'the price is not valid';
        }

        $status = 'placed';
        if (($text['status'] ?? null) !== null) {
            $status = array_search($this->plain($text['status']), array_map(fn ($s) => $this->plain($s), ExportPo::STATUSES), true);
            if ($status === false) {
                $status = 'placed';
                $notes[] = "the status '" . mb_strimwidth($text['status'], 0, 40, '...') . "' is not known, so it is Placed";
            }
        }

        return [
            'line' => [
                'row' => $row, 'item_no' => $text['item_no'] ?? null, 'style_no' => $text['style_no'] ?? null, 'style_name' => $text['style_name'] ?? null,
                'color' => $text['color'] ?? null, 'destination' => $text['destination'] ?? null, 'ship_mode' => ExportPoLine::modeFrom($text['ship_mode'] ?? null),
                'ihod' => $ihod, 'sizes' => $sizes ?: null, 'qty' => (int) $qty, 'unit_price' => $price === null ? null : round($price, 4),
            ],
            'status' => $status, 'season' => $text['season'] ?? null, 'contract_no' => $text['contract_no'] ?? null,
            'extra' => [
                'Invoice no' => $text['invoice'] ?? null, 'Type' => $text['type'] ?? null,
                'Previous IHOD' => ($d = $this->date($raw['previous_ihod'] ?? null)) ? Carbon::parse($d)->dmy() : ($text['previous_ihod'] ?? null),
            ],
            'problems' => $problems, 'notes' => $notes,
        ];
    }

    /** The rows of one PO number as one PO. */
    private function po(array $rows): array
    {
        $say = fn (string $kind) => collect($rows)->flatMap(fn ($r) => array_map(fn ($text) => ['row' => $r['line']['row'], 'text' => $text], $r[$kind]))
            ->groupBy('text')->map(fn ($g, $text) => ['rows' => $g->pluck('row')->all(), 'text' => ucfirst($text) . '.'])->values()->all();
        $notes = $say('notes');
        $all = array_map(fn ($r) => $r['line']['row'], $rows);

        $statuses = collect($rows)->pluck('status')->unique()->values();
        $order = array_flip(array_keys(ExportPo::STATUSES));
        // Partly shipped is not shipped: the PO keeps the earliest step of its rows.
        $status = $statuses->reject(fn ($s) => $s === ExportPo::CANCELLED)->sortBy(fn ($s) => $order[$s])->first() ?? ExportPo::CANCELLED;
        if ($statuses->count() > 1) {
            $notes[] = ['rows' => $all, 'text' => 'Its rows have different statuses (' . $statuses->map(fn ($s) => ExportPo::STATUSES[$s])->implode(', ') . '), so the PO is ' . ExportPo::STATUSES[$status] . '.'];
        }

        $seasons = collect($rows)->pluck('season')->filter(fn ($s) => $s !== null)->countBy()->sortDesc();
        $season = $seasons->isEmpty() ? null : (string) $seasons->keys()->first();
        if ($seasons->count() > 1) {
            $notes[] = ['rows' => $all, 'text' => 'Its rows have different seasons (' . $seasons->keys()->implode(', ') . "), so the PO gets {$season}."];
        }

        $lines = array_column($rows, 'line');
        $today = LocalTime::today()->toDateString();
        $late = array_values(array_filter($lines, fn ($l) => $l['ihod'] !== null && $l['ihod'] < $today));
        if ($late !== [] && in_array($status, ExportPo::OPEN_STATUSES, true)) {
            $notes[] = ['rows' => array_column($late, 'row'), 'text' => 'Not shipped, but its IHOD ' . Carbon::parse($late[0]['ihod'])->dmy() . ' has passed. Check the date and the status.'];
        }

        // Details without a field of their own are kept in the remarks.
        $remarks = collect(['Invoice no', 'Type', 'Previous IHOD'])->map(function ($label) use ($rows) {
            $values = collect($rows)->pluck('extra.' . $label)->filter()->unique();

            return $values->isEmpty() ? null : $label . ': ' . $values->implode(', ');
        })->filter()->implode("\n");

        return [
            'buyer' => $rows[0]['buyer'], 'po_no' => $rows[0]['po_no'], 'season' => $season,
            'contract_no' => collect($rows)->pluck('contract_no')->filter()->first(),
            'status' => $status, 'remarks' => $remarks === '' ? null : mb_strimwidth($remarks, 0, 2000, '...'),
            'lines' => $lines, 'rows' => $all, 'problems' => $say('problems'), 'notes' => $notes,
        ];
    }

    /** The value Excel shows: for a formula its last result, never worked out here. */
    private function cell(Worksheet $sheet, int $col, int $row): mixed
    {
        $at = [$col, $row];
        if (! $sheet->cellExists($at)) {
            return null;
        }
        $cell = $sheet->getCell($at);

        return $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
    }

    /** One line of text; null for an empty cell or a lone dash. */
    private function text(mixed $value): ?string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = number_format($value, 0, '', '');
        }
        $value = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', mb_scrub((string) $value)));

        return $value === '' || preg_match('/^[-\x{2013}]+$/u', $value) ? null : $value;
    }

    private function plain(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', $value));
    }

    private function whole(mixed $value): ?int
    {
        $number = is_numeric($value) ? (float) $value : SheetPaste::number($this->text($value));

        return $number !== null && floor($number) === $number && abs($number) < 1e12 ? (int) $number : null;
    }

    private function date(mixed $value): ?string
    {
        if (is_numeric($value)) {
            $value = (int) $value;

            return $value >= 36526 && $value < 73051 ? SheetPaste::date((string) $value) : null; // years 2000 to 2099
        }
        $text = $this->text($value);
        // 05/06/2026 can be two days: better asked than guessed.
        if ($text !== null && preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $text, $m)) {
            [$day, $month] = (int) $m[1] > 12 ? [(int) $m[1], (int) $m[2]] : [(int) $m[2], (int) $m[1]];
            if (($day <= 12 && $day !== $month) || ! checkdate($month, $day, (int) $m[3])) {
                return null;
            }
            $text = sprintf('%04d-%02d-%02d', $m[3], $month, $day);
        }
        $date = SheetPaste::date($text);

        return $date !== null && $date >= '2000-01-01' && $date < '2100-01-01' ? $date : null;
    }
}
