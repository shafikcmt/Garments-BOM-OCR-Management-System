<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\ExcelHeader;
use App\Models\PraExtraColumn;
use Illuminate\Http\Request;

/** Admin > PRA Extra Columns: add a column such as "Consolidator PI" to the PRA sheet, for all buyers or one. */
class PraExtraColumnController extends Controller
{
    public function index()
    {
        return view('admin.pra-extra-columns.index', [
            'columns' => PraExtraColumn::with(['buyer', 'header'])->orderBy('sort_order')->orderBy('id')->get(),
            'buyers' => Buyer::orderBy('buyer_name')->get(['id', 'buyer_name']),
            'headers' => ExcelHeader::where('is_active', true)->orderBy('header_name')->get(['id', 'header_name']),
        ]);
    }

    public function store(Request $request)
    {
        PraExtraColumn::create($this->validated($request));

        return back()->with('success', 'PRA column added.');
    }

    public function update(Request $request, PraExtraColumn $column)
    {
        $column->update($this->validated($request));

        return back()->with('success', 'PRA column updated.');
    }

    public function destroy(PraExtraColumn $column)
    {
        $column->delete();

        return back()->with('success', 'PRA column deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'buyer_id' => ['nullable', 'integer', 'exists:buyers,id'],
            'header_id' => ['required', 'integer', 'exists:excel_headers,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        return [
            'label' => trim($data['label']),
            'buyer_id' => $data['buyer_id'] ?? null,
            'header_id' => $data['header_id'],
            'sort_order' => $data['sort_order'] ?? 50,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
