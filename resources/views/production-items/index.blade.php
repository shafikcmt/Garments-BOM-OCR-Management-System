@extends('layouts.app')

@section('title', 'Material Items')

@section('styles')
<style>
    .pim-stat { border:1px solid #e3e8f4; border-radius:14px; background:#fff; padding:14px 18px; }
    .pim-stat .n { font-size:26px; font-weight:700; color:#0f1b4d; line-height:1.1; }
    .pim-stat .l { font-size:12px; color:#6b7691; text-transform:uppercase; letter-spacing:.04em; }
    .pim-pills { display:flex; flex-wrap:wrap; gap:8px; }
    .pim-pill { display:inline-flex; align-items:center; gap:8px; padding:8px 16px; border-radius:999px; border:1px solid #d9e0f0; background:#fff; color:#1f2a4d; font-weight:600; font-size:14px; text-decoration:none; }
    .pim-pill:hover { border-color:#2f5fe3; color:#2f5fe3; }
    .pim-pill.is-on { background:#2f5fe3; border-color:#2f5fe3; color:#fff; }
    .pim-pill .c { font-size:12px; font-weight:700; padding:1px 8px; border-radius:999px; background:#eef2fb; color:#4b5778; }
    .pim-pill.is-on .c { background:rgba(255,255,255,.22); color:#fff; }
    .pim-chip { display:inline-block; padding:5px 12px; border-radius:8px; border:1px solid #e3e8f4; background:#f7f9fe; color:#3b4768; font-size:13px; text-decoration:none; }
    .pim-chip:hover { border-color:#2f5fe3; color:#2f5fe3; }
    .pim-chip.is-on { background:#e8eefc; border-color:#2f5fe3; color:#1d46b8; font-weight:600; }
    .pim-sku { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:12.5px; background:#eef2fb; color:#1d2a52; border-radius:6px; padding:3px 8px; white-space:nowrap; }
    .pim-spec { display:inline-block; font-size:12px; color:#52607f; background:#f3f5fa; border-radius:6px; padding:1px 8px; margin:2px 4px 0 0; }
    .pim-spec b { font-weight:600; color:#8a94ad; margin-right:3px; }
    .pim-attn { border-color:#f1c46b; background:#fff8e6; color:#8a5a00; }
    .pim-empty { text-align:center; padding:56px 16px; color:#6b7691; }
    .pim-empty .big { font-size:44px; color:#b6c2e2; }
</style>
@endsection

@section('content')
<div class="container-fluid">
    <x-page-header icon="tags" eyebrow="Buyer / Style Stock" title="Material Items"
                   copy="One master list of fabric, trims, packing and interlining. Every item gets a fixed code.">
        <x-slot:actions>
            @if($canCreate)
                <a href="{{ route('production_items.create', array_filter(['category' => $category?->id])) }}" class="btn btn-primary d-inline-flex align-items-center gap-2"><i class="bi bi-plus-lg" aria-hidden="true"></i>Add Item</a>
                <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#pimImport"><i class="bi bi-upload" aria-hidden="true"></i>Import</button>
            @endif
            <a href="{{ route('production_items.export') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-download" aria-hidden="true"></i>Export</a>
            @if($canSetup)
                <a href="{{ route('production_items.setup') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-sliders" aria-hidden="true"></i>Types &amp; Categories</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @if(session('import_errors'))
        <div class="alert alert-warning"><div class="fw-semibold mb-1">Fix these rows and upload again:</div>
            <ul class="mb-0 ps-3 small">@foreach(session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if($canCreate)
    <div class="collapse mb-3" id="pimImport">
        <x-card title="Import items from Excel">
            <form method="POST" action="{{ route('production_items.import') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-6">
                    <label class="form-label small mb-1" for="pimFile">Excel file</label>
                    <input id="pimFile" type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                    <div class="form-text">In <b>Details</b> write <i>Label: value; Label: value</i>, for example <i>Material: Polyester; Type: Spun; Color: White</i>. If one row is wrong, nothing is imported.</div>
                </div>
                <div class="col-auto d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Import Items</button>
                    <a href="{{ route('production_items.template') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Template</a>
                </div>
            </form>
        </x-card>
    </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="pim-stat"><div class="n">{{ number_format($totals['all']) }}</div><div class="l">Items</div></div></div>
        <div class="col-6 col-md-3"><div class="pim-stat"><div class="n text-success">{{ number_format($totals['active']) }}</div><div class="l">Active</div></div></div>
        <div class="col-6 col-md-3"><div class="pim-stat"><div class="n">{{ $types->count() }}</div><div class="l">Item types</div></div></div>
        <div class="col-6 col-md-3"><div class="pim-stat"><div class="n">{{ $totals['categories'] }}</div><div class="l">Categories</div></div></div>
    </div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="pim-pills mb-3">
            <a href="{{ route('production_items.index', array_filter(['q' => $term, 'status' => $status])) }}" class="pim-pill {{ $type ? '' : 'is-on' }}">All <span class="c">{{ $totals['all'] }}</span></a>
            @foreach($types as $t)
                <a href="{{ route('production_items.index', array_filter(['type' => $t->code, 'q' => $term, 'status' => $status])) }}" class="pim-pill {{ $type?->id === $t->id ? 'is-on' : '' }}">{{ $t->name }} <span class="c">{{ $perType[$t->id] ?? 0 }}</span></a>
            @endforeach
            @if($attentionCount > 0 || $attention)
                <a href="{{ route('production_items.index', ['approval' => 'attention']) }}" class="pim-pill pim-attn {{ $attention ? 'is-on' : '' }}"><i class="bi bi-bell" aria-hidden="true"></i>Needs attention <span class="c">{{ $attentionCount }}</span></a>
            @endif
        </div>
        @if($type)
            <div class="d-flex flex-wrap gap-2 mb-3">
                <a href="{{ route('production_items.index', array_filter(['type' => $type->code, 'q' => $term, 'status' => $status])) }}" class="pim-chip {{ $category ? '' : 'is-on' }}">All {{ $type->name }}</a>
                @foreach($type->categories as $c)
                    <a href="{{ route('production_items.index', array_filter(['type' => $type->code, 'category' => $c->id, 'q' => $term, 'status' => $status])) }}" class="pim-chip {{ $category?->id === $c->id ? 'is-on' : '' }}">{{ $c->name }} <span class="text-muted">{{ $perCategory[$c->id] ?? 0 }}</span></a>
                @endforeach
            </div>
        @endif
        <form method="GET" class="row g-2">
            @if($type)<input type="hidden" name="type" value="{{ $type->code }}">@endif
            @if($category)<input type="hidden" name="category" value="{{ $category->id }}">@endif
            <div class="col-md-6"><input type="search" name="q" value="{{ $term }}" class="form-control" placeholder="Search by name, item code, supplier article no or SAP code"></div>
            <div class="col-md-2">
                <select name="status" class="form-select" aria-label="Status">
                    <option value="">Any status</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                <a href="{{ route('production_items.index') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div></div>

    <div class="card border-0 shadow-sm">
        @if($items->isEmpty())
            <div class="pim-empty">
                <div class="big"><i class="bi bi-tags" aria-hidden="true"></i></div>
                <div class="fw-semibold fs-5 text-dark mt-2">{{ $totals['all'] === 0 ? 'No items yet' : 'No item matches this filter' }}</div>
                <p class="mb-3">{{ $totals['all'] === 0 ? 'Add the first item, or import a list from Excel.' : 'Try another category or clear the search.' }}</p>
                @if($canCreate)<a href="{{ route('production_items.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Item</a>@endif
            </div>
        @else
            <div class="table-responsive">
                <table class="gx-table-modern table gx-table align-middle mb-0">
                    <thead class="table-light"><tr><th style="width:130px">Item Code</th><th>Item</th><th>Category</th><th>Unit</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                    @foreach($items as $item)
                        <tr @class(['text-muted' => $item->status !== 'active'])>
                            <td><span class="pim-sku">{{ $item->sku }}</span></td>
                            <td>
                                <div class="fw-semibold">{{ $item->name }}</div>
                                <div>@foreach($item->detailPairs() as $p)<span class="pim-spec"><b>{{ $p['label'] }}</b>{{ $p['value'] }}</span>@endforeach</div>
                                @if($item->supplier_article_no || $item->sap_code)
                                    <div class="small text-muted">@if($item->supplier_article_no)Supplier art. {{ $item->supplier_article_no }}@endif @if($item->sap_code)· SAP {{ $item->sap_code }}@endif</div>
                                @endif
                            </td>
                            <td><div>{{ $item->category?->name }}</div><div class="small text-muted">{{ $item->type?->name }}</div></td>
                            <td>{{ $item->stock_uom ?: '-' }}</td>
                            <td>
                                <span class="badge rounded-pill bg-{{ $item->status === 'active' ? 'success' : 'secondary' }}-subtle text-{{ $item->status === 'active' ? 'success' : 'secondary' }}-emphasis">{{ \App\Models\MaterialItem::STATUSES[$item->status] ?? $item->status }}</span>
                                @if($item->approval_status !== 'approved')
                                    <div><span class="badge rounded-pill bg-{{ $item->approval_status === 'pending' ? 'warning' : 'danger' }}-subtle text-{{ $item->approval_status === 'pending' ? 'warning' : 'danger' }}-emphasis mt-1">{{ \App\Models\MaterialItem::APPROVALS[$item->approval_status] ?? $item->approval_status }}</span></div>
                                @elseif($item->store_verified_at)
                                    <div><span class="badge rounded-pill bg-info-subtle text-info-emphasis mt-1" title="Verified by {{ $item->storeVerifier?->name }} on {{ $item->store_verified_at->format('d M Y') }}"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Store verified</span></div>
                                @endif
                                @if($item->approval_status === 'returned' && $item->approval_note)<div class="small text-danger mt-1">Returned: {{ $item->approval_note }}</div>@endif
                                @if($item->approval_status === 'pending')<div class="small text-muted mt-1">Added by {{ $item->creator?->name }}</div>@endif
                            </td>
                            <td class="text-end">
                                @php
                                    $canDecide = $item->approval_status === 'pending' && $approves
                                        && ($approvalScope === null || in_array($item->item_type_id, $approvalScope, true))
                                        && ($item->created_by !== auth()->id() || auth()->user()->hasRole('admin'));
                                @endphp
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    @if($canDecide)
                                        <form method="POST" action="{{ route('production_items.approve', $item) }}">@csrf
                                            <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Approve</button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#returnModal" data-action="{{ route('production_items.return', $item) }}" data-sku="{{ $item->sku }}"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Return</button>
                                    @endif
                                    @if($canVerify && $item->approval_status === 'approved' && ! $item->store_verified_at)
                                        <form method="POST" action="{{ route('production_items.store_verify', $item) }}">@csrf
                                            <button type="submit" class="btn btn-sm btn-outline-info"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Store Verify</button>
                                        </form>
                                    @endif
                                    @if($canEdit)
                                        <a href="{{ route('production_items.edit', $item) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit</a>
                                        <form method="POST" action="{{ route('production_items.toggle', $item) }}">@csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-{{ $item->status === 'active' ? 'pause-circle' : 'play-circle' }} me-1" aria-hidden="true"></i>{{ $item->status === 'active' ? 'Make Inactive' : 'Make Active' }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white border-0">{{ $items->links() }}</div>
        @endif
    </div>
</div>

<div class="modal fade" id="returnModal" tabindex="-1" aria-labelledby="returnModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="POST" id="returnForm">@csrf
            <div class="modal-header"><h5 class="modal-title" id="returnModalTitle">Return item</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <label class="form-label fw-semibold mb-1" for="returnReason">What should the merchant fix? <span class="text-danger">*</span></label>
                <textarea id="returnReason" name="reason" rows="3" class="form-control" maxlength="500" required></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Return Item</button></div>
        </form>
    </div></div>
</div>
@endsection

@section('scripts')
<script>
document.getElementById('returnModal')?.addEventListener('show.bs.modal', function (ev) {
    var b = ev.relatedTarget; if (!b) return;
    document.getElementById('returnForm').action = b.dataset.action;
    document.getElementById('returnModalTitle').textContent = 'Return ' + b.dataset.sku;
});
</script>
@endsection
