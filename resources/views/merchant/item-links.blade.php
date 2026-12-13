@extends('layouts.app')

@section('title', 'Link BOM Lines to Items')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Merchandising', 'url' => route('merchant.dashboard')],
        ['label' => 'Link BOM to Items'],
    ]" />

    <x-page-header icon="link-45deg" eyebrow="Merchandising" title="Link BOM Lines to Items"
                   copy="Old BOM lines that are not linked to a Material Item, grouped by material. Confirm the item once and every line of the group is linked.">
        <x-slot:actions>
            <a href="{{ route('production_items.index') }}" class="btn btn-outline-secondary"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>Material Items</a>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <x-card class="mb-3" body-class="p-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1" for="ilBuyer">Buyer</label>
                <select id="ilBuyer" name="buyer" class="form-select form-select-sm">
                    <option value="">All buyers</option>
                    @foreach($buyers as $b)
                        <option value="{{ $b->id }}" @selected($buyerId === $b->id)>{{ $b->buyer_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1" for="ilQ">Material or SAP code</label>
                <input id="ilQ" type="text" name="q" value="{{ $term }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-4">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                <a href="{{ route('merchant.itemlinks.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </x-card>

    <div class="small text-muted mb-2">{{ $groups->total() }} material group(s), {{ number_format($totalLines) }} BOM line(s) not linked.</div>

    <x-card body-class="p-0">
        <div class="table-responsive">
            <table class="gx-table-modern table gx-table align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-3">Material in the BOM</th>
                        <th>Buyer</th>
                        <th class="text-end">Lines</th>
                        <th>Suggested item</th>
                        <th class="pe-3">Other item</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($groups as $n => $g)
                        <tr>
                            <td class="ps-3">
                                <div class="fw-semibold">{{ $g['description'] ?: '—' }}</div>
                                <div class="small text-muted">{{ collect([$g['sap_code'] ? 'SAP ' . $g['sap_code'] : null, $g['uom']])->filter()->implode(' · ') }}</div>
                            </td>
                            <td class="small">{{ $buyers[$g['buyer_id']]->buyer_name ?? '—' }}</td>
                            <td class="text-end">{{ $g['lines'] }}</td>
                            <td>
                                @forelse($suggestions[$n] ?? [] as $s)
                                    <form method="POST" action="{{ route('merchant.itemlinks.link') }}" class="mb-1">
                                        @csrf
                                        <input type="hidden" name="buyer_id" value="{{ $g['buyer_id'] }}">
                                        @foreach($g['variants'] as $vi => $v)
                                            <input type="hidden" name="variants[{{ $vi }}][description]" value="{{ $v['description'] }}">
                                            <input type="hidden" name="variants[{{ $vi }}][sap_code]" value="{{ $v['sap_code'] }}">
                                        @endforeach
                                        <input type="hidden" name="item_id" value="{{ $s['item']->id }}">
                                        <span class="badge {{ $s['level'] === 'Strong' ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">{{ $s['level'] }}</span>
                                        <span class="small">{{ $s['item']->sku }} · {{ $s['item']->name }}</span>
                                        <button class="btn btn-outline-primary btn-sm ms-1"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Link</button>
                                    </form>
                                @empty
                                    <span class="small text-muted">No close match.</span>
                                    <a href="{{ route('production_items.create') }}" class="btn btn-outline-secondary btn-sm ms-1"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Create item</a>
                                @endforelse
                            </td>
                            <td class="pe-3">
                                <form method="POST" action="{{ route('merchant.itemlinks.link') }}" class="d-flex gap-1">
                                    @csrf
                                    <input type="hidden" name="buyer_id" value="{{ $g['buyer_id'] }}">
                                    @foreach($g['variants'] as $vi => $v)
                                        <input type="hidden" name="variants[{{ $vi }}][description]" value="{{ $v['description'] }}">
                                        <input type="hidden" name="variants[{{ $vi }}][sap_code]" value="{{ $v['sap_code'] }}">
                                    @endforeach
                                    <input type="text" name="sku" class="form-control form-control-sm" placeholder="Item code, e.g. THD-00001" maxlength="40" aria-label="Item code" required>
                                    <button class="btn btn-outline-secondary btn-sm text-nowrap"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Link</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Every BOM line is linked to a Material Item.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($groups->hasPages())<div class="p-3">{{ $groups->links() }}</div>@endif
    </x-card>
</div>
@endsection
