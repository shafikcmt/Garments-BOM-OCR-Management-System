<?php

namespace App\Http\Controllers\PoTracking;

use App\Http\Controllers\Controller;
use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Models\ExportPoLine;
use App\Services\ExportPos;
use App\Services\PoPdfMatcher;
use App\Services\PoPdf\PoPdfReader;
use App\Support\LocalTime;
use App\Support\TableXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The buyers' export POs: list and search, entry beside the PDF, Excel. */
class ExportPoController extends Controller
{
    use ChecksPoBuyer;

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $pos = $this->filtered($request, $filters)
            ->with(['buyer:id,buyer_name', 'lines', 'files:export_po_files.id,original_name'])
            ->orderByDesc('id')->paginate(50)->withQueryString();

        // PDFs that show the searched text but have no PO entered yet.
        $looseFiles = $filters['q'] === '' ? collect() : $this->onlyMyBuyers(ExportPoFile::query(), $request)
            ->doesntHave('pos')
            ->when($filters['buyer_id'], fn ($q, $id) => $q->where('buyer_id', $id))
            ->where(fn ($w) => $w->whereLike('original_name', '%' . $filters['q'] . '%')->orWhereLike('text', '%' . $filters['q'] . '%'))
            ->with('buyer:id,buyer_name')->orderByDesc('id')->limit(20)->get(['id', 'buyer_id', 'original_name']);

        $scoped = fn () => $this->onlyMyBuyers(ExportPo::query(), $request);

        return view('po-tracking.index', [
            'pos' => $pos, 'filters' => $filters, 'looseFiles' => $looseFiles,
            'buyers' => $this->buyers($request),
            'seasons' => $scoped()->whereNotNull('season')->distinct()->orderBy('season')->pluck('season'),
            'byStatus' => $scoped()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'counts' => [
                'nopdf' => $scoped()->doesntHave('files')->count(),
                'all' => $scoped()->count(),
                'open' => $scoped()->whereIn('status', ExportPo::OPEN_STATUSES)->count(),
                'late' => $this->late($scoped())->count(),
                'todo' => $this->onlyMyBuyers(ExportPoFile::query(), $request)->doesntHave('pos')->count(),
            ],
        ]);
    }

    public function create(Request $request, PoPdfReader $reader)
    {
        $file = $request->filled('file') ? ExportPoFile::findOrFail($request->integer('file')) : null;
        if ($file) {
            $this->checkBuyer($request, (int) $file->buyer_id);
        }

        // "Save and add another": the next PO of the same PDF starts from the last one's details.
        $po = new ExportPo();
        $like = $request->filled('like') ? $this->onlyMyBuyers(ExportPo::query(), $request)->with('lines')->find($request->integer('like')) : null;
        if ($like) {
            $po->fill($like->only(['contract_no', 'season', 'po_date', 'currency']));
        }

        // The POs printed on the PDF; the form opens with the one asked for, or the first not entered yet.
        $drafts = collect($file ? $reader->read($file) : [])->keyBy(fn ($d) => ExportPo::keyFor($d['po_no']));
        $entered = $drafts->isEmpty() ? collect() : ExportPo::where('buyer_id', $file->buyer_id)
            ->whereIn('po_key', $drafts->keys()->map(fn ($k) => (string) $k))->pluck('id', 'po_key');
        $left = $drafts->diffKeys($entered);
        $draft = $left->get(ExportPo::keyFor((string) $request->query('po', ''))) ?? $left->first();
        if ($draft) {
            $reader->fill($po, $draft);
        }

        // No season on the PDF: take it from the newest PO of this buyer with the same style, and say so on the form.
        $seasonFrom = ! $draft || $draft['season'] !== null ? null : ExportPo::where('buyer_id', $file->buyer_id)->whereNotNull('season')
            ->whereHas('lines', fn ($q) => $q->whereIn('style_no', array_values(array_filter(array_column($draft['lines'], 'style_no')))))
            ->orderByDesc('id')->first(['id', 'po_no', 'season']);
        if ($seasonFrom) {
            $po->season = $seasonFrom->season;
        }

        // POs of this buyer already entered whose number is in the PDF: probably a revision.
        $known = ! $file || $file->text === null ? collect() : ExportPo::where('buyer_id', $file->buyer_id)
            ->whereDoesntHave('files', fn ($q) => $q->whereKey($file->id))
            ->pluck('po_no')->filter(fn ($no) => mb_strlen($no) >= 5 && $file->pageOf($no) !== null)->take(10)->values();

        return view('po-tracking.form', $this->formData($request, $po, $file) + [
            'known' => $known, 'sizes' => $draft ? $po->sizeNames() : ($like?->sizeNames() ?? []),
            'draft' => $draft, 'drafts' => $drafts, 'entered' => $entered, 'seasonFrom' => $seasonFrom,
        ]);
    }

    public function store(Request $request, ExportPos $service)
    {
        $file = $request->filled('file_id') ? ExportPoFile::findOrFail($request->integer('file_id')) : null;
        $request->validate(['buyer_id' => [$file ? 'nullable' : 'required', 'integer', 'exists:buyers,id']], ['buyer_id.required' => 'Choose the buyer.']);
        $buyerId = (int) ($file?->buyer_id ?? $request->integer('buyer_id'));
        $this->checkBuyer($request, $buyerId);

        [$header, $lines] = $this->validated($request, $buyerId, null);
        $po = $service->save(new ExportPo(), $header + ['buyer_id' => $buyerId], $lines, $request->user(), $file);

        if ($file && $request->input('next') === 'another') {
            return redirect()->route('po_tracking.create', ['file' => $file->id, 'like' => $po->id])
                ->with('success', 'PO saved. Now enter the next PO of this PDF.');
        }

        return redirect()->route('po_tracking.show', $po)->with('success', 'PO saved.');
    }

    public function show(Request $request, ExportPo $po, PoPdfReader $reader, PoPdfMatcher $matcher)
    {
        $this->checkBuyer($request, (int) $po->buyer_id);
        $po->load(['buyer', 'lines', 'files.uploader:id,name', 'logs.user:id,name']);
        $newest = $po->files->first();

        return view('po-tracking.show', ['po' => $po, 'differences' => $newest ? $matcher->differences($po, $reader->read($newest)) : []]);
    }

    public function edit(Request $request, ExportPo $po, PoPdfReader $reader)
    {
        $this->checkBuyer($request, (int) $po->buyer_id);
        $po->load(['lines', 'files']);
        $file = $request->filled('file') ? $po->files->firstWhere('id', $request->integer('file')) : $po->files->first();

        // "Fill from PDF" puts a revised PDF's values in the form; the change is saved, and logged, with Save PO.
        $draft = null;
        if ($file && $request->boolean('fill')) {
            $draft = collect($reader->read($file))->first(fn ($d) => ExportPo::keyFor($d['po_no']) === $po->po_key);
            if ($draft) {
                $reader->fill($po, $draft);
            }
        }

        return view('po-tracking.form', $this->formData($request, $po, $file) + [
            'known' => collect(), 'sizes' => $po->sizeNames(), 'draft' => $draft, 'drafts' => collect(), 'entered' => collect(), 'seasonFrom' => null,
        ]);
    }

    public function update(Request $request, ExportPo $po, ExportPos $service)
    {
        $this->checkBuyer($request, (int) $po->buyer_id);
        [$header, $lines] = $this->validated($request, (int) $po->buyer_id, $po);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;
        $service->save($po, $header, $lines, $request->user(), null, $reason);

        return redirect()->route('po_tracking.show', $po)->with('success', 'PO saved.');
    }

    public function destroy(Request $request, ExportPo $po)
    {
        $this->checkBuyer($request, (int) $po->buyer_id);
        $po->delete();

        return redirect()->route('po_tracking.index')->with('success', 'PO deleted. Its PDF is kept under PO PDFs.');
    }

    /** One row per line, a column per size, like the Export Summary sheet. */
    public function export(Request $request)
    {
        $pos = $this->filtered($request, $this->filters($request))->with(['buyer:id,buyer_name', 'lines'])->orderByDesc('id')->limit(5000)->get();
        $sizes = $pos->flatMap(fn (ExportPo $p) => $p->sizeNames())->unique()->values()->all();

        $rows = [];
        foreach ($pos as $po) {
            foreach ($po->lines as $line) {
                $price = $line->unit_price === null ? null : (float) $line->unit_price;
                $rows[] = [
                    $po->buyer?->buyer_name, $po->season, $line->style_no, $line->style_name, $line->color, $po->po_no, $po->contract_no, $line->item_no,
                    ...array_map(fn ($s) => $line->sizeQty((string) $s), $sizes),
                    $line->qty, $line->ihod?->dmy(), $line->shipModeLabel(), $line->destination,
                    $price, $price === null ? null : round($price * $line->qty, 2), $po->currency, $po->statusLabel(),
                ];
            }
        }

        return TableXlsx::download('po-tracking-' . LocalTime::today()->format('Y-m-d') . '.xlsx', 'PO Tracking', [
            'Buyer', 'Season', 'Style', 'Style Name', 'Color', 'PO Number', 'Contract No', 'Item No', ...$sizes,
            'Total Qty', 'IHOD', 'Ship Mode', 'Destination', 'Price', 'Value', 'Currency', 'Status',
        ], $rows);
    }

    // ------------------------------------------------------------------

    private function formData(Request $request, ExportPo $po, ?ExportPoFile $file): array
    {
        $destinations = $this->onlyMyBuyers(ExportPo::query(), $request)->select('id');
        $buyerId = $file?->buyer_id ?? $po->buyer_id;

        return [
            'po' => $po, 'file' => $file, 'buyers' => $this->buyers($request),
            'statuses' => $this->statuses($request, $po),
            'destinations' => ExportPoLine::whereIn('export_po_id', $destinations)->whereNotNull('destination')
                ->distinct()->orderBy('destination')->limit(200)->pluck('destination'),
            'seasons' => $this->onlyMyBuyers(ExportPo::query(), $request)->when($buyerId, fn ($q, $id) => $q->where('buyer_id', $id))
                ->whereNotNull('season')->distinct()->orderBy('season')->pluck('season'),
        ];
    }

    /** Cancelling needs the delete right; a PO that is cancelled keeps showing so. */
    private function statuses(Request $request, ExportPo $po): array
    {
        return $request->user()->can('po_tracking.delete') || $po->status === ExportPo::CANCELLED
            ? ExportPo::STATUSES
            : array_diff_key(ExportPo::STATUSES, [ExportPo::CANCELLED => true]);
    }

    private function filters(Request $request): array
    {
        $month = (string) $request->query('ihod', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'buyer_id' => $request->integer('buyer_id') ?: null,
            'season' => trim((string) $request->query('season', '')),
            'status' => (string) $request->query('status', ''),
            'ihod' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : '',
        ];
    }

    private function filtered(Request $request, array $f)
    {
        $like = '%' . $f['q'] . '%';

        return $this->onlyMyBuyers(ExportPo::query(), $request)
            ->when($f['buyer_id'], fn ($q, $id) => $q->where('buyer_id', $id))
            ->when($f['season'] !== '', fn ($q) => $q->where('season', $f['season']))
            ->when(isset(ExportPo::STATUSES[$f['status']]), fn ($q) => $q->where('status', $f['status']))
            ->when($f['status'] === 'open', fn ($q) => $q->whereIn('status', ExportPo::OPEN_STATUSES))
            ->when($f['status'] === 'nopdf', fn ($q) => $q->doesntHave('files'))
            ->when($f['status'] === 'late', fn ($q) => $this->late($q))
            ->when($f['ihod'] !== '', function ($q) use ($f) {
                $from = Carbon::createFromFormat('!Y-m', $f['ihod']);
                $q->whereHas('lines', fn ($l) => $l->where('ihod', '>=', $from->toDateString())->where('ihod', '<', $from->copy()->addMonth()->toDateString()));
            })
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereLike('po_no', $like)->orWhereLike('contract_no', $like)->orWhereLike('season', $like)->orWhereLike('remarks', $like)
                ->orWhereHas('lines', fn ($l) => $l->where(fn ($x) => $x->whereLike('style_no', $like)->orWhereLike('style_name', $like)
                    ->orWhereLike('color', $like)->orWhereLike('destination', $like)))
                ->orWhereHas('files', fn ($d) => $d->where(fn ($x) => $x->whereLike('original_name', $like)->orWhereLike('text', $like)))));
    }

    private function late($query)
    {
        return $query->whereIn('status', ExportPo::OPEN_STATUSES)
            ->whereHas('lines', fn ($l) => $l->where('ihod', '<', LocalTime::today()->toDateString()));
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request, int $buyerId, ?ExportPo $po): array
    {
        $rules = [
            'po_no' => ['required', 'string', 'max:80'],
            'contract_no' => ['nullable', 'string', 'max:80'],
            'season' => ['nullable', 'string', 'max:40'],
            'po_date' => ['nullable', 'date'],
            'buyer_version' => ['nullable', 'string', 'max:20'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'status' => ['required', Rule::in(array_keys($this->statuses($request, $po ?? new ExportPo())))],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'stated_qty' => ['nullable', 'integer', 'min:0'],
            'sizes' => ['nullable', 'array', 'max:40'],
            'sizes.*' => ['nullable', 'string', 'max:20'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.item_no' => ['nullable', 'string', 'max:40'],
            'lines.*.style_no' => ['required', 'string', 'max:80'],
            'lines.*.style_name' => ['nullable', 'string', 'max:160'],
            'lines.*.color' => ['nullable', 'string', 'max:120'],
            'lines.*.destination' => ['nullable', 'string', 'max:120'],
            'lines.*.ship_mode' => ['nullable', Rule::in(array_keys(ExportPoLine::SHIP_MODES))],
            'lines.*.ihod' => ['nullable', 'date'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.qty' => ['nullable', 'integer', 'min:0', 'max:99999999'],
            'lines.*.size_qty' => ['nullable', 'array', 'max:40'],
            'lines.*.size_qty.*' => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ];

        // Untouched rows of the table are not lines. The row number shown to the user is kept in the messages.
        $input = $request->all();
        $input['lines'] = array_filter((array) ($input['lines'] ?? []), fn ($l) => is_array($l)
            && collect($l)->except('size_qty')->merge((array) ($l['size_qty'] ?? []))->contains(fn ($v) => is_scalar($v) && trim((string) $v) !== ''));

        $names = [];
        foreach (array_keys($input['lines']) as $i) {
            foreach (['style_no' => 'style', 'ihod' => 'IHOD', 'unit_price' => 'price', 'qty' => 'qty', 'ship_mode' => 'ship mode', 'color' => 'colour', 'destination' => 'destination'] as $key => $label) {
                $names["lines.{$i}.{$key}"] = 'line ' . ((int) $i + 1) . ' ' . $label;
            }
        }
        $data = Validator::make($input, $rules, ['lines.required' => 'Enter at least one line.', 'po_no.required' => 'Enter the PO number.'], $names)->validate();

        $errors = [];
        $existing = ExportPo::where('buyer_id', $buyerId)->where('po_key', ExportPo::keyFor($data['po_no']))->when($po, fn ($q) => $q->whereKeyNot($po->id))->first();
        if ($existing) {
            $errors['po_no'] = 'PO ' . $existing->po_no . ' is already entered. If this is a revised PDF, use "Link to a PO already entered" instead.';
        }

        $sizes = array_map(fn ($s) => trim((string) $s), $data['sizes'] ?? []);
        $named = array_filter($sizes, fn ($s) => $s !== '');
        if (count($named) !== count(array_unique($named))) {
            $errors['sizes'] = 'The same size is entered twice.';
        }

        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            $no = 'Line ' . ((int) $i + 1);
            $sizeRows = [];
            foreach ($line['size_qty'] ?? [] as $s => $qty) {
                if ($qty === null || (int) $qty === 0) {
                    continue;
                }
                if (($sizes[$s] ?? '') === '') {
                    $errors['sizes'] = $no . ' has a quantity under a size with no name.';

                    continue;
                }
                $sizeRows[] = ['size' => $sizes[$s], 'qty' => (int) $qty];
            }

            $sum = array_sum(array_column($sizeRows, 'qty'));
            $qty = isset($line['qty']) ? (int) $line['qty'] : $sum;
            if ($sizeRows !== [] && $qty !== $sum) {
                $errors["lines.{$i}.qty"] = "{$no}: the sizes add up to {$sum}, but the total is {$qty}.";
            }
            if ($qty === 0) {
                $errors["lines.{$i}.qty"] = "{$no}: enter the quantity.";
            }
            if (! empty($line['ihod']) && ! empty($data['po_date']) && Carbon::parse($line['ihod'])->lt(Carbon::parse($data['po_date']))) {
                $errors["lines.{$i}.ihod"] = "{$no}: the IHOD is before the PO date. Check the year.";
            }

            $lines[] = array_merge(array_diff_key($line, ['size_qty' => true]), ['qty' => $qty, 'sizes' => $sizeRows ?: null]);
        }

        $total = array_sum(array_column($lines, 'qty'));
        if (isset($data['stated_qty']) && (int) $data['stated_qty'] !== $total) {
            $errors['stated_qty'] = 'The lines add up to ' . number_format($total) . ', but the PO total is ' . number_format((int) $data['stated_qty']) . '. Check the quantities.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $header = array_diff_key($data, array_flip(['lines', 'sizes', 'stated_qty']));
        $header['currency'] = strtoupper($header['currency']);

        return [$header, $lines];
    }
}
