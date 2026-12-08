@extends('layouts.app')

@section('title', 'General Stock — Suppliers')

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'Suppliers']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="shop" eyebrow="General Stock Purchasing" title="Suppliers"
                   copy="The vendors the store buys from. A supplier you type on a Comparative Statement is saved here too.">
        <x-slot:actions>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#supplierModal" data-supplier-add>
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Supplier
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('store.purchasing._nav')

    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
                <input type="search" name="q" value="{{ $q }}" class="form-control" style="max-width:420px;" placeholder="Search name, contact, phone or address" aria-label="Search suppliers">
                <button class="btn btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                @if($q !== '')<a href="{{ route('store.purchasing.suppliers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
            </form>

            <div class="table-responsive">
                <table class="table align-middle gx-stock-table mb-0">
                    <thead>
                        <tr>
                            <th style="width:48px;">SL</th>
                            <th style="min-width:200px;">Supplier</th>
                            <th style="min-width:150px;">Contact Person</th>
                            <th style="min-width:130px;">Phone</th>
                            <th style="min-width:220px;">Address</th>
                            <th class="text-end">Purchases</th>
                            <th>Status</th>
                            <th class="text-end"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($suppliers as $s)
                            <tr>
                                <td class="text-muted small">{{ $suppliers->firstItem() + $loop->index }}</td>
                                <td class="fw-semibold">{{ $s->name }}@if($s->email)<div class="small text-muted fw-normal">{{ $s->email }}</div>@endif</td>
                                <td>{{ $s->contact_person ?: '—' }}</td>
                                <td>{{ $s->phone ?: '—' }}</td>
                                <td class="small">{{ $s->address ?: '—' }}</td>
                                <td class="text-end">@if($s->purchases_count)<a href="{{ route('store.purchasing.suppliers.show', $s) }}" class="text-decoration-none fw-semibold">{{ number_format($s->purchases_count) }}</a>@else 0 @endif</td>
                                <td><span class="badge {{ $s->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary-emphasis' }}">{{ $s->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('store.purchasing.suppliers.show', $s) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#supplierModal"
                                            data-supplier-edit data-action="{{ route('store.purchasing.suppliers.update', $s) }}"
                                            data-name="{{ $s->name }}" data-contact="{{ $s->contact_person }}" data-phone="{{ $s->phone }}"
                                            data-email="{{ $s->email }}" data-address="{{ $s->address }}" data-active="{{ $s->is_active ? 1 : 0 }}">
                                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-5">{{ $q !== '' ? 'No supplier matches this search.' : 'No suppliers yet. Press Add Supplier.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $suppliers->links() }}</div>
        </div>
    </div>

    {{-- One dialog for Add and Edit. --}}
    <div class="modal fade" id="supplierModal" tabindex="-1" aria-labelledby="supplierModalLabel" aria-hidden="true" data-body-modal>
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('store.purchasing.suppliers.store') }}" class="modal-content" id="supplierForm">
                @csrf
                <input type="hidden" name="_method" value="POST" id="supplierMethod">
                <div class="modal-header">
                    <h5 class="modal-title" id="supplierModalLabel">Add Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if($errors->any() && old('_modal'))
                        <div class="alert alert-danger py-2 small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                    @endif
                    <input type="hidden" name="_modal" value="1">
                    <div class="mb-3">
                        <label class="form-label" for="supName">Supplier name</label>
                        <input type="text" id="supName" name="name" class="form-control" maxlength="255" required value="{{ old('name') }}">
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="supContact">Contact person</label>
                            <input type="text" id="supContact" name="contact_person" class="form-control" maxlength="255" value="{{ old('contact_person') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="supPhone">Phone</label>
                            <input type="text" id="supPhone" name="phone" class="form-control" maxlength="50" value="{{ old('phone') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="supEmail">Email</label>
                            <input type="email" id="supEmail" name="email" class="form-control" maxlength="255" value="{{ old('email') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="supAddress">Address</label>
                            <textarea id="supAddress" name="address" rows="2" class="form-control" maxlength="1000">{{ old('address') }}</textarea>
                        </div>
                        <div class="col-12 d-none" id="supActiveWrap">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="supActive" name="is_active" value="1" checked>
                                <label class="form-check-label" for="supActive">Active (offered in supplier lists)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    (function () {
        var modal = document.getElementById('supplierModal');
        document.body.appendChild(modal);
        var form = document.getElementById('supplierForm');
        var addAction = form.getAttribute('action');
        function fill(btn) {
            var edit = btn && btn.hasAttribute('data-supplier-edit');
            form.setAttribute('action', edit ? btn.dataset.action : addAction);
            document.getElementById('supplierMethod').value = edit ? 'PUT' : 'POST';
            document.getElementById('supplierModalLabel').textContent = edit ? 'Edit Supplier' : 'Add Supplier';
            document.getElementById('supName').value = edit ? btn.dataset.name : '';
            document.getElementById('supContact').value = edit ? btn.dataset.contact : '';
            document.getElementById('supPhone').value = edit ? btn.dataset.phone : '';
            document.getElementById('supEmail').value = edit ? btn.dataset.email : '';
            document.getElementById('supAddress').value = edit ? btn.dataset.address : '';
            document.getElementById('supActive').checked = edit ? btn.dataset.active === '1' : true;
            document.getElementById('supActiveWrap').classList.toggle('d-none', !edit);
            document.getElementById('supActive').disabled = !edit;
        }
        modal.addEventListener('show.bs.modal', function (e) { if (e.relatedTarget) { fill(e.relatedTarget); } });
        document.getElementById('supActive').disabled = true;
        @if($errors->any() && old('_modal'))
            if (window.bootstrap) { new bootstrap.Modal(modal).show(); }
        @endif
    })();
</script>
@endsection
