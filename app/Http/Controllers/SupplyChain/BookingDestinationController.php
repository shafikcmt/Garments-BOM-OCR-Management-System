<?php

namespace App\Http\Controllers\SupplyChain;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\BookingDeliveryDestination;
use Illuminate\Http\Request;

/** Supply Chain keeps the Bill To / Ship To places used on bookings, per buyer. */
class BookingDestinationController extends Controller
{
    public function index(Request $request)
    {
        $destinations = BookingDeliveryDestination::query()
            ->with('buyer')
            ->when($request->filled('buyer_id'), fn ($q) => $q->where('buyer_id', (int) $request->input('buyer_id')))
            ->when($request->input('kind') && in_array($request->input('kind'), ['bill_to', 'ship_to'], true), fn ($q) => $q->where('kind', $request->input('kind')))
            ->orderBy('kind')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        return view('supply-chain.destinations.index', [
            'destinations' => $destinations,
            'buyers' => Buyer::orderBy('buyer_name')->get(['id', 'buyer_name']),
        ]);
    }

    public function store(Request $request)
    {
        BookingDeliveryDestination::create($this->validated($request) + ['sort_order' => 50]);

        return back()->with('success', 'Destination saved.');
    }

    public function update(Request $request, BookingDeliveryDestination $destination)
    {
        $destination->update($this->validated($request));

        return back()->with('success', 'Destination updated.');
    }

    public function destroy(BookingDeliveryDestination $destination)
    {
        $destination->delete();

        return back()->with('success', 'Destination deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'buyer_id' => ['nullable', 'integer', 'exists:buyers,id'],
            'kind' => ['required', 'in:ship_to,bill_to'],
            'title' => ['required', 'string', 'max:255'],
            'details' => ['required', 'string', 'max:2000'],
        ]);

        return [
            'buyer_id' => $data['buyer_id'] ?? null,
            'kind' => $data['kind'],
            'title' => trim($data['title']),
            'details' => trim($data['details']),
            'is_active' => true,
        ];
    }
}
