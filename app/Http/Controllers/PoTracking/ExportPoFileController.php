<?php

namespace App\Http\Controllers\PoTracking;

use App\Http\Controllers\Controller;
use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Services\ExportPos;
use App\Services\PdfText;
use App\Services\PoPdfMatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** The PO PDFs: upload (many at once), list, open, link to a PO that exists. */
class ExportPoFileController extends Controller
{
    use ChecksPoBuyer;

    public function index(Request $request, PdfText $pdf)
    {
        $term = trim((string) $request->query('q', ''));
        $buyerId = $request->integer('buyer_id') ?: null;
        $scoped = fn () => $this->onlyMyBuyers(ExportPoFile::query(), $request);
        $todo = $scoped()->doesntHave('pos')->count();
        // The PDFs waiting for entry come first; with none waiting, or a search, show them all.
        $show = in_array($request->query('show'), ['all', 'todo'], true) ? $request->query('show') : ($todo > 0 && $term === '' ? 'todo' : 'all');

        $files = $scoped()
            ->select(['id', 'buyer_id', 'original_name', 'file_size', 'uploaded_by', 'created_at'])
            ->selectRaw('case when text is null then 0 else 1 end as has_text')
            ->with(['buyer:id,buyer_name', 'uploader:id,name', 'pos:id,po_no'])
            ->when($buyerId, fn ($q) => $q->where('buyer_id', $buyerId))
            ->when($show === 'todo', fn ($q) => $q->doesntHave('pos'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereLike('original_name', "%{$term}%")->orWhereLike('text', "%{$term}%")))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('po-tracking.files', [
            'files' => $files, 'term' => $term, 'buyerId' => $buyerId, 'show' => $show,
            'buyers' => $this->buyers($request),
            'todo' => $todo, 'total' => $scoped()->count(),
            'canReadText' => $pdf->available(),
        ]);
    }

    /** The page sends one PDF per request; without JavaScript the form sends them together. */
    public function store(Request $request, PdfText $pdf, PoPdfMatcher $matcher)
    {
        $data = $request->validate([
            'buyer_id' => ['required', 'integer', 'exists:buyers,id'],
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'mimes:pdf', 'max:30720'],
        ], [
            'buyer_id.required' => 'Choose the buyer.',
            'files.required' => 'Choose at least one PDF.',
            'files.max' => 'Choose up to 20 PDFs at a time.',
            'files.*.mimes' => 'Only PDF files can be uploaded.',
            'files.*.max' => 'The PDF is too large. The limit is 30 MB.',
            'files.*.uploaded' => 'The PDF could not be uploaded. It may be too large.',
        ]);
        $this->checkBuyer($request, (int) $data['buyer_id']);

        $added = 0;
        $already = 0;
        $matches = 0;
        foreach ($request->file('files') as $upload) {
            $file = $this->keep($upload, (int) $data['buyer_id'], $request, $pdf);
            $file ? $added++ : $already++;
            $matches += $file ? $matcher->count($file) : 0;
        }

        if ($request->expectsJson()) {
            return response()->json(['added' => $added, 'already' => $already, 'matches' => $matches]);
        }

        $message = $added . ' PDF(s) uploaded.' . ($already ? ' ' . $already . ' already here.' : '');

        return redirect()->route($matches && $request->user()->can('po_tracking.edit') ? 'po_tracking.files.match' : 'po_tracking.files.index')->with($added ? 'success' : 'warning', $message);
    }

    public function open(Request $request, ExportPoFile $file)
    {
        $this->checkBuyer($request, (int) $file->buyer_id);
        abort_unless(Storage::disk('local')->exists($file->file_path), 404);

        // ?find=7770271 opens the PDF at the page of that PO.
        if ($request->filled('find')) {
            $page = $file->pageOf($request->string('find')->toString());

            return redirect()->to(route('po_tracking.files.open', $file) . ($page ? '#page=' . $page : ''));
        }

        // ?download=1 saves the same file under its own name instead of showing it.
        return Storage::disk('local')->response($file->file_path, $file->original_name, [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    /** A revised PDF of a PO that is already entered: link it, then change what is new. */
    public function link(Request $request, ExportPoFile $file, ExportPos $service)
    {
        $this->checkBuyer($request, (int) $file->buyer_id);
        $data = $request->validate(['link_po_no' => ['required', 'string', 'max:80']], ['link_po_no.required' => 'Enter the PO number.']);

        $po = ExportPo::where('buyer_id', $file->buyer_id)->where('po_key', ExportPo::keyFor($data['link_po_no']))->first();
        if (! $po) {
            throw ValidationException::withMessages(['link_po_no' => 'No PO ' . $data['link_po_no'] . ' of this buyer has been entered yet.']);
        }
        $service->attach($po, $file, $request->user());

        return redirect()->route('po_tracking.edit', ['po' => $po, 'file' => $file->id])
            ->with('success', 'PDF linked to this PO. Change what is new on it and save.');
    }

    /** PDFs that show the number of a PO entered without its PDF, for a person to confirm. */
    public function match(Request $request, PoPdfMatcher $matcher)
    {
        set_time_limit(180);
        $buyerId = $request->integer('buyer_id') ?: null;

        return view('po-tracking.match', $matcher->find($this->onlyMyBuyers(ExportPoFile::query(), $request)->when($buyerId, fn ($q, $id) => $q->where('buyer_id', $id))) + [
            'buyers' => $this->buyers($request), 'buyerId' => $buyerId,
            'missing' => $this->onlyMyBuyers(ExportPo::query(), $request)->when($buyerId, fn ($q, $id) => $q->where('buyer_id', $id))->doesntHave('files')->count(),
        ]);
    }

    /** Links the confirmed pairs, "file-po". The details of the POs stay as they are. */
    public function linkMatches(Request $request, ExportPos $service)
    {
        $pairs = $request->validate(['pairs' => ['required', 'array', 'max:900'], 'pairs.*' => ['string', 'regex:/^\d{1,18}-\d{1,18}$/']], ['pairs.required' => 'Tick at least one PO.'])['pairs'];
        $pairs = array_map(fn ($pair) => array_map('intval', explode('-', $pair)), array_unique($pairs));
        $files = $this->onlyMyBuyers(ExportPoFile::query(), $request)->select(['id', 'buyer_id', 'original_name'])->findMany(array_column($pairs, 0))->keyBy('id');
        $pos = ExportPo::findMany(array_column($pairs, 1))->keyBy('id');

        $linked = DB::transaction(function () use ($pairs, $files, $pos, $service, $request) {
            $linked = 0;
            foreach ($pairs as [$fileId, $poId]) {
                [$file, $po] = [$files->get($fileId), $pos->get($poId)];
                if ($file && $po && (int) $file->buyer_id === (int) $po->buyer_id) {
                    $service->attach($po, $file, $request->user());
                    $linked++;
                }
            }

            return $linked;
        });

        return redirect()->route('po_tracking.files.match', array_filter(['buyer_id' => $request->integer('buyer_id')]))
            ->with('success', number_format($linked) . ($linked === 1 ? ' PO has' : ' POs have') . ' the PDF now. The PO details were not changed.');
    }

    /** Upload a PDF straight onto a PO. */
    public function attach(Request $request, ExportPo $po, PdfText $pdf, ExportPos $service, PoPdfMatcher $matcher)
    {
        $this->checkBuyer($request, (int) $po->buyer_id);
        $upload = $request->validate(['pdf' => ['required', 'file', 'mimes:pdf', 'max:30720']], [
            'pdf.required' => 'Choose the PDF first.', 'pdf.mimes' => 'Only PDF files can be uploaded.',
            'pdf.max' => 'The PDF is too large. The limit is 30 MB.', 'pdf.uploaded' => 'The PDF could not be uploaded. It may be too large.',
        ])['pdf'];

        // The same PDF may be here already, for another PO on it.
        $file = $this->keep($upload, (int) $po->buyer_id, $request, $pdf)
            ?? ExportPoFile::where('sha256', hash_file('sha256', $upload->getRealPath()))->firstOrFail();
        if ((int) $file->buyer_id !== (int) $po->buyer_id) {
            throw ValidationException::withMessages(['pdf' => 'This PDF is already in the system under another buyer.']);
        }
        $service->attach($po, $file, $request->user());

        $back = redirect()->route('po_tracking.show', $po);

        return $matcher->shows($file, $po) ? $back->with('success', 'PDF added to this PO. The PO details were not changed.')
            : $back->with('warning', 'PDF added, but this PO number was not found in it. Open the PDF and check. If it is the wrong one, press Take off PO.');
    }

    public function detach(Request $request, ExportPo $po, ExportPoFile $file, ExportPos $service)
    {
        $this->checkBuyer($request, (int) $po->buyer_id);
        $service->detach($po, $file, $request->user());

        return redirect()->route('po_tracking.show', $po)->with('success', 'PDF taken off this PO. The file is kept under PO PDFs.');
    }

    public function destroy(Request $request, ExportPoFile $file)
    {
        $this->checkBuyer($request, (int) $file->buyer_id);
        abort_unless($file->mayBeDeletedBy($request->user()), 403);
        if ($file->pos()->exists()) {
            return back()->with('error', 'A PO was entered from this PDF, so it cannot be deleted. Delete that PO first.');
        }

        $path = $file->file_path;
        $file->delete();
        Storage::disk('local')->delete($path);

        return back()->with('success', 'PDF deleted.');
    }

    /** Null when this very PDF is already here. */
    private function keep(UploadedFile $upload, int $buyerId, Request $request, PdfText $pdf): ?ExportPoFile
    {
        $hash = hash_file('sha256', $upload->getRealPath());
        if (ExportPoFile::where('sha256', $hash)->exists()) {
            return null;
        }

        $text = $pdf->read($upload->getRealPath());
        $path = $upload->store('po-tracking/' . $buyerId, 'local');

        try {
            return ExportPoFile::create([
                'buyer_id' => $buyerId, 'original_name' => mb_substr($upload->getClientOriginalName(), 0, 255), 'file_path' => $path,
                'file_size' => $upload->getSize(), 'sha256' => $hash, 'text' => $text, 'uploaded_by' => $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($path);

            return null;
        }
    }
}
