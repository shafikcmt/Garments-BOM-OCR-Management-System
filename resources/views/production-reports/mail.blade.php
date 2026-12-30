@extends('layouts.app')

@section('title', 'Report Settings')

@section('content')
<div class="container-fluid">
    <x-page-header icon="sliders" eyebrow="Production" title="Report Settings" copy="Choose who receives the daily production summary mail, when it goes out, and who is responsible for which lines." />
    <x-flash />
    @if(\App\Services\ProductionDailySummaryMailer::deliveryDisabled())
        <div class="alert alert-warning"><b>Mail is not connected.</b> The server only logs mails, it does not send them, so nobody will receive the summary. @role('admin')<a href="{{ route('admin.mail-settings.edit') }}" class="alert-link">Set up mail (SMTP) now</a>.@else Ask an Admin to set up Mail (SMTP) under Settings.@endrole</div>
    @endif
    @include('production-reports._nav')

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-2">Send time</h2>
                <form method="POST" action="{{ route('production_reports.mail.settings') }}" class="vstack gap-2">
                    @csrf
                    <div>
                        <label class="form-label small mb-1" for="mSendTime">Send every day at</label>
                        <input id="mSendTime" type="time" name="send_time" value="{{ old('send_time', $sendTime) }}" class="form-control" style="max-width:160px" required>
                        @error('send_time')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="enabled" value="1" id="mEnabled" @checked($enabled)>
                        <label class="form-check-label small" for="mEnabled">Send the summary automatically every day</label>
                    </div>
                    <div class="small text-muted">Time is Bangladesh time. The mail shows the newest day that has a DPR.{{ $lastSent ? ' Last automatic mail: '.\Illuminate\Support\Carbon::parse($lastSent)->format('d M Y').'.' : '' }}</div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save time</button>
                        @can('production_reports.mail.send')
                            <button class="btn btn-outline-primary btn-sm" type="submit" form="mSendNow"><i class="bi bi-send me-1" aria-hidden="true"></i>Send summary mail now</button>
                        @endcan
                    </div>
                </form>
                @can('production_reports.mail.send')
                    <form id="mSendNow" method="POST" action="{{ route('production_reports.mail.send') }}" data-confirm-message="Send the summary mail now to {{ $counts['active'] }} active recipient(s)?">@csrf</form>
                @endcan
            </div></div>
        </div>

        <div class="col-lg-8">
            <div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-2">Add recipients</h2>
                <form method="POST" action="{{ route('production_reports.mail.store') }}" class="row g-2">
                    @csrf
                    <div class="col-md-8">
                        <label class="form-label small mb-1" for="mEmails">Email addresses</label>
                        <textarea id="mEmails" name="emails" rows="3" class="form-control" placeholder="One email per line, or separate with commas">{{ old('emails') }}</textarea>
                        <div class="form-text">Use this for people who are not system users too, for example a buyer or a shared mailbox.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="mType">Add as</label>
                        <select id="mType" name="recipient_type" class="form-select">@foreach($types as $k => $label)<option value="{{ $k }}" @selected(old('recipient_type', 'to') === $k)>{{ $label }}</option>@endforeach</select>
                        <div class="form-text">To = main receiver. Cc = copy. Bcc = hidden copy.</div>
                    </div>

                    @if($users->isNotEmpty())
                        <div class="col-12">
                            <details>
                                <summary class="small fw-semibold">Pick from system users ({{ $users->count() }} not in the list yet)</summary>
                                <div class="border rounded mt-2 p-2" style="max-height:220px;overflow:auto">
                                    @foreach($users as $u)
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="user_ids[]" value="{{ $u->id }}" id="mu{{ $u->id }}">
                                            <label class="form-check-label small" for="mu{{ $u->id }}">{{ $u->name }} <span class="text-muted">{{ $u->email }}</span></label>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        </div>
                    @endif
                    <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add to list</button></div>
                    @error('recipient_type')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
                </form>
            </div></div>
        </div>
    </div>

    @php
        $rowsOld = old('people', $people->map->only(['from_line', 'to_line', 'pm_name', 'head_name'])->all());
        $personRow = fn ($i, $r) => view('production-reports._responsible-row', ['i' => $i, 'r' => $r]);
    @endphp
    <div class="card mb-3" id="responsible"><div class="card-body">
        <h2 class="h6 mb-1">Responsible persons</h2>
        <p class="small text-muted mb-2">The PM and Head of each group of lines. The report mail, PDF, Excel and dashboard show these names with the result of their lines.</p>
        @if($errors->people->any())
            <div class="alert alert-danger py-2 small mb-2">@foreach(array_unique($errors->people->all()) as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif
        @if($uncovered)<div class="alert alert-warning py-2 small mb-2">No PM is set for line {{ implode(', ', $uncovered) }}.</div>@endif
        <form method="POST" action="{{ route('production_reports.mail.responsibles') }}">
            @csrf
            <div class="table-responsive"><table class="table table-sm align-middle mb-2" style="min-width:620px">
                <thead><tr><th style="width:110px">From line</th><th style="width:110px">To line</th><th>PM name</th><th>Head name</th><th class="text-end" style="width:120px">Action</th></tr></thead>
                <tbody id="pRows" data-max="{{ $maxPeople }}">@foreach($rowsOld as $i => $r){!! $personRow($i, $r) !!}@endforeach</tbody>
            </table></div>
            <template id="pTemplate">{!! $personRow('__i__', []) !!}</template>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="pAdd"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add row</button>
                <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save responsible persons</button>
            </div>
        </form>
    </div></div>

    <div class="card"><div class="card-body">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
            <h2 class="h6 mb-0">Recipient list <span class="text-muted fw-normal">· {{ $counts['active'] }} active of {{ $counts['total'] }}</span></h2>
            <form method="GET" class="d-flex flex-wrap gap-2">
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" style="width:220px" placeholder="Search name or email" aria-label="Search name or email">
                <select name="type" class="form-select form-select-sm" style="width:110px" aria-label="Recipient type"><option value="">All types</option>@foreach($types as $k => $label)<option value="{{ $k }}" @selected($filters['type'] === $k)>{{ $label }}</option>@endforeach</select>
                <select name="status" class="form-select form-select-sm" style="width:120px" aria-label="Status"><option value="">All status</option><option value="active" @selected($filters['status'] === 'active')>Active</option><option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option></select>
                <button class="btn btn-outline-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
            </form>
        </div>

        <form method="POST" action="{{ route('production_reports.mail.bulk') }}" id="mBulk">@csrf
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <select name="action" class="form-select form-select-sm" style="width:200px" aria-label="Action for ticked recipients">
                    <option value="activate">Make active</option><option value="deactivate">Make inactive</option>
                    <option value="to">Change to To</option><option value="cc">Change to Cc</option><option value="bcc">Change to Bcc</option>
                    <option value="remove">Remove from list</option>
                </select>
                <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Apply to ticked</button>
                @error('ids')<span class="text-danger small">{{ $message }}</span>@enderror
            </div>
        </form>

        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr>
                <th style="width:34px"><input type="checkbox" class="form-check-input" id="mAll" aria-label="Tick all"></th>
                <th>Email</th><th>Name</th><th style="width:210px">Type</th><th>Status</th><th class="text-end">Actions</th>
            </tr></thead>
            <tbody>
            @forelse($rows as $r)
                <tr>
                    <td><input type="checkbox" class="form-check-input m-row" name="ids[]" value="{{ $r->id }}" form="mBulk" aria-label="Tick {{ $r->email }}"></td>
                    <td>{{ $r->email }}</td>
                    <td>{{ $r->name ?: '—' }}</td>
                    <td>
                        <form method="POST" action="{{ route('production_reports.mail.update', $r) }}" class="d-flex gap-1">@csrf @method('PATCH')
                            <select name="recipient_type" class="form-select form-select-sm" style="width:90px" aria-label="Type for {{ $r->email }}">@foreach($types as $k => $label)<option value="{{ $k }}" @selected($r->recipient_type === $k)>{{ $label }}</option>@endforeach</select>
                            <button class="btn btn-outline-secondary btn-sm">Save</button>
                        </form>
                    </td>
                    <td><span class="badge text-bg-{{ $r->is_active ? 'success' : 'secondary' }}">{{ $r->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="text-end text-nowrap">
                        <form method="POST" action="{{ route('production_reports.mail.update', $r) }}" class="d-inline">@csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $r->is_active ? 0 : 1 }}">
                            <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-{{ $r->is_active ? 'pause-circle' : 'play-circle' }} me-1" aria-hidden="true"></i>{{ $r->is_active ? 'Make inactive' : 'Make active' }}</button>
                        </form>
                        <form method="POST" action="{{ route('production_reports.mail.update', $r) }}" class="d-inline" data-confirm-message="Remove {{ $r->email }} from the list?">@csrf @method('PATCH')
                            <input type="hidden" name="remove" value="1">
                            <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">{{ $counts['total'] ? 'No recipient matches this filter.' : 'Nobody is on the list yet. Add email addresses above.' }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div></div>
</div>
@endsection

@section('scripts')
<script>
    document.getElementById('mAll')?.addEventListener('change', function () {
        document.querySelectorAll('.m-row').forEach(function (c) { c.checked = this.checked; }, this);
    });

    (function () {
        const body = document.getElementById('pRows'), add = document.getElementById('pAdd'), template = document.getElementById('pTemplate').innerHTML;
        let next = body.rows.length;
        const limit = () => { add.disabled = body.rows.length >= Number(body.dataset.max); };
        add.addEventListener('click', function () {
            body.insertAdjacentHTML('beforeend', template.replaceAll('__i__', next++));
            body.lastElementChild.querySelector('input').focus();
            limit();
        });
        body.addEventListener('click', function (e) {
            const b = e.target.closest('.p-remove');
            if (b) { b.closest('tr').remove(); limit(); }
        });
        limit();
    })();
</script>
@endsection
