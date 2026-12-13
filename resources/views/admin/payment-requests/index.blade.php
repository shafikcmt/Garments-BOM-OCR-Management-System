@extends('layouts.app')

@section('title', 'Payment Requests (Admin)')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Admin', 'url' => route('admin.dashboard')],
        ['label' => 'Payment Requests'],
    ]" />

    <div class="app-hero-card p-4 mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="app-stat-icon" style="width:46px;height:46px;border-radius:15px;font-size:20px;"><i class="bi bi-cash-coin" aria-hidden="true"></i></span>
            <div>
                <div class="app-hero-eyebrow">Admin / PRA</div>
                <h3 class="app-hero-title mb-0">Payment Requests</h3>
                <div class="small text-muted">Every PRA, whoever made it. A Draft, Cancelled or Rejected one can be deleted here.</div>
            </div>
        </div>
    </div>

    <x-flash />

    <div class="card border-0 shadow-sm" style="border-radius:var(--gx-radius);">
        <div class="card-body p-4">
            <form method="GET" class="row g-2 mb-3 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small" for="status">Status</label>
                    <select name="status" id="status" class="form-select">
                        <option value="">All</option>
                        <option value="deletable" @selected(($filters['status'] ?? '') === 'deletable')>Can be deleted (Draft, Cancelled, Rejected)</option>
                        @foreach(['preview' => 'Preview', 'draft' => 'Draft', 'pending_check' => 'Pending check', 'pending_approval' => 'Pending approval', 'approved' => 'Approved', 'pending_completion' => 'Pending completion', 'completed' => 'Completed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small" for="search">Search</label>
                    <input type="text" name="search" id="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="PRA number, supplier or buyer">
                </div>
                <div class="col-12 col-md-4 d-flex gap-2">
                    <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                    @if(array_filter($filters))
                        <a href="{{ route('admin.payment_requests.index') }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </div>
            </form>

            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr class="text-muted small text-uppercase">
                            <th>PRA No</th><th>Supplier</th><th>Buyer</th><th class="text-end">Total PI Amount</th><th>Status</th><th>Created By</th><th>Created At</th><th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($requests as $pra)
                            <tr>
                                <td class="fw-semibold">{{ $pra->request_no }}</td>
                                <td>{{ $pra->supplier_name ?: '-' }}</td>
                                <td>{{ $pra->buyer_name ?: '-' }}</td>
                                <td class="text-end">{{ number_format((float) $pra->total_pi_amount, 2) }}</td>
                                <td><span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">{{ ucfirst(str_replace('_', ' ', (string) $pra->status)) }}</span></td>
                                <td>{{ $pra->createdBy?->name ?: '-' }}</td>
                                <td>{{ $pra->created_at?->format('Y-m-d H:i') }}</td>
                                <td class="text-end text-nowrap">
                                    @if($pra->canBeDeleted())
                                        <form method="POST" action="{{ route('admin.payment_requests.destroy', $pra) }}" class="d-inline" onsubmit="return confirm('Delete {{ $pra->request_no }} permanently? This cannot be undone.');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                                        </form>
                                    @else
                                        <span class="small text-muted">In approval or done</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No payment requests found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $requests->links() }}</div>
        </div>
    </div>
</div>
@endsection
