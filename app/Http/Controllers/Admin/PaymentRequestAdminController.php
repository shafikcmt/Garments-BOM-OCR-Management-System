<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentRequest;
use Illuminate\Http\Request;

/**
 * Admin's own list of every Payment Request (PRA), whoever made it and whatever its status.
 * Admin does not hold the Supply Chain role, so the Supply Chain list is closed to them; this
 * screen is where a leftover Draft, Cancelled or Rejected PRA is found and deleted
 * (deleting itself stays in the Supply Chain controller's destroy(), unchanged).
 */
class PaymentRequestAdminController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $requests = PaymentRequest::query()
            ->with('createdBy:id,name')
            ->when($filters['status'] ?? null, function ($q, $status) {
                $status === 'deletable'
                    ? $q->whereIn('status', ['preview', 'draft', PaymentRequest::STATUS_CANCELLED, PaymentRequest::STATUS_REJECTED])
                    : $q->where('status', $status);
            })
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('request_no', "%{$s}%")
                ->orWhereLike('supplier_name', "%{$s}%")
                ->orWhereLike('buyer_name', "%{$s}%")))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.payment-requests.index', [
            'requests' => $requests,
            'filters' => $filters,
        ]);
    }
}
