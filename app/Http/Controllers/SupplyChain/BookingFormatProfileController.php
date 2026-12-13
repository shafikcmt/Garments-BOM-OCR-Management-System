<?php

namespace App\Http\Controllers\SupplyChain;

use App\Http\Controllers\Controller;
use App\Models\BookingFormatProfile;
use App\Support\BookingFormat;
use Illuminate\Http\Request;

/** Supply Chain sets up how the PO sheet looks for a supplier (header names, Size / Length, extra columns). */
class BookingFormatProfileController extends Controller
{
    public function index()
    {
        return view('supply-chain.format-profiles.index', [
            'profiles' => BookingFormatProfile::orderBy('name')->get(),
            'columns' => BookingFormat::COLUMNS,
            'headers' => BookingFormat::HEADERS,
            // Supplier names to pick from: the Work Sheet vendors plus the Supplier master.
            'itemNames' => (fn () => $this->dropdownOptions('item'))->call(app(BookingController::class)),
            'supplierNames' => (fn () => $this->dropdownOptions('vendor'))->call(app(BookingController::class))
                ->merge(\App\Models\Supplier::query()->whereNotNull('supplier_name')->orderBy('supplier_name')->pluck('supplier_name'))
                ->map(fn ($n) => trim((string) $n))->filter()->unique(fn ($n) => mb_strtolower($n))->sort()->values(),
        ]);
    }

    public function store(Request $request)
    {
        BookingFormatProfile::create($this->validated($request));

        return back()->with('success', 'PO format saved.');
    }

    public function update(Request $request, BookingFormatProfile $profile)
    {
        $profile->update($this->validated($request));

        return back()->with('success', 'PO format updated.');
    }

    public function destroy(BookingFormatProfile $profile)
    {
        $profile->delete();

        return back()->with('success', 'PO format deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'vendor_name' => ['nullable', 'string', 'max:255', 'required_without:item_name'],
            'item_name' => ['nullable', 'string', 'max:255', 'required_without:vendor_name'],
            'column_labels' => ['nullable', 'array'],
            'column_labels.*' => ['nullable', 'string', 'max:40'],
            'header_labels' => ['nullable', 'array'],
            'header_labels.*' => ['nullable', 'string', 'max:40'],
            'extra_columns' => ['nullable', 'array', 'max:4'],
            'extra_columns.*.label' => ['nullable', 'string', 'max:30'],
            'extra_columns.*.value' => ['nullable', 'string', 'max:100'],
            'extra_headers' => ['nullable', 'array', 'max:6'],
            'extra_headers.*.label' => ['nullable', 'string', 'max:40'],
            'extra_headers.*.value' => ['nullable', 'string', 'max:255'],
        ]);

        $clean = fn ($map, $allowed) => collect($map ?? [])->only(array_keys($allowed))->map(fn ($v) => trim((string) $v))->filter()->all();
        $rows = fn ($list) => collect($list ?? [])->filter(fn ($r) => trim((string) ($r['label'] ?? '')) !== '')->values()->all();

        return [
            'name' => trim($data['name']),
            'vendor_name' => trim((string) ($data['vendor_name'] ?? '')) ?: null,
            'item_name' => trim((string) ($data['item_name'] ?? '')) ?: null,
            'is_active' => $request->boolean('is_active'),
            'split_size_length' => $request->boolean('split_size_length'),
            'column_labels' => $clean($data['column_labels'] ?? [], BookingFormat::COLUMNS),
            'header_labels' => $clean($data['header_labels'] ?? [], BookingFormat::HEADERS),
            'extra_columns' => $rows($data['extra_columns'] ?? []),
            'extra_headers' => $rows($data['extra_headers'] ?? []),
        ];
    }
}
