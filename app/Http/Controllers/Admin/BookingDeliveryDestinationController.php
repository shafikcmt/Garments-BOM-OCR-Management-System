<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingDeliveryDestination;
use Illuminate\Http\Request;

class BookingDeliveryDestinationController extends Controller
{
    public function index(Request $request)
    {
        $destinations = BookingDeliveryDestination::query()
            ->with('buyer')
            ->when($request->filled('buyer_id'), fn ($q) => $q->where('buyer_id', (int) $request->input('buyer_id')))
            ->when(in_array($request->input('kind'), ['bill_to', 'ship_to'], true), fn ($q) => $q->where('kind', $request->input('kind')))
            ->orderBy('kind')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->paginate(15)
            ->withQueryString();

        return view('admin.booking-delivery-destinations.index', [
            'destinations' => $destinations,
            'buyers' => \App\Models\Buyer::orderBy('buyer_name')->get(['id', 'buyer_name']),
        ]);
    }

    public function create()
    {
        return view('admin.booking-delivery-destinations.create', ['buyers' => \App\Models\Buyer::orderBy('buyer_name')->get(['id', 'buyer_name'])]);
    }

    public function store(Request $request)
    {
        BookingDeliveryDestination::create($this->validatedData($request));

        return redirect()
            ->route('admin.booking-delivery-destinations.index')
            ->with('success', 'Bill To / Ship To created successfully.');
    }

    public function edit(BookingDeliveryDestination $bookingDeliveryDestination)
    {
        return view('admin.booking-delivery-destinations.edit', [
            'destination' => $bookingDeliveryDestination,
            'buyers' => \App\Models\Buyer::orderBy('buyer_name')->get(['id', 'buyer_name']),
        ]);
    }

    public function update(Request $request, BookingDeliveryDestination $bookingDeliveryDestination)
    {
        $bookingDeliveryDestination->update($this->validatedData($request));

        return redirect()
            ->route('admin.booking-delivery-destinations.index')
            ->with('success', 'Bill To / Ship To updated successfully.');
    }

    public function destroy(BookingDeliveryDestination $bookingDeliveryDestination)
    {
        $bookingDeliveryDestination->delete();

        return redirect()
            ->route('admin.booking-delivery-destinations.index')
            ->with('success', 'Bill To / Ship To deleted successfully.');
    }

    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'buyer_id' => ['nullable', 'integer', 'exists:buyers,id'],
            'kind' => ['required', 'in:ship_to,bill_to'],
            'title' => ['required', 'string', 'max:255'],
            'details' => ['required', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['buyer_id'] = $data['buyer_id'] ?? null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
