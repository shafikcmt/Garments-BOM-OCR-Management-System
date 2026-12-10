@extends('layouts.app')

@section('title', 'Preview Import')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Merchandising', 'url' => route('merchant.dashboard')],
        ['label' => 'Import Buyer Excel', 'url' => route('merchant.import.index')],
        ['label' => 'Preview'],
    ]" />

    <x-page-header data-aos="fade-down" icon="magic" eyebrow="Merchandising"
                   title="Preview and import"
                   :copy="$state['original_name'] . ' — ' . $buyer->buyer_name . ', season ' . $state['season_code']" />

    <x-flash />
    @include('merchant.import._steps', ['current' => 3])

    @if($targetFile)
        <div class="alert alert-info"><i class="bi bi-files me-1" aria-hidden="true"></i>
            <strong>{{ $rowCount }}</strong> rows will be added after row <strong>{{ $targetRowCount }}</strong> of "{{ $targetFile->original_file_name ?: $targetFile->file_name }}". No new file is made.
        </div>
        @if($duplicateCount > 0)
            <div class="alert alert-warning mb-3"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                <strong>{{ $duplicateCount }}</strong> of these {{ \Illuminate\Support\Str::plural('row', $rowCount) }} {{ $duplicateCount === 1 ? 'is' : 'are' }} already in that file (same values in every matched column). They are skipped unless you untick the box below the Import button.
            </div>
        @endif
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card icon="list-ul" tone="primary" label="Rows to import" :value="$rowCount" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="columns-gap" tone="success" label="Columns matched" :value="$mappedCount" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="skip-forward" tone="warning" label="Columns skipped" :value="max(0, $skippedCount)" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="tags" tone="primary" label="Styles found" :value="$styles->count()" /></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card icon="diagram-3" tone="primary" label="Mother styles" :value="$summary['mothers']" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="diagram-2" tone="primary" label="Child styles" :value="$summary['children']" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="palette" tone="primary" label="Colors" :value="$summary['colors']" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="exclamation-triangle" :tone="$summary['no_style_rows'] + $summary['mother_fallback_rows'] > 0 ? 'warning' : 'success'" label="Rows to check" :value="$summary['no_style_rows'] + $summary['mother_fallback_rows']" /></div>
    </div>

    @if(! $styleMapped)
        <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>No Style column is matched, so styles will not be linked to the Style Library.</div>
    @endif
    @if($styleMapped && $summary['no_style_rows'] > 0)
        <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $summary['no_style_rows'] }} row(s) have no style. They will be imported but not linked to the Style Library.</div>
    @endif
    @if($styleMapped && ($state['mother_source'] ?? null))
        <div class="alert alert-info"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Mother style found from: {{ ['column' => 'the Mother Style column in the file', 'code' => 'the style name itself', 'style' => 'none, every style stands alone'][$state['mother_source']] }}@if($state['fit_words'] ?? null). Fit words: {{ $state['fit_words'] }}@endif.</div>
    @endif
    @if($styleMapped && $summary['common_rows'] > 0)
        <div class="alert alert-info"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $summary['common_rows'] }} row(s) are for ALL styles (such as poly bag or carton). They are imported as common items and are not added to the Style Library.</div>
    @endif
    @if($styleMapped && $summary['mother_column'] && $summary['mother_fallback_rows'] > 0)
        <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $summary['mother_fallback_rows'] }} row(s) have an empty Mother Style. Their mother is taken from the style code instead.</div>
    @endif
    @if($styleMapped && ! $summary['mother_column'] && $styles->isNotEmpty())
        <div class="alert alert-info"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>No Mother Style column is matched. The mother is taken from the style code, and a plain style is its own mother.</div>
    @endif
    @if($missingRequired->isNotEmpty())
        <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Required columns not matched: {{ $missingRequired->implode(', ') }}. They stay empty until filled in the workspace.</div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-xl-4">
            <x-card title="Styles found" body-class="p-3">
                @if($styles->isEmpty())
                    <p class="text-muted mb-0">None.</p>
                @else
                    <div class="table-responsive" style="max-height:420px">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Mother style</th><th>Child</th><th>Mother from</th><th class="text-end">Rows</th></tr></thead>
                            <tbody>
                            @foreach($styles as $s)
                                <tr><td class="fw-semibold">{{ $s['style_no'] }}</td><td>{{ $s['child'] ?: '—' }}</td><td class="text-muted small">{{ ['column' => 'Mother Style column', 'code' => 'Style code', 'style' => 'Style itself'][$s['source']] ?? '' }}</td><td class="text-end">{{ $s['rows'] }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="form-text mt-2">Added to the Style Library under {{ $buyer->buyer_name }} / {{ $state['season_code'] }}.</div>
                @endif
            </x-card>
        </div>
        <div class="col-12 col-xl-8">
            <x-card title="First rows" body-class="p-3">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr>@foreach($sampleHeaders as $h)<th>{{ $h->header_name }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach($sampleRows as $row)
                            <tr>@foreach($sampleHeaders as $h)<td>{{ $row[$h->id] ?? '' }}</td>@endforeach</tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    </div>

    <div class="gx-action-bar d-flex flex-wrap gap-2 align-items-start">
        <form method="POST" action="{{ route('merchant.import.confirm') }}">
            @csrf
            <button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>{{ $targetFile ? 'Add '.$rowCount.' Rows to File' : 'Import '.$rowCount.' Rows' }}</button>
            @if($targetFile && $duplicateCount > 0)
                <div class="form-check mt-2">
                    <input type="hidden" name="skip_duplicates" value="0">
                    <input class="form-check-input" type="checkbox" name="skip_duplicates" value="1" id="skipDup" checked>
                    <label class="form-check-label small" for="skipDup">Skip the {{ $duplicateCount }} {{ \Illuminate\Support\Str::plural('row', $duplicateCount) }} already in the file</label>
                </div>
            @endif
        </form>
        <a href="{{ route('merchant.import.map') }}?sheet={{ urlencode($state['sheet']) }}&header_row={{ $state['header_row'] }}" class="btn btn-outline-secondary">Back to matching</a>
        <form method="POST" action="{{ route('merchant.import.cancel') }}">
            @csrf
            <button class="btn btn-outline-danger"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel Import</button>
        </form>
    </div>
</div>
@endsection
