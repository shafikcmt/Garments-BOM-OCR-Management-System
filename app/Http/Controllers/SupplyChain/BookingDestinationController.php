<?php

namespace App\Http\Controllers\SupplyChain;

use App\Http\Controllers\Controller;
use App\Models\BookingDeliveryDestination;
use App\Support\Concerns\ScopesToAssignedBuyers;
use Illuminate\Http\Request;

/**
 * Supply Chain keeps the Bill To / Ship To places used on bookings, per buyer.
 *
 * A user limited to some buyers sees and changes only those buyers' places. Places for
 * all buyers are shown to them read-only, because a change there reaches every buyer's PO.
 */
class BookingDestinationController extends Controller
{
    use ScopesToAssignedBuyers;

    public function index(Request $request)
    {
        $destinations = BookingDeliveryDestination::query()
            ->with('buyer')
            ->tap(fn ($q) => $this->applyBuyerScopeToFiles($q))
            ->when($request->filled('buyer_id'), fn ($q) => $q->where('buyer_id', (int) $request->input('buyer_id')))
            ->when($request->input('kind') && in_array($request->input('kind'), ['bill_to', 'ship_to'], true), fn ($q) => $q->where('kind', $request->input('kind')))
            ->orderBy('kind')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        return view('supply-chain.destinations.index', [
            'destinations' => $destinations,
            'buyers' => $this->scopedBuyersQuery()->orderBy('buyer_name')->get(['id', 'buyer_name']),
            'canManageAllBuyers' => ! $request->user()->isBuyerConfined(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertMayManageBuyerSetting($data['buyer_id']);
        BookingDeliveryDestination::create($data + ['sort_order' => 50]);

        return back()->with('success', 'Destination saved.');
    }

    public function update(Request $request, BookingDeliveryDestination $destination)
    {
        $this->assertMayManageBuyerSetting($destination->buyer_id);
        $data = $this->validated($request);
        $this->assertMayManageBuyerSetting($data['buyer_id']);
        $destination->update($data);

        return back()->with('success', 'Destination updated.');
    }

    public function destroy(BookingDeliveryDestination $destination)
    {
        $this->assertMayManageBuyerSetting($destination->buyer_id);
        $destination->delete();

        return back()->with('success', 'Destination deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'buyer_id' => [$request->user()->isBuyerConfined() ? 'required' : 'nullable', 'integer', 'exists:buyers,id'],
            'kind' => ['required', 'in:ship_to,bill_to'],
            'title' => ['required', 'string', 'max:255'],
            'details' => ['required', 'string', 'max:2000'],
        ], ['buyer_id.required' => 'Select a buyer.']);

        return [
            'buyer_id' => $data['buyer_id'] ?? null,
            'kind' => $data['kind'],
            'title' => trim($data['title']),
            'details' => trim($data['details']),
            'is_active' => true,
        ];
    }
}
