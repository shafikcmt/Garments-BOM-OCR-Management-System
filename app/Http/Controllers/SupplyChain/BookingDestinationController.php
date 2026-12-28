<?php

namespace App\Http\Controllers\SupplyChain;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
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
        $user = $request->user();
        $confined = $user->isBuyerConfined();
        $buyerIds = $confined ? $user->scopedBuyerIds() : [];

        $destinations = BookingDeliveryDestination::query()
            ->with('buyer')
            ->when($confined, fn ($q) => $q->where(fn ($w) => $w->whereNull('buyer_id')->orWhereIn('buyer_id', $buyerIds)))
            ->when($request->filled('buyer_id'), fn ($q) => $q->where('buyer_id', (int) $request->input('buyer_id')))
            ->when($request->input('kind') && in_array($request->input('kind'), ['bill_to', 'ship_to'], true), fn ($q) => $q->where('kind', $request->input('kind')))
            ->orderBy('kind')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        return view('supply-chain.destinations.index', [
            'destinations' => $destinations,
            'buyers' => Buyer::when($confined, fn ($q) => $q->whereIn('id', $buyerIds))->orderBy('buyer_name')->get(['id', 'buyer_name']),
            'canManageAllBuyers' => ! $confined,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertMayManage($data['buyer_id']);
        BookingDeliveryDestination::create($data + ['sort_order' => 50]);

        return back()->with('success', 'Destination saved.');
    }

    public function update(Request $request, BookingDeliveryDestination $destination)
    {
        $this->assertMayManage($destination->buyer_id);
        $data = $this->validated($request);
        $this->assertMayManage($data['buyer_id']);
        $destination->update($data);

        return back()->with('success', 'Destination updated.');
    }

    public function destroy(BookingDeliveryDestination $destination)
    {
        $this->assertMayManage($destination->buyer_id);
        $destination->delete();

        return back()->with('success', 'Destination deleted.');
    }

    private function assertMayManage(int|string|null $buyerId): void
    {
        $buyerId = $buyerId === null ? null : (int) $buyerId;

        abort_if($buyerId === null && auth()->user()->isBuyerConfined(), 403, 'Only a user with access to all buyers can change a Bill To / Ship To for all buyers.');
        $this->assertBuyerAccess($buyerId);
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
