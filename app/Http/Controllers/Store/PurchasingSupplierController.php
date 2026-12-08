<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\GeneralStockSupplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suppliers, from the General Stock Purchasing desk. The same list as
 * General Stock > Setup > Suppliers (general_stock_suppliers); this page lets
 * Supply Chain General add and correct a supplier's contact details without
 * the Store setup right. Suppliers typed on a Comparative Statement are saved
 * to the same list (ComparativeStatementService).
 */
class PurchasingSupplierController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));

        $suppliers = GeneralStockSupplier::query()
            ->withCount('purchases')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereLike('name', '%'.$q.'%')
                ->orWhereLike('contact_person', '%'.$q.'%')
                ->orWhereLike('phone', '%'.$q.'%')
                ->orWhereLike('address', '%'.$q.'%')))
            ->orderBy('name')
            ->paginate(40)
            ->withQueryString();

        return view('store.purchasing.suppliers', ['suppliers' => $suppliers, 'q' => $q]);
    }

    /** One supplier: contact details and everything bought from it (read-only). */
    public function show(GeneralStockSupplier $supplier)
    {
        [$purchases, $summary] = $supplier->purchaseHistory();

        return view('store.stock.supplier-detail', [
            'supplier' => $supplier,
            'purchases' => $purchases,
            'summary' => $summary,
            'canEdit' => false,
            'backUrl' => route('store.purchasing.suppliers.index'),
            'backLabel' => 'Suppliers',
            'crumbs' => [['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'Suppliers', 'url' => route('store.purchasing.suppliers.index')]],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertNameFree($data['name'], null);

        GeneralStockSupplier::create($data + ['created_by' => $request->user()->id, 'is_active' => true]);

        return back()->with('success', 'Supplier "'.$data['name'].'" added.');
    }

    public function update(Request $request, GeneralStockSupplier $supplier)
    {
        $data = $this->validated($request);
        $this->assertNameFree($data['name'], $supplier->id);

        $supplier->update($data + ['is_active' => $request->boolean('is_active', true)]);

        return back()->with('success', 'Supplier "'.$supplier->name.'" updated.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
        ], [], ['name' => 'supplier name']);

        $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']));

        return $data;
    }

    /** Case-insensitive on every engine; a removed supplier's name can be used again. */
    private function assertNameFree(string $name, ?int $ignoreId): void
    {
        $taken = GeneralStockSupplier::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'This supplier is already in the list.']);
        }
    }
}
