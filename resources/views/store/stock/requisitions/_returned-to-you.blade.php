{{--
    The requisitions sent back to this user, with who returned them and why.

    Expects: $returned, $returnNotes (by requisition id), $details.
--}}
@if($returned->isNotEmpty())
    <div class="card gx-stock-card mb-4 border-warning">
        <div class="gx-stock-card-body">
            <div class="gx-stock-card-head">
                <h5 class="mb-0">Returned to you <span class="badge bg-warning-subtle text-warning-emphasis ms-1">{{ $returned->count() }}</span></h5>
                <span class="text-muted small">Amend and submit again, or cancel.</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle gx-stock-table">
                    <thead>
                        <tr>
                            <th>Requisition No</th>
                            <th>Month</th>
                            <th>Returned by</th>
                            <th>Reason</th>
                            <th>With you since</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($returned as $r)
                            @php
                                $note = $returnNotes->get($r->id);
                                [$sinceText, $sinceClass] = \App\Models\PurchaseRequisition::waitingSinceBadge($details[$r->id]['days'] ?? null);
                            @endphp
                            <tr>
                                <td class="fw-semibold">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</td>
                                <td class="small text-nowrap">{{ $r->monthLabel() }}</td>
                                <td>{{ $note?->actorName() ?: '—' }}@if($note?->stageLabel()) <span class="text-muted">· {{ $note->stageLabel() }}</span>@endif</td>
                                <td class="small">{{ $note?->comment ?: '—' }}</td>
                                <td><span class="{{ $sinceClass }}">{{ $sinceText }}</span></td>
                                <td class="text-end">
                                    <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-warning"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Open</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
