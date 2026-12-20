{{-- The corrections made to a PO after it was checked or issued: who, when, why, what. --}}
<div class="card gx-stock-card mb-3">
    <div class="gx-stock-card-body">
        <h6 class="mb-3"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Changes after approval <span class="badge bg-warning-subtle text-warning-emphasis ms-1">{{ $amendments->count() }}</span></h6>
        @foreach($amendments as $a)
            <div class="border rounded-3 p-2 px-3 mb-2">
                <div class="d-flex flex-wrap gap-2 align-items-baseline">
                    <strong>{{ $a->user_name ?: 'Someone' }}</strong>
                    <span class="small text-muted">{{ $a->created_at?->format('d-M-Y H:i') }} · PO was {{ strtolower($a->status_at_time ?: '') }}</span>
                </div>
                <div class="small mt-1"><span class="text-muted">Reason:</span> {{ $a->reason ?: '—' }}</div>
                <ul class="small mb-0 mt-1 ps-3">
                    @foreach((array) $a->changes as $c)
                        <li>{{ $c['item'] ?? '' }} — {{ str_replace('_', ' ', $c['field'] ?? '') }}:
                            <span class="text-muted">{{ is_null($c['from'] ?? null) || ($c['from'] ?? '') === '' ? 'empty' : (is_numeric($c['from']) ? rtrim(rtrim(number_format((float) $c['from'], 4), '0'), '.') : \Illuminate\Support\Str::limit((string) $c['from'], 60)) }}</span>
                            → <strong>{{ is_null($c['to'] ?? null) || ($c['to'] ?? '') === '' ? 'empty' : (is_numeric($c['to']) ? rtrim(rtrim(number_format((float) $c['to'], 4), '0'), '.') : \Illuminate\Support\Str::limit((string) $c['to'], 60)) }}</strong></li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</div>
