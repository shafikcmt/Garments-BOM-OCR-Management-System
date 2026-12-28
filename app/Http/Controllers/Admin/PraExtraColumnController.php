<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExcelHeader;
use App\Models\PraExtraColumn;
use App\Support\Concerns\ScopesToAssignedBuyers;
use Illuminate\Http\Request;

/** Admin > PRA Extra Columns: add a column such as "Consolidator PI" to the PRA sheet, for all buyers or one. */
class PraExtraColumnController extends Controller
{
    use ScopesToAssignedBuyers;

    public function index()
    {
        return view('admin.pra-extra-columns.index', [
            'columns' => PraExtraColumn::with(['buyer', 'header'])->tap(fn ($q) => $this->applyBuyerScopeToFiles($q))->orderBy('sort_order')->orderBy('id')->get(),
            'buyers' => $this->scopedBuyersQuery()->orderBy('buyer_name')->get(['id', 'buyer_name']),
            'canManageAllBuyers' => ! auth()->user()->isBuyerConfined(),
            'headers' => ExcelHeader::where('is_active', true)->orderBy('header_name')->get(['id', 'header_name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertMayManageBuyerSetting($data['buyer_id']);
        PraExtraColumn::create($data);

        return back()->with('success', 'PRA column added.');
    }

    public function update(Request $request, PraExtraColumn $column)
    {
        $this->assertMayManageBuyerSetting($column->buyer_id);
        $data = $this->validated($request);
        $this->assertMayManageBuyerSetting($data['buyer_id']);
        $column->update($data);

        return back()->with('success', 'PRA column updated.');
    }

    public function destroy(PraExtraColumn $column)
    {
        $this->assertMayManageBuyerSetting($column->buyer_id);
        $column->delete();

        return back()->with('success', 'PRA column deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'buyer_id' => [$request->user()->isBuyerConfined() ? 'required' : 'nullable', 'integer', 'exists:buyers,id'],
            'header_id' => ['required', 'integer', 'exists:excel_headers,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['buyer_id.required' => 'Select a buyer.']);

        return [
            'label' => trim($data['label']),
            'buyer_id' => $data['buyer_id'] ?? null,
            'header_id' => $data['header_id'],
            'sort_order' => $data['sort_order'] ?? 50,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
