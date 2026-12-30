@extends('layouts.app')

@section('title', 'Receiving PO Rules')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Admin', 'url' => route('admin.dashboard')],
        ['label' => 'Requisition Setup'],
        ['label' => 'Receiving PO Rules'],
    ]" />

    <x-page-header icon="truck" eyebrow="Admin / Requisition Setup" title="Receiving PO Rules"
                   copy="How General Stock receiving works with Internal POs." />

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm rounded-3">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm rounded-3">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.receiving-po-rules.update') }}">
        @csrf
        <div class="card border-0 shadow-sm" style="border-radius:var(--gx-radius);">
            <div class="card-body p-4">
                <fieldset class="mb-4">
                    <legend class="fs-6 fw-bold">Against PO</legend>
                    @foreach([1 => ['Required', 'Every item needs a PO, or Independent with a reason.'], 0 => ['Optional', 'A receiving can be saved without a PO or a reason.']] as $optionValue => [$label, $hint])
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="required" id="required{{ $optionValue }}" value="{{ $optionValue }}" @checked((int) old('required', $rules['required']) === $optionValue)>
                            <label class="form-check-label" for="required{{ $optionValue }}"><span class="fw-semibold">{{ $label }}</span><span class="d-block small text-muted">{{ $hint }}</span></label>
                        </div>
                    @endforeach
                </fieldset>

                @foreach([
                    'no_po' => ['Who can receive as Independent (without a PO)', 'Everyone who can record a receiving', 'Applies while Against PO is Required.'],
                    'change_po' => ['Who can change the PO of a saved receiving', 'Everyone who can edit a receiving', 'The person also needs the Receiving, Edit right.'],
                ] as $key => [$title, $allLabel, $hint])
                    @php($who = old($key.'_who', $rules[$key.'_who']))
                    <fieldset class="border-top pt-3 mb-4" data-who="{{ $key }}">
                        <legend class="fs-6 fw-bold mb-1">{{ $title }}</legend>
                        <p class="small text-muted mb-2">{{ $hint }} Admin always can.</p>
                        @foreach(['all' => $allLabel, 'selected' => 'Only selected users'] as $optionValue => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="{{ $key }}_who" id="{{ $key }}_{{ $optionValue }}" value="{{ $optionValue }}" @checked($who === $optionValue)>
                                <label class="form-check-label" for="{{ $key }}_{{ $optionValue }}">{{ $label }}</label>
                            </div>
                        @endforeach
                        <div class="mt-2 @if($who !== 'selected') d-none @endif" data-who-users style="max-width:640px;">
                            <label class="form-label" for="{{ $key }}_users">Users</label>
                            <select name="{{ $key }}_users[]" id="{{ $key }}_users" class="form-select js-searchable" multiple placeholder="Select users">
                                @foreach($users as $u)
                                    <option value="{{ $u->id }}" @selected(in_array($u->id, array_map('intval', (array) old($key.'_users', $rules[$key.'_users'])), true))>{{ $u->name }} — {{ $u->email }}</option>
                                @endforeach
                            </select>
                        </div>
                    </fieldset>
                @endforeach

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Rules</button>
            </div>
        </div>
    </form>

    @include('store.stock._searchable')
</div>

<script>
    document.querySelectorAll('[data-who]').forEach(function (group) {
        group.addEventListener('change', function (event) {
            if (event.target.type !== 'radio') { return; }
            group.querySelector('[data-who-users]').classList.toggle('d-none', event.target.value !== 'selected');
        });
    });
</script>
@endsection
