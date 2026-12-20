@extends('layouts.app')

@section('title', 'Module Access')

@section('content')
<div class="container-fluid">
    <x-page-header icon="shield-check" eyebrow="Users & Roles" title="Module Access"
                   copy="See which active user can open which module, and how much of it. Change a person's access from their Edit screen.">
        <x-slot:actions>
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-people" aria-hidden="true"></i>Users</a>
        </x-slot:actions>
    </x-page-header>
    <x-flash />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-3 mb-3">
        <div><label class="form-label small mb-1" for="maModule">Module</label>
            <select id="maModule" name="module" class="form-select form-select-sm">
                <option value="">All modules</option>
                @foreach($modules as $key => $m)<option value="{{ $key }}" @selected($selected === $key)>{{ $m['label'] }}</option>@endforeach
            </select></div>
        <div><label class="form-label small mb-1" for="maDept">Department</label>
            <select id="maDept" name="department" class="form-select form-select-sm">
                <option value="">All departments</option>
                @foreach($departments as $key => $label)<option value="{{ $key }}" @selected($department === $key)>{{ $label }}</option>@endforeach
            </select></div>
        <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="no_access" value="1" id="maNo" @checked($noAccess)><label class="form-check-label small" for="maNo">Only users with no access to the chosen module</label></div>
        <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button>
        <span class="small text-muted ms-auto">{{ $rows->count() }} active user(s)</span>
    </form>

    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead><tr><th>User</th><th>Role</th>@foreach($shown as $key => $m)<th>{{ $m['label'] }}</th>@endforeach<th>Action</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td><div class="fw-semibold">{{ $r['user']->name }}</div><div class="small text-muted">{{ $r['user']->email }}</div></td>
                <td>{{ $r['role'] ? \App\Support\DepartmentRoles::roleLabel($r['role']) : '—' }}@if($r['direct'])<div class="small text-muted">+ {{ $r['direct'] }} extra permission(s)</div>@endif</td>
                @foreach($shown as $key => $m)
                    @php $a = $r['access'][$key]; @endphp
                    <td>
                        @if($r['is_admin'] || ($a['total'] > 0 && $a['granted'] === $a['total']))<span class="badge text-bg-success">Full</span>
                        @elseif($a['granted'] > 0)<span class="badge text-bg-warning">Partial {{ $a['granted'] }}/{{ $a['total'] }}</span>
                        @else<span class="badge text-bg-secondary">None</span>@endif
                        @if($selected && $a['granted'] > 0 && ! $r['is_admin'])
                            <div class="small text-muted mt-1">@foreach($a['names'] as $n){{ \Illuminate\Support\Str::of($n)->after('.')->replace(['.', '_'], [' · ', ' ']) }}@if(! $loop->last), @endif @endforeach</div>
                        @endif
                    </td>
                @endforeach
                <td><a href="{{ route('admin.users.edit', $r['user']) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit access</a></td>
            </tr>
        @empty
            <tr><td colspan="{{ $shown->count() + 3 }}" class="text-center text-muted py-4">No users match these filters.</td></tr>
        @endforelse
        </tbody></table></div></div>
    <p class="small text-muted mt-2 mb-0">Full = every action in the module. Partial = some actions. Admin always has full access. Choose one module to see the exact actions each user holds.</p>
</div>
@endsection
