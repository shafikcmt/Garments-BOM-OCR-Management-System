@extends('layouts.app')

@section('title', 'Match Columns')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Merchandising', 'url' => route('merchant.dashboard')],
        ['label' => 'Import Buyer Excel', 'url' => route('merchant.import.index')],
        ['label' => 'Match columns'],
    ]" />

    <x-page-header data-aos="fade-down" icon="magic" eyebrow="Merchandising"
                   title="Match columns"
                   :copy="$state['original_name'] . ' — ' . $buyer->buyer_name . ', season ' . $state['season_code']" />

    <x-flash />
    @include('merchant.import._steps', ['current' => 2])

    @if($targetFile)
        <div class="alert alert-info"><i class="bi bi-files me-1" aria-hidden="true"></i>These rows will be <strong>added to the end of</strong> "{{ $targetFile->original_file_name ?: $targetFile->file_name }}", not made into a new file.</div>
    @endif

    <x-card class="mb-3">
        <form method="GET" action="{{ route('merchant.import.map') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label mb-1" for="mapSheet">Sheet with the data</label>
                <select name="sheet" id="mapSheet" class="form-select">
                    @foreach($sheets as $name)<option value="{{ $name }}" {{ $name === $sheet ? 'selected' : '' }}>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label mb-1" for="mapRow">Title row</label>
                <input type="number" name="header_row" id="mapRow" min="1" max="30" value="{{ $headerRow }}" class="form-control">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label mb-1" for="mapProfile">Saved matching</label>
                <select name="profile" id="mapProfile" class="form-select">
                    <option value="">None — match by column name</option>
                    @foreach($profiles as $p)<option value="{{ $p->id }}" {{ $profile && $profile->id === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <button class="btn btn-outline-primary w-100"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Reload</button>
            </div>
        </form>
        @if($autoPicked && $profile)
            <div class="alert alert-success py-2 mt-3 mb-0"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Matched automatically with the saved matching "{{ $profile->name }}".</div>
        @endif
    </x-card>

    @php
        $matched = collect($suggestions)->whereNotNull('header_id')->count();
        $styleHeaderIds = $headers->filter(fn ($h) => in_array(strtolower(trim($h->header_name)), ['style name', 'style', 'style no'], true))->pluck('id')->map(fn ($i) => (int) $i)->all();
        $styleMapped = collect($suggestions)->contains(fn ($s) => $s['header_id'] !== null && in_array((int) $s['header_id'], $styleHeaderIds, true));
    @endphp
    <x-card :title="$matched . ' of ' . count($suggestions) . ' columns matched'">
        @if($autoContinue)
            <div class="alert alert-success d-flex align-items-center gap-2 py-2" id="autoContinueNote">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <span>{{ $autoPicked ? 'Matched with the saved matching' : 'All columns matched by name' }}. Opening the preview...</span>
            </div>
        @endif
        <form method="POST" action="{{ route('merchant.import.preview') }}" id="matchForm">
            @csrf
            <input type="hidden" name="sheet" value="{{ $sheet }}">
            <input type="hidden" name="header_row" value="{{ $headerRow }}">

            @if($styleHeaderIds !== [] && ! $styleMapped)
                <div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>No column is saved into <strong>Style Name</strong> yet. Choose the column that holds the style number or name in the list below. The import needs it.</div>
            @endif

            <div class="table-responsive mb-3">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Column in the buyer's file</th><th>Example</th><th style="min-width:280px">Save into</th></tr></thead>
                    <tbody>
                    @foreach($suggestions as $index => $s)
                        <tr class="{{ $s['header_id'] ? '' : 'table-warning' }}">
                            <td class="fw-semibold"><i class="bi {{ $s['header_id'] ? 'bi-check-circle-fill text-success' : 'bi-dash-circle text-warning' }} me-2" aria-hidden="true"></i>{{ $s['title'] }}@if(($s['reason'] ?? '') === 'guess') <span class="badge text-bg-info ms-1">Guessed, please check</span>@endif</td>
                            <td class="text-muted small">{{ implode(' · ', $samples[$index] ?? []) ?: '—' }}</td>
                            <td>
                                <select name="map[{{ $index }}]" class="form-select form-select-sm">
                                    <option value="">Skip this column</option>
                                    @foreach($headers as $h)
                                        <option value="{{ $h->id }}" {{ (int) $s['header_id'] === (int) $h->id ? 'selected' : '' }}>{{ $h->header_name }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="form-text mb-3">Columns left on "Skip" belong to other departments or are not needed. Only Merchandising columns can be filled here.</div>

            <div class="border rounded p-3 mb-3">
                <div class="fw-semibold mb-1"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>How are the styles grouped?</div>
                <div class="text-muted small mb-3">Some styles are versions of one main style (for example 720193 and 720193 PETITE). The main style is the <strong>mother</strong>, each version is a <strong>child</strong>. Choose how the system should find the mother.</div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="mother_source">Find the mother style from</label>
                        <select id="mother_source" name="mother_source" class="form-select">
                            <option value="auto" {{ ($motherRule === '' || $motherRule === 'auto') ? 'selected' : '' }}>Let the system decide (recommended)</option>
                            <option value="column" {{ $motherRule === 'column' ? 'selected' : '' }}>The "Mother Style" column in my file</option>
                            <option value="code" {{ $motherRule === 'code' ? 'selected' : '' }}>The style name itself</option>
                            <option value="style" {{ $motherRule === 'style' ? 'selected' : '' }}>Nothing, every style stands alone</option>
                        </select>
                        <div class="form-text" id="motherHint" aria-live="polite"></div>
                    </div>
                    <div class="col-12 col-md-6" id="fitWordsBox">
                        <label class="form-label" for="fit_words">Fit words <span class="text-muted fw-normal">(optional)</span></label>
                        <input id="fit_words" type="text" name="fit_words" maxlength="500" class="form-control"
                               placeholder="PETITE, TALL, CURVY, CURVY PETITE"
                               value="{{ old('fit_words', optional($profile)->fit_words) }}">
                        <div class="form-text">Words your buyer adds to a style name for a different fit. Example: "608468 PETITE" becomes mother 608468, child PETITE. Separate words with commas.</div>
                    </div>
                </div>
            </div>

            <div class="row g-2 align-items-center mb-3">
                <div class="col-auto form-check ms-2">
                    <input type="checkbox" class="form-check-input" id="saveProfile" name="save_profile" value="1" {{ ($profile || $autoPicked) ? 'checked' : '' }}>
                    <label class="form-check-label" for="saveProfile">Save this matching for {{ $buyer->buyer_name }}</label>
                </div>
                <div class="col-12 col-md-3">
                    <input type="text" name="profile_name" class="form-control form-control-sm" maxlength="100" placeholder="Name, e.g. Denim lot" value="{{ $profile?->name }}">
                </div>
            </div>

            <div class="gx-action-bar d-flex flex-wrap gap-2">
                <button class="btn btn-primary">Preview<i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                <a href="{{ route('merchant.import.index') }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </form>
    </x-card>
</div>

<script>
    (function () {
        var select = document.getElementById('mother_source');
        var hint = document.getElementById('motherHint');
        var fit = document.getElementById('fitWordsBox');
        if (!select || !hint) return;
        var text = {
            auto: 'Uses the Mother Style column if your file has one and the cell is filled. Otherwise it reads the style name. Safe choice if you are not sure.',
            column: 'Use this when your file has a Mother Style column filled for every row. Rows with an empty cell are shown as missing in the preview.',
            code: 'Use this when your file has no Mother Style column. The number in front of the bracket or fit word is the mother: "720193(PETITE)" gives mother 720193.',
            style: 'Use this when styles are not related. No child styles are made.'
        };
        function show() {
            hint.textContent = text[select.value] || '';
            if (fit) fit.style.display = (select.value === 'column' || select.value === 'style') ? 'none' : '';
        }
        select.addEventListener('change', show);
        show();
    })();
</script>

@if($autoContinue)
    <script>
        // Nothing to decide, so go straight to the preview. Press Back to matching there to review.
        document.getElementById('matchForm')?.submit();
    </script>
@endif
@endsection
