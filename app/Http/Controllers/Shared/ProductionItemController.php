<?php

namespace App\Http\Controllers\Shared;

use App\Exports\VendorSheetExport;
use App\Http\Controllers\Controller;
use App\Models\MaterialCategory;
use App\Models\MaterialItem;
use App\Models\MaterialItemType;
use App\Services\MaterialItemApproval;
use App\Services\MaterialItemHistory;
use App\Services\MaterialItemService;
use App\Support\UomOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Production Item Master (Phase 1): the master list of fabric, sewing trim,
 * packing trim and interlining & filling. Separate from the General Store items.
 */
class ProductionItemController extends Controller
{
    private const IMPORT_HEADINGS = ['Item Type', 'Category', 'Details', 'Name', 'Supplier Article No', 'SAP Code', 'Stock Unit', 'Purchase Unit', 'Wastage %', 'Safety Level', 'Standard Price'];

    public function __construct(private MaterialItemService $items, private MaterialItemApproval $approval, private MaterialItemHistory $history)
    {
    }

    public function index(Request $request)
    {
        $types = MaterialItemType::with(['categories' => fn ($q) => $q->active()])->orderBy('sort_order')->get();
        $type = $types->firstWhere('code', $request->query('type'));
        $category = $type?->categories->firstWhere('id', (int) $request->query('category'));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;
        $term = trim((string) $request->query('q', ''));
        $user = $request->user();
        $scope = $this->approval->typeScope($user);
        $approves = $this->approval->approvesAny($user);
        $attentionQuery = fn () => MaterialItem::query()->where(fn ($q) => $q
            ->when($approves, fn ($w) => $w->orWhere(fn ($p) => $p->where('approval_status', 'pending')->where('created_by', '<>', $user->id)
                ->when($scope !== null, fn ($t) => $t->whereIn('item_type_id', $scope ?: [0]))))
            ->orWhere(fn ($r) => $r->whereIn('approval_status', ['returned', 'pending'])->where('created_by', $user->id)));
        $attention = $request->query('approval') === 'attention';

        $items = MaterialItem::query()->with(['type:id,code,name', 'category:id,name,spec_fields', 'storeVerifier:id,name', 'creator:id,name'])
            ->when($attention, fn ($q) => $q->whereIn('id', $attentionQuery()->select('id')))
            ->when($type, fn ($q) => $q->where('item_type_id', $type->id))
            ->when($category, fn ($q) => $q->where('category_id', $category->id))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereLike('name', '%' . $term . '%')
                ->orWhereLike('sku', '%' . $term . '%')->orWhereLike('supplier_article_no', '%' . $term . '%')->orWhereLike('sap_code', '%' . $term . '%')))
            ->orderBy('name')->paginate(25)->withQueryString();

        $perType = MaterialItem::query()->selectRaw('item_type_id, count(*) as total')->groupBy('item_type_id')->pluck('total', 'item_type_id');
        $perCategory = MaterialItem::query()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        return view('production-items.index', [
            'items' => $items, 'types' => $types, 'type' => $type, 'category' => $category, 'status' => $status, 'term' => $term,
            'perType' => $perType, 'perCategory' => $perCategory,
            'attention' => $attention, 'attentionCount' => $attentionQuery()->count(), 'approves' => $approves, 'approvalScope' => $scope,
            'approvalOn' => $this->approval->enabled(), 'canVerify' => $user->can('production_items.store_verify'),
            'totals' => ['all' => $perType->sum(), 'active' => MaterialItem::active()->count(), 'categories' => MaterialCategory::active()->count()],
            'canCreate' => $request->user()->can('production_items.create'),
            'canEdit' => $request->user()->can('production_items.edit'),
            'canSetup' => $request->user()->can('production_items.setup'),
        ]);
    }

    public function create(Request $request)
    {
        $item = new MaterialItem(['status' => 'active']);
        $category = MaterialCategory::active()->find((int) $request->query('category'));
        if ($category) {
            $item->category_id = $category->id;
            $item->item_type_id = $category->item_type_id;
            $item->stock_uom = $category->default_uom;
        }

        return view('production-items.form', $this->formData($item));
    }

    public function store(Request $request)
    {
        [$category, $data, $specs] = $this->validated($request);
        $signature = $this->items->signature($category, $specs, $data['supplier_article_no'] ?? null);
        $duplicates = $this->items->duplicates($signature);

        if ($duplicates->isNotEmpty() && ! $request->boolean('allow_duplicate')) {
            return back()->withInput()->with('duplicates', $duplicates->map(fn ($d) => ['sku' => $d->sku, 'name' => $d->name, 'id' => $d->id])->all())
                ->withErrors(['duplicate' => 'This item looks the same as one already in the master. Check it, or tick "Save anyway".']);
        }

        $state = $this->approval->startingState($request->user(), $category->item_type_id);

        $item = DB::transaction(function () use ($category, $data, $specs, $signature, $request, $state) {
            $item = $this->items->createItem($category, $data + $this->approval->stamp($state, $request->user()) + [
                'specs' => $specs, 'spec_signature' => $signature, 'status' => 'active',
                'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
            ]);
            $this->items->learn($category, $specs);

            return $item;
        });

        $this->history->record($item, $request->user(), 'created');
        if ($state === 'pending') {
            $this->approval->notifyApprovers($item, $request->user());
        }

        $note = $state === 'pending'
            ? ' It is waiting for approval by ' . ($this->approval->approversFor($category->item_type_id)->pluck('name')->implode(', ') ?: 'the approver') . ' and cannot be used until then.'
            : '';

        return redirect()->route('production_items.index', ['category' => $category->id])
            ->with('success', 'Item ' . $item->sku . ' created: ' . $item->name . '.' . $note);
    }

    public function edit(MaterialItem $item)
    {
        return view('production-items.form', $this->formData($item->load('category')) + ['history' => $item->logs()->with('user:id,name')->limit(30)->get()]);
    }

    public function update(Request $request, MaterialItem $item)
    {
        $request->merge(['category_id' => $item->category_id]);
        [$category, $data, $specs] = $this->validated($request);
        $signature = $this->items->signature($category, $specs, $data['supplier_article_no'] ?? null);
        $duplicates = $this->items->duplicates($signature, $item->id);

        if ($duplicates->isNotEmpty() && ! $request->boolean('allow_duplicate')) {
            return back()->withInput()->with('duplicates', $duplicates->map(fn ($d) => ['sku' => $d->sku, 'name' => $d->name, 'id' => $d->id])->all())
                ->withErrors(['duplicate' => 'This item looks the same as one already in the master. Check it, or tick "Save anyway".']);
        }

        $extra = [];
        $before = $this->history->snapshot($item);
        // A returned or waiting item goes (back) to the approver when its maker edits it.
        if ($item->approval_status !== 'approved') {
            $extra = $this->approval->stamp($this->approval->startingState($request->user(), $item->item_type_id), $request->user());
        } elseif ($this->approval->enabled() && ! $this->approval->isApprover($request->user(), $item->item_type_id)
            && ($item->spec_signature !== $signature || trim((string) $item->sap_code) !== trim((string) ($data['sap_code'] ?? '')))) {
            // An approved item whose identity changes (details, article no or SAP code) is checked again by an approver.
            $extra = $this->approval->stamp('pending', $request->user());
        }
        // Changed details are no longer what the Store checked.
        if ($item->spec_signature !== $signature && $item->store_verified_at) {
            $extra += ['store_verified_by' => null, 'store_verified_at' => null];
        }

        DB::transaction(function () use ($item, $category, $data, $specs, $signature, $request, $extra) {
            $item->update($data + $extra + ['specs' => $specs, 'spec_signature' => $signature, 'updated_by' => $request->user()->id]);
            $this->items->learn($category, $specs);
        });

        $item->refresh();
        $changes = $this->history->diff($before, $this->history->snapshot($item));
        $wasPending = $extra !== [] && $item->approval_status === 'pending';
        if ($changes !== [] || $wasPending) {
            $this->history->record($item, $request->user(), $wasPending ? 'edited_resubmitted' : 'edited', $changes);
        }
        if ($wasPending) {
            $this->approval->notifyApprovers($item, $request->user(), 'Item changed, waiting for approval');
        }
        $note = $item->approval_status === 'pending' ? ' Sent for approval.' : '';

        return redirect()->route('production_items.index', ['category' => $item->category_id])->with('success', 'Item ' . $item->sku . ' updated.' . $note);
    }

    public function toggle(Request $request, MaterialItem $item)
    {
        $item->update(['status' => $item->status === 'active' ? 'inactive' : 'active', 'updated_by' => $request->user()->id]);
        $this->history->record($item, $request->user(), $item->status === 'active' ? 'made_active' : 'made_inactive');

        return back()->with('success', $item->sku . ' is now ' . $item->status . '.');
    }

    public function approve(Request $request, MaterialItem $item)
    {
        $this->approval->approve($item, $request->user(), $request->input('note'));

        return back()->with('success', $item->sku . ' approved. It can now be used.');
    }

    public function sendBack(Request $request, MaterialItem $item)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write the reason, so the merchant knows what to fix.']);
        $this->approval->sendBack($item, $request->user(), $data['reason']);

        return back()->with('success', $item->sku . ' returned to ' . ($item->creator?->name ?? 'the merchant') . '.');
    }

    public function storeVerify(Request $request, MaterialItem $item)
    {
        abort_unless($item->approval_status === 'approved', 422, 'Only an approved item can be verified.');
        $item->update(['store_verified_by' => $request->user()->id, 'store_verified_at' => now()]);
        $this->history->record($item, $request->user(), 'store_verified');

        return back()->with('success', $item->sku . ' marked as Store verified.');
    }

    /** Items the BOM, Consumption Master and Store may pick: active and approved only. */
    public function search(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        return response()->json(MaterialItem::usable()->with('category:id,name,spec_fields')
            ->where(fn ($q) => $q->whereLike('name', '%' . $term . '%')->orWhereLike('sku', '%' . $term . '%')
                ->orWhereLike('sap_code', '%' . $term . '%')->orWhereLike('supplier_article_no', '%' . $term . '%'))
            ->orderBy('name')->limit(15)->get()->map(fn (MaterialItem $i) => [
                'id' => $i->id, 'sku' => $i->sku, 'name' => $i->name, 'category' => $i->category?->name,
                'sap_code' => $i->sap_code, 'uom' => $i->stock_uom, 'color' => $i->specs['color'] ?? null,
                'wastage' => $i->default_wastage !== null ? (float) $i->default_wastage : null,
            ])->all());
    }

    /** Live duplicate check while the form is being filled. */
    public function check(Request $request)
    {
        $category = MaterialCategory::find((int) $request->input('category_id'));
        if (! $category) {
            return response()->json(['duplicates' => []]);
        }
        $specs = $this->items->cleanSpecs($category, (array) $request->input('specs', []));
        $signature = $this->items->signature($category, $specs, $request->input('supplier_article_no'));

        return response()->json(['duplicates' => $this->items->duplicates($signature, (int) $request->input('except') ?: null)
            ->map(fn ($d) => ['sku' => $d->sku, 'name' => $d->name, 'url' => route('production_items.edit', $d)])->all()]);
    }

    public function export()
    {
        $rows = MaterialItem::with(['type:id,name', 'category:id,name,spec_fields'])->orderBy('sku')->get()->map(fn (MaterialItem $i) => [
            $i->sku, $i->type?->name, $i->category?->name, $i->name,
            collect($i->detailPairs())->map(fn ($p) => $p['label'] . ': ' . $p['value'])->implode('; '),
            $i->supplier_article_no, $i->sap_code, $i->stock_uom, $i->purchase_uom, $i->default_wastage, $i->safety_level, $i->standard_price,
            MaterialItem::STATUSES[$i->status] ?? $i->status,
        ])->all();

        return Excel::download(new VendorSheetExport('Production Items', ['Item Code', 'Item Type', 'Category', 'Name', 'Details', 'Supplier Article No', 'SAP Code', 'Stock Unit', 'Purchase Unit', 'Wastage %', 'Safety Level', 'Standard Price', 'Status'], $rows), 'production-items.xlsx');
    }

    public function template()
    {
        $example = ['Sewing Trim', 'Thread', 'Material: Polyester; Type: Spun; Tex: 27; Color: White', '', 'TH-27', '', 'Cone', '', '5', '', ''];

        return Excel::download(new VendorSheetExport('Items', self::IMPORT_HEADINGS, [$example], true), 'production-items-template.xlsx');
    }

    /** Whole file is checked first; if any row is wrong nothing is saved. */
    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120']], ['file.required' => 'Choose the Excel file first.']);

        $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, true, false);
        $head = collect(array_shift($sheet) ?? [])->map(fn ($h) => mb_strtolower(trim((string) $h)))->all();
        $col = fn (string $name) => array_search(mb_strtolower($name), $head, true);
        foreach (['Item Type', 'Category', 'Details'] as $required) {
            if ($col($required) === false) {
                return back()->withErrors(['file' => 'The file has no "' . $required . '" column. Download the template and use it.']);
            }
        }

        $categories = MaterialCategory::with('type')->active()->get();
        $errors = [];
        $ready = [];
        $seen = [];
        foreach ($sheet as $n => $row) {
            if (collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isEmpty()) {
                continue;
            }
            $line = $n + 2;
            $get = fn (string $name) => ($i = $col($name)) === false ? '' : trim((string) ($row[$i] ?? ''));

            $category = $categories->first(fn ($c) => mb_strtolower($c->name) === mb_strtolower($get('Category'))
                && (mb_strtolower($c->type->name) === mb_strtolower($get('Item Type')) || mb_strtolower($c->type->code) === mb_strtolower($get('Item Type'))));
            if (! $category) {
                $errors[] = "Row {$line}: Item Type + Category \"{$get('Item Type')} / {$get('Category')}\" is not in the master.";

                continue;
            }

            $labels = collect($category->fields())->mapWithKeys(fn ($f) => [mb_strtolower($f['label']) => $f['key'], mb_strtolower($f['key']) => $f['key']]);
            $input = [];
            foreach (array_filter(array_map('trim', explode(';', $get('Details')))) as $pair) {
                [$label, $value] = array_pad(explode(':', $pair, 2), 2, '');
                $key = $labels[mb_strtolower(trim($label))] ?? null;
                if ($key === null) {
                    $errors[] = "Row {$line}: \"" . trim($label) . "\" is not a detail field of {$category->name} (" . collect($category->fields())->pluck("label")->implode(", ") . ').';

                    continue 2;
                }
                $input[$key] = trim($value);
            }
            $specs = $this->items->cleanSpecs($category, $input);
            if ($specs === []) {
                $errors[] = "Row {$line}: fill at least one detail.";

                continue;
            }
            foreach (['Wastage %' => 100, 'Safety Level' => null, 'Standard Price' => null] as $label => $max) {
                if ($get($label) !== '' && (! is_numeric($get($label)) || (float) $get($label) < 0 || ($max && (float) $get($label) > $max))) {
                    $errors[] = "Row {$line}: {$label} must be a number" . ($max ? " from 0 to {$max}" : ' of 0 or more') . '.';

                    continue 2;
                }
            }

            $signature = $this->items->signature($category, $specs, $get('Supplier Article No'));
            if (isset($seen[$signature]) || $this->items->duplicates($signature)->isNotEmpty()) {
                $errors[] = "Row {$line}: already in the master (or repeated in this file). Remove it.";

                continue;
            }
            $seen[$signature] = true;
            $name = $get('Name');
            $ready[] = [$category, [
                'name' => $name !== '' ? mb_substr($name, 0, 255) : $this->items->nameFor($category, $specs), 'name_is_custom' => $name !== '',
                'supplier_article_no' => $get('Supplier Article No') ?: null, 'sap_code' => $get('SAP Code') ?: null,
                'stock_uom' => UomOptions::canonical($get('Stock Unit')) ?: $category->default_uom, 'purchase_uom' => UomOptions::canonical($get('Purchase Unit')) ?: null,
                'default_wastage' => $get('Wastage %') !== '' ? (float) $get('Wastage %') : null,
                'safety_level' => $get('Safety Level') !== '' ? (float) $get('Safety Level') : null,
                'standard_price' => $get('Standard Price') !== '' ? (float) $get('Standard Price') : null,
                'specs' => $specs, 'spec_signature' => $signature, 'status' => 'active',
                'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
            ]];
        }

        if ($errors !== []) {
            return back()->with('import_errors', array_slice($errors, 0, 25))->withErrors(['file' => count($errors) . ' problem(s) found. Nothing was imported. Fix the file and upload again.']);
        }
        if ($ready === []) {
            return back()->withErrors(['file' => 'The file has no item rows.']);
        }

        $made = [];
        DB::transaction(function () use ($ready, $request, &$made) {
            foreach ($ready as [$category, $attributes]) {
                $made[] = $item = $this->items->createItem($category, $attributes);
                $this->items->learn($category, $attributes['specs']);
                $this->history->record($item, $request->user(), 'created', ['Source' => ['', 'Excel import']]);
            }
        });
        foreach ($made as $item) {
            if ($item->approval_status === 'pending') {
                $this->approval->notifyApprovers($item, $request->user());
            }
        }

        return redirect()->route('production_items.index')->with('success', count($ready) . ' item(s) imported.');
    }

    /** @return array{0: MaterialCategory, 1: array<string, mixed>, 2: array<string, string>} */
    private function validated(Request $request): array
    {
        $request->validate([
            'category_id' => ['required', 'integer', 'exists:material_categories,id'],
            'specs' => ['nullable', 'array'],
            'name' => ['nullable', 'string', 'max:255'],
            'supplier_article_no' => ['nullable', 'string', 'max:80'],
            'sap_code' => ['nullable', 'string', 'max:60'],
            'stock_uom' => ['nullable', 'string', 'max:20'],
            'purchase_uom' => ['nullable', 'string', 'max:20'],
            'uom_conversion' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'default_wastage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'safety_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'standard_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], ['category_id.required' => 'Choose the Item Type and Category first.']);

        $category = MaterialCategory::findOrFail((int) $request->input('category_id'));
        $specs = $this->items->cleanSpecs($category, (array) $request->input('specs', []));
        if ($specs === [] && trim((string) $request->input('supplier_article_no')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['specs' => 'Fill at least one detail, so the item can be told apart.']);
        }

        $custom = $request->boolean('name_is_custom') && trim((string) $request->input('name')) !== '';
        $data = [
            'name' => $custom ? trim((string) $request->input('name')) : $this->items->nameFor($category, $specs),
            'name_is_custom' => $custom,
            'supplier_article_no' => trim((string) $request->input('supplier_article_no')) ?: null,
            'sap_code' => trim((string) $request->input('sap_code')) ?: null,
            'stock_uom' => UomOptions::canonical($request->input('stock_uom')) ?: $category->default_uom,
            'purchase_uom' => UomOptions::canonical($request->input('purchase_uom')) ?: null,
            'uom_conversion' => $request->filled('purchase_uom') ? ($request->input('uom_conversion') ?: null) : null,
            'default_wastage' => $request->input('default_wastage') ?: null,
            'safety_level' => $request->input('safety_level') ?: null,
            'standard_price' => $request->input('standard_price') ?: null,
            'remarks' => trim((string) $request->input('remarks')) ?: null,
        ];

        return [$category, $data, $specs];
    }

    private function formData(MaterialItem $item): array
    {
        $types = MaterialItemType::active()->with(['categories' => fn ($q) => $q->active()])->orderBy('sort_order')->get();
        $catalog = $types->map(fn ($t) => [
            'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'description' => $t->description,
            'categories' => $t->categories->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'short' => $c->short_code, 'uom' => $c->default_uom, 'examples' => $c->examples,
                'fields' => $c->fields(), 'suggest' => $this->items->suggestions($c),
            ])->values(),
        ])->values();

        return [
            'item' => $item, 'catalog' => $catalog, 'uoms' => array_values(array_unique(array_merge(UomOptions::STANDARD, ['Gross', 'Ream']))),
            'editing' => $item->exists, 'duplicates' => session('duplicates', []),
            'approvalOn' => $this->approval->enabled(), 'isApprover' => $this->approval->approvesAny(auth()->user()),
        ];
    }
}
