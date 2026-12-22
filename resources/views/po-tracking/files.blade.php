@extends('layouts.app')

@section('title', 'PO PDFs')

@section('content')
@include('po-tracking._ui')
<style>
    .pt-upload { display: grid; grid-template-columns: minmax(180px, 260px) minmax(0, 1fr) auto; gap: 12px; align-items: center; margin: 0; }
    .pt-upload .form-select, .pt-upload .btn { height: 52px; border-radius: 11px; font-weight: 600; }
    .pt-drop { position: relative; display: flex; align-items: center; gap: 10px; height: 52px; margin: 0; padding: 0 16px; border: 1.5px dashed #b9c8e6; border-radius: 11px; background: #f8faff; color: #475569; font-weight: 600; font-size: 14px; cursor: pointer; transition: background .15s, border-color .15s; }
    .pt-drop i { font-size: 20px; color: #2563eb; } .pt-drop span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pt-drop:hover, .pt-drop.over, .pt-drop:focus-within { border-color: #2563eb; background: #eef3ff; } .pt-drop.has { border-style: solid; border-color: #16a34a; background: #f0faf4; color: #0b6b4a; }
    .pt-drop input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    @media (max-width: 767.98px) { .pt-upload { grid-template-columns: 1fr; } }
</style>
@php $link = fn (string $to) => route('po_tracking.files.index', array_filter(['show' => $to, 'q' => $term, 'buyer_id' => $buyerId])); @endphp
<div class="container-fluid pt">
    <x-page-header icon="file-earmark-pdf" eyebrow="PO Tracking" title="PO PDFs">
        <x-slot:actions><a href="{{ route('po_tracking.index') }}" class="btn btn-outline-secondary"><i class="bi bi-list-check me-1" aria-hidden="true"></i>Buyer POs</a></x-slot:actions>
    </x-page-header>
    <x-flash />

    @can('po_tracking.create')
        <div class="pt-card pt-pad">
            <form method="POST" action="{{ route('po_tracking.files.store') }}" enctype="multipart/form-data" class="pt-upload" id="poUpload">
                @csrf
                <select name="buyer_id" id="uBuyer" class="form-select" aria-label="Buyer of the PDFs" required><option value="">Choose the buyer</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected((int) old('buyer_id', $buyerId) === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select>
                <label class="pt-drop" id="uDrop"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i><span id="uChosen">Choose PDF files</span>
                    <input type="file" name="files[]" id="uFiles" accept="application/pdf,.pdf" multiple required></label>
                <button class="btn btn-primary px-4" id="uButton"><i class="bi bi-upload me-2" aria-hidden="true"></i>Upload</button>
            </form>
            <div class="mt-3 d-none" id="uProgress" role="status">
                <div class="progress" style="height:8px"><div class="progress-bar" id="uBar" style="width:0"></div></div>
                <div class="small mt-1" id="uText"></div>
                <ul class="small text-danger mb-0" id="uErrors"></ul>
            </div>
            @unless($canReadText)<p class="small text-muted mb-0 mt-2">The server cannot read PDF text yet, so the search finds a PDF by its file name only. Ask IT to install poppler-utils.</p>@endunless
        </div>
    @endcan

    <div class="pt-card">
        <div class="pt-pad d-flex flex-wrap align-items-center gap-3 border-bottom">
            <div class="pt-chips" role="group" aria-label="Which PDFs to show">
                @foreach(['todo' => ['To enter', $todo], 'all' => ['All PDFs', $total]] as $k => [$label, $n])
                    <a href="{{ $link($k) }}" class="pt-chip {{ $show === $k ? 'active' : '' }}" @if($show === $k) aria-current="true" @endif>{{ $label }} <b>{{ $n }}</b></a>
                @endforeach
            </div>
            <form method="GET" class="pt-filter flex-grow-1 justify-content-end" role="search">
                <input type="hidden" name="show" value="{{ $show }}">
                <input type="search" name="q" value="{{ $term }}" class="form-control grow" style="max-width:380px" placeholder="File name, or text in the PDF" aria-label="Search">
                <select name="buyer_id" class="form-select" aria-label="Buyer" onchange="this.form.submit()"><option value="">All buyers</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected($buyerId === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select>
                <button class="btn btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                @if($term !== '' || $buyerId)<a href="{{ route('po_tracking.files.index', ['show' => $show]) }}" class="btn btn-light border"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
            </form>
        </div>
        @if($files->isEmpty())
            @php $filtered = $term !== '' || $buyerId; @endphp
            <div class="pt-empty">
                <span class="pt-ico {{ $filtered || $total === 0 ? 'muted' : 'success' }}"><i class="bi bi-{{ $filtered ? 'search' : ($total === 0 ? 'file-earmark-pdf' : 'check2-circle') }}" aria-hidden="true"></i></span>
                <strong>{{ $filtered ? 'No PDF found' : ($total === 0 ? 'No PDFs yet' : 'Every PDF is entered') }}</strong>
                @if($show === 'todo' && $total > 0)<a href="{{ $link('all') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-files me-1" aria-hidden="true"></i>Show all PDFs</a>@endif
            </div>
        @else
        <div class="table-responsive">
            <table class="table gx-table align-middle mb-0" style="min-width:0">
                <thead><tr><th>File</th><th>Buyer</th><th>POs entered</th><th></th></tr></thead>
                <tbody>
                @foreach($files as $f)
                    <tr>
                        <td><div class="pt-file"><span class="pt-ico {{ $f->pos->isEmpty() ? 'warning' : 'success' }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i></span>
                            <div class="text-break">{{ $f->original_name }}<div class="pt-sub">{{ $f->created_at->local()->dmy() }}, {{ $f->uploader?->name }}</div>
                            @if($canReadText && ! $f->has_text)<div class="pt-sub soon">A scan without text: found by its file name only</div>@endif</div></div></td>
                        <td>{{ $f->buyer?->buyer_name }}</td>
                        <td><div class="pt-chips">@forelse($f->pos as $p)<a href="{{ route('po_tracking.show', $p) }}" class="pt-chip done py-1 px-2">{{ $p->po_no }}</a>@empty<span class="pt-pill warning">To enter</span>@endforelse</div></td>
                        <td><div class="pt-acts">
                            @include('po-tracking._pdf_buttons', ['file' => $f, 'find' => $term])
                            @can('po_tracking.create')<a href="{{ route('po_tracking.create', ['file' => $f->id]) }}" class="btn btn-{{ $f->pos->isEmpty() ? 'primary' : 'outline-primary' }} btn-sm"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>{{ $f->pos->isEmpty() ? 'Enter PO' : 'Add another PO' }}</a>@endcan
                            @if($f->pos->isEmpty() && $f->mayBeDeletedBy(auth()->user()))
                                <form method="POST" action="{{ route('po_tracking.files.destroy', $f) }}" onsubmit="return confirm('Delete this PDF? This cannot be undone.')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>
                            @endif
                        </div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
        @if($files->hasPages())<div class="p-3">{{ $files->links() }}</div>@endif
    </div>
</div>
@endsection

@section('scripts')
<script>
// One PDF per request, so hundreds can be chosen at once without hitting the server's limits.
(() => {
    const form = document.getElementById('poUpload');
    if (!form || !window.fetch) return;
    const $ = (id) => document.getElementById(id);

    // Drop the PDFs on the box, or press it to choose them.
    const drop = $('uDrop');
    const chosen = () => {
        const n = $('uFiles').files.length;
        $('uChosen').textContent = n === 0 ? 'Drop PDFs here, or click to choose' : n === 1 ? $('uFiles').files[0].name : `${n} PDFs chosen`;
        drop.classList.toggle('has', n > 0);
    };
    $('uFiles').addEventListener('change', chosen);
    ['dragover', 'dragleave', 'drop'].forEach((name) => drop.addEventListener(name, (event) => {
        event.preventDefault();
        drop.classList.toggle('over', name === 'dragover');
        if (name !== 'drop') return;
        const pdfs = new DataTransfer();
        [...event.dataTransfer.files].filter((f) => /\.pdf$/i.test(f.name)).forEach((f) => pdfs.items.add(f));
        $('uFiles').files = pdfs.files;
        chosen();
    }));
    chosen();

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
