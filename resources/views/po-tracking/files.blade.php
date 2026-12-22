@extends('layouts.app')

@section('title', 'PO PDFs')

@section('content')
<div class="container-fluid">
    <x-page-header icon="file-earmark-pdf" eyebrow="PO Tracking" title="PO PDFs" copy="Upload the buyers' PO files, then enter each PO beside its PDF.">
        <x-slot:actions><a href="{{ route('po_tracking.index') }}" class="btn btn-outline-secondary"><i class="bi bi-list-check me-1" aria-hidden="true"></i>Buyer POs</a></x-slot:actions>
    </x-page-header>
    <x-flash />

    @can('po_tracking.create')
        <x-card class="mb-3" body-class="p-3" title="Upload PDFs">
            <form method="POST" action="{{ route('po_tracking.files.store') }}" enctype="multipart/form-data" class="row g-2 align-items-end" id="poUpload">
                @csrf
                <div class="col-12 col-md-3"><label class="form-label mb-1" for="uBuyer">Buyer</label>
                    <select name="buyer_id" id="uBuyer" class="form-select form-select-sm" required><option value="">Choose the buyer</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected((int) old('buyer_id', $buyerId) === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select></div>
                <div class="col-12 col-md-5"><label class="form-label mb-1" for="uFiles">PDF files (choose as many as you need)</label>
                    <input type="file" name="files[]" id="uFiles" class="form-control form-control-sm" accept="application/pdf,.pdf" multiple required></div>
                <div class="col-auto"><button class="btn btn-primary btn-sm" id="uButton"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload</button></div>
            </form>
            <div class="mt-2 d-none" id="uProgress" role="status">
                <div class="progress" style="height:8px"><div class="progress-bar" id="uBar" style="width:0"></div></div>
                <div class="small mt-1" id="uText"></div>
                <ul class="small text-danger mb-0" id="uErrors"></ul>
            </div>
            @unless($canReadText)<p class="small text-muted mb-0 mt-2">The server cannot read PDF text yet, so the search finds a PDF by its file name only. Ask IT to install poppler-utils.</p>@endunless
        </x-card>
    @endcan

    <x-card class="mb-3" body-class="p-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12 col-md-4"><label class="form-label mb-1" for="fQ">Search</label><input type="search" name="q" id="fQ" value="{{ $term }}" class="form-control form-control-sm" placeholder="File name, or text in the PDF"></div>
            <div class="col-6 col-md-3"><label class="form-label mb-1" for="fBuyer">Buyer</label>
                <select name="buyer_id" id="fBuyer" class="form-select form-select-sm"><option value="">All</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected($buyerId === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label mb-1" for="fShow">Show</label>
                <select name="show" id="fShow" class="form-select form-select-sm"><option value="todo" @selected($show === 'todo')>To enter ({{ $todo }})</option><option value="all" @selected($show === 'all')>All PDFs</option></select></div>
            <div class="col-auto"><button class="btn btn-outline-primary btn-sm"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button></div>
        </form>
    </x-card>

    <x-card body-class="p-0">
        <div class="table-responsive">
            <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                <thead><tr><th>File</th><th>Buyer</th><th>Uploaded</th><th>POs entered</th><th></th></tr></thead>
                <tbody>
                @forelse($files as $f)
                    <tr>
                        <td class="text-break">{{ $f->original_name }}@if($canReadText && ! $f->has_text)<div class="small text-muted">No text in this PDF (a scan). Found by file name only.</div>@endif</td>
                        <td>{{ $f->buyer?->buyer_name }}</td>
                        <td class="text-nowrap">{{ $f->created_at->local()->dmy() }}<div class="small text-muted">{{ $f->uploader?->name }}</div></td>
                        <td>@forelse($f->pos as $p)<a href="{{ route('po_tracking.show', $p) }}" class="me-1">{{ $p->po_no }}</a>@empty<span class="badge bg-warning text-dark">To enter</span>@endforelse</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('po_tracking.files.open', ['file' => $f] + ($term !== '' ? ['find' => $term] : [])) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>
                            @can('po_tracking.create')<a href="{{ route('po_tracking.create', ['file' => $f->id]) }}" class="btn btn-{{ $f->pos->isEmpty() ? 'primary' : 'outline-primary' }} btn-sm"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>{{ $f->pos->isEmpty() ? 'Enter PO' : 'Add another PO' }}</a>@endcan
                            @if($f->pos->isEmpty() && $f->mayBeDeletedBy(auth()->user()))
                                <form method="POST" action="{{ route('po_tracking.files.destroy', $f) }}" class="d-inline" onsubmit="return confirm('Delete this PDF? This cannot be undone.')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ $term !== '' || $buyerId ? 'No PDF found.' : ($show === 'todo' ? 'Nothing left to enter.' : 'No PDFs yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($files->hasPages())<div class="p-3">{{ $files->links() }}</div>@endif
    </x-card>
</div>
@endsection

@section('scripts')
<script>
// One PDF per request, so hundreds can be chosen at once without hitting the server's limits.
(() => {
    const form = document.getElementById('poUpload');
    if (!form || !window.fetch) return;
    const $ = (id) => document.getElementById(id);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const files = [...$('uFiles').files];
        const token = form.querySelector('[name=_token]').value;
        const buyer = $('uBuyer').value;
        let added = 0, already = 0, failed = 0;

        $('uButton').disabled = true;
        $('uErrors').replaceChildren();
        $('uProgress').classList.remove('d-none');
        const leaving = (e) => e.preventDefault();
        window.addEventListener('beforeunload', leaving);

        for (const [i, file] of files.entries()) {
            $('uText').textContent = `Uploading ${i + 1} of ${files.length}: ${file.name}`;
            const body = new FormData();
            body.append('_token', token);
            body.append('buyer_id', buyer);
            body.append('files[]', file);
            let problem = null;
            try {
                const res = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
                const json = await res.json().catch(() => ({}));
                if (res.ok) { added += json.added; already += json.already; }
                else problem = json.errors ? Object.values(json.errors)[0][0] : 'The server refused it. Sign in again and retry.';
            } catch (e) {
                problem = 'No connection. Try this file again.';
            }
            if (problem) {
                failed++;
                const li = document.createElement('li');
                li.textContent = `${file.name}: ${problem}`;
                $('uErrors').append(li);
            }
            $('uBar').style.width = `${Math.round((i + 1) / files.length * 100)}%`;
        }

        window.removeEventListener('beforeunload', leaving);
        $('uText').textContent = `${added} uploaded, ${already} already here, ${failed} failed.`;
        $('uButton').disabled = false;
        if (!failed) setTimeout(() => { window.location = @json(route('po_tracking.files.index')); }, 1200);
    });
})();
</script>
@endsection
