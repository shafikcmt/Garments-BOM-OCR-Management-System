@extends('layouts.app')

@section('title', 'Material Item Types & Categories')

@section('styles')
<style>
    .pim-type { border:1px solid #e3e8f4; border-radius:16px; background:#fff; margin-bottom:16px; overflow:hidden; }
    .pim-type-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:16px 20px; background:#f7f9fe; border-bottom:1px solid #e3e8f4; }
    .pim-type-head .t { font-size:18px; font-weight:700; color:#0f1b4d; }
    .pim-code { font-family:ui-monospace,Menlo,monospace; font-size:12px; background:#e8eefc; color:#1d2a52; border-radius:6px; padding:2px 8px; }
    .pim-spec { display:inline-block; font-size:12px; color:#52607f; background:#f3f5fa; border-radius:6px; padding:1px 8px; margin:2px 4px 0 0; }
</style>
@endsection

@section('content')
<div class="container-fluid">
    <x-page-header icon="sliders" eyebrow="Buyer / Style Stock" title="Types &amp; Categories"
                   copy="The list every Material Item is filed under. Each category decides which details are asked.">
        <x-slot:actions>
            <a href="{{ route('production_items.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back to Items</a>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#typeModal" data-mode="new"><i class="bi bi-plus-lg" aria-hidden="true"></i>Add Item Type</button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <x-card class="mb-4" title="Who approves new items">
        <p class="text-muted small mb-3">A new item added by a merchant waits for one of these people before it can be used in a BOM. Choose a user for all types, or for one type only. <b>If nobody is listed, new items need no approval.</b> A person never approves their own item.</p>
        @if($approvers->isEmpty())
            <div class="alert alert-secondary py-2 small mb-3">No approver chosen. New items are approved automatically.</div>
        @else
            <div class="table-responsive mb-3"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>User</th><th>Approves</th><th class="text-end" style="width:120px">Action</th></tr></thead>
                <tbody>
                @foreach($approvers as $a)
                    <tr><td class="fw-semibold">{{ $a->user?->name }} <span class="text-muted fw-normal small">{{ $a->user?->email }}</span></td>
                        <td>{{ $a->type?->name ?? 'All item types' }}</td>
                        <td class="text-end"><form method="POST" action="{{ route('production_items.setup.approvers.destroy', $a) }}" onsubmit="return confirm('Remove this approver?');">@csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove</button></form></td></tr>
                @endforeach
                </tbody></table></div>
        @endif
        <form method="POST" action="{{ route('production_items.setup.approvers.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-5"><label class="form-label small mb-1" for="apUser">User</label>
                <select id="apUser" name="user_id" class="form-select" required>
                    <option value="">Choose a user</option>
                    @foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>@endforeach
                </select></div>
            <div class="col-md-4"><label class="form-label small mb-1" for="apType">Approves</label>
                <select id="apType" name="item_type_id" class="form-select">
                    <option value="">All item types</option>
                    @foreach($types as $t)<option value="{{ $t->id }}">{{ $t->name }} only</option>@endforeach
                </select></div>
            <div class="col-auto"><button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Approver</button></div>
        </form>
    </x-card>

    @foreach($types as $type)
        <div class="pim-type">
            <div class="pim-type-head">
                <div>
                    <span class="t">{{ $type->name }}</span> <span class="pim-code ms-1">{{ $type->code }}</span>
                    @unless($type->is_active)<span class="badge bg-secondary ms-1">Inactive</span>@endunless
                    <div class="small text-muted">{{ $type->description }} · {{ $type->items_count }} item(s)</div>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#typeModal" data-mode="edit"
                            data-action="{{ route('production_items.setup.types.update', $type) }}" data-name="{{ $type->name }}" data-description="{{ $type->description }}" data-active="{{ $type->is_active ? 1 : 0 }}"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit Type</button>
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#catModal" data-mode="new" data-type="{{ $type->id }}" data-typename="{{ $type->name }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Category</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="gx-table-modern table align-middle mb-0">
                    <thead class="table-light"><tr><th>Category</th><th style="width:90px">Code</th><th style="width:100px">Unit</th><th>Details asked</th><th style="width:80px">Items</th><th style="width:90px">Status</th><th class="text-end" style="width:100px">Action</th></tr></thead>
                    <tbody>
                    @forelse($type->categories as $c)
                        <tr @class(['text-muted' => ! $c->is_active])>
                            <td class="fw-semibold">{{ $c->name }}<div class="small text-muted fw-normal">{{ $c->examples }}</div></td>
                            <td><span class="pim-code">{{ $c->short_code }}</span></td>
                            <td>{{ $c->default_uom ?: '-' }}</td>
                            <td>@foreach($c->fields() as $f)<span class="pim-spec">{{ $f['label'] }}</span>@endforeach</td>
                            <td>{{ $c->items_count }}</td>
                            <td><span class="badge rounded-pill bg-{{ $c->is_active ? 'success' : 'secondary' }}-subtle text-{{ $c->is_active ? 'success' : 'secondary' }}-emphasis">{{ $c->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#catModal" data-mode="edit"
                                        data-action="{{ route('production_items.setup.categories.update', $c) }}" data-typename="{{ $type->name }}"
                                        data-has-items="{{ $c->items_count > 0 ? 1 : 0 }}"
                                        data-category="{{ json_encode(['name' => $c->name, 'short' => $c->short_code, 'uom' => $c->default_uom, 'examples' => $c->examples, 'active' => $c->is_active, 'fields' => $c->fields()]) }}"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No category yet. Use Add Category.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>

{{-- Item type modal --}}
<div class="modal fade" id="typeModal" tabindex="-1" aria-labelledby="typeModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="POST" id="typeForm" action="{{ route('production_items.setup.types.store') }}">@csrf
            <input type="hidden" name="_method" id="typeMethod" value="POST" disabled>
            <div class="modal-header"><h5 class="modal-title" id="typeModalTitle">Add Item Type</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body vstack gap-3">
                <div id="typeCodeWrap"><label class="form-label small mb-1" for="typeCode">Code (2 to 5 letters)</label><input id="typeCode" name="code" class="form-control text-uppercase" maxlength="5"></div>
                <div><label class="form-label small mb-1" for="typeName">Name</label><input id="typeName" name="name" class="form-control" maxlength="80" required></div>
                <div><label class="form-label small mb-1" for="typeDesc">What it covers</label><input id="typeDesc" name="description" class="form-control" maxlength="255"></div>
                <div class="form-check form-switch d-none" id="typeActiveWrap"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="typeActive"><label class="form-check-label" for="typeActive">Active</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
        </form>
    </div></div>
</div>

{{-- Category modal --}}
<div class="modal fade" id="catModal" tabindex="-1" aria-labelledby="catModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
        <form method="POST" id="catForm" action="{{ route('production_items.setup.categories.store') }}">@csrf
            <input type="hidden" name="_method" id="catMethod" value="PUT" disabled>
            <input type="hidden" name="item_type_id" id="catType">
            <div class="modal-header"><h5 class="modal-title" id="catModalTitle">Add Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label small mb-1" for="catName">Category name</label><input id="catName" name="name" class="form-control" maxlength="80" required></div>
                    <div class="col-md-3"><label class="form-label small mb-1" for="catShort">Short code</label><input id="catShort" name="short_code" class="form-control text-uppercase" maxlength="6" required><div class="form-text" id="catShortHint">Used in the item code, e.g. THD-00012.</div></div>
                    <div class="col-md-3"><label class="form-label small mb-1" for="catUom">Usual unit</label><input id="catUom" name="default_uom" class="form-control" maxlength="20" list="uomList"></div>
                    <div class="col-12"><label class="form-label small mb-1" for="catExamples">Examples</label><input id="catExamples" name="examples" class="form-control" maxlength="255"></div>
                    <div class="col-12">
                        <div class="fw-semibold mb-1">Details asked for this category</div>
                        <div class="small text-muted mb-2">Up to 12. A field named "Color" gets colour suggestions. These make up the item name, in this order.</div>
                        <div id="catFields" class="vstack gap-2"></div>
                        <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="catAddField"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Detail Field</button>
                    </div>
                    <div class="col-12 d-none" id="catActiveWrap"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="catActive"><label class="form-check-label" for="catActive">Active (can be picked for new items)</label></div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Category</button></div>
        </form>
    </div></div>
</div>
<datalist id="uomList">@foreach(array_values(array_unique(array_merge(\App\Support\UomOptions::STANDARD, ['Gross', 'Ream']))) as $u)<option value="{{ $u }}">@endforeach</datalist>
@endsection

@section('scripts')
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const NEW_TYPE = @json(route('production_items.setup.types.store'));
    const NEW_CAT = @json(route('production_items.setup.categories.store'));

    $('typeModal').addEventListener('show.bs.modal', (ev) => {
        const b = ev.relatedTarget; const edit = b && b.dataset.mode === 'edit';
        $('typeModalTitle').textContent = edit ? 'Edit Item Type' : 'Add Item Type';
        $('typeForm').action = edit ? b.dataset.action : NEW_TYPE;
        $('typeMethod').disabled = !edit; $('typeMethod').value = 'PUT';
        $('typeCodeWrap').classList.toggle('d-none', edit); $('typeCode').required = !edit;
        $('typeActiveWrap').classList.toggle('d-none', !edit);
        $('typeName').value = edit ? b.dataset.name : ''; $('typeDesc').value = edit ? (b.dataset.description || '') : '';
        $('typeActive').checked = edit ? b.dataset.active === '1' : true; $('typeCode').value = '';
    });

    function fieldRow(label, key) {
        const n = $('catFields').children.length;
        const row = document.createElement('div'); row.className = 'd-flex gap-2';
        const inp = document.createElement('input'); inp.className = 'form-control'; inp.maxLength = 60; inp.name = 'fields[' + n + '][label]'; inp.value = label || ''; inp.setAttribute('aria-label', 'Detail field name');
        const hid = document.createElement('input'); hid.type = 'hidden'; hid.name = 'fields[' + n + '][key]'; hid.value = key || '';
        const rm = document.createElement('button'); rm.type = 'button'; rm.className = 'btn btn-outline-danger btn-sm'; rm.textContent = 'Remove';
        rm.addEventListener('click', () => { row.remove(); renumber(); });
        row.append(inp, hid, rm); $('catFields').appendChild(row);
    }
    function renumber() {
        [...$('catFields').children].forEach((row, i) => { row.children[0].name = 'fields[' + i + '][label]'; row.children[1].name = 'fields[' + i + '][key]'; });
    }
    $('catAddField').addEventListener('click', () => { if ($('catFields').children.length < 12) fieldRow('', ''); });

    $('catModal').addEventListener('show.bs.modal', (ev) => {
        const b = ev.relatedTarget; const edit = b && b.dataset.mode === 'edit';
        const c = edit ? JSON.parse(b.dataset.category) : { name: '', short: '', uom: '', examples: '', active: true, fields: [] };
        $('catModalTitle').textContent = (edit ? 'Edit Category' : 'Add Category') + (b.dataset.typename ? ' · ' + b.dataset.typename : '');
        $('catForm').action = edit ? b.dataset.action : NEW_CAT;
        $('catMethod').disabled = !edit; $('catType').value = edit ? '' : b.dataset.type; $('catType').disabled = edit;
        $('catName').value = c.name; $('catShort').value = c.short; $('catUom').value = c.uom || ''; $('catExamples').value = c.examples || '';
        const locked = edit && b.dataset.hasItems === '1';
        $('catShort').readOnly = locked; $('catShortHint').textContent = locked ? 'Fixed, because items already use this code.' : 'Used in the item code, e.g. THD-00012.';
        $('catActiveWrap').classList.toggle('d-none', !edit); $('catActive').checked = !!c.active;
        $('catFields').innerHTML = ''; (c.fields.length ? c.fields : [{ label: '', key: '' }]).forEach(f => fieldRow(f.label, f.key));
    });
})();
</script>
@endsection
