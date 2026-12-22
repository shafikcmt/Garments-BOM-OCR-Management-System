<?php

namespace App\Http\Controllers\PoTracking;

use App\Http\Controllers\Controller;
use App\Services\ExportPoImport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Upload of earlier tracking data from Excel: upload, check, then add. */
class ExportPoImportController extends Controller
{
    use ChecksPoBuyer;

    public const CURRENCIES = ['USD', 'EUR', 'GBP'];

    public function index(Request $request, ExportPoImport $import)
    {
        $data = $this->waiting($request);
        if ($data === null) {
            return view('po-tracking.import', ['data' => null, 'batches' => $import->batches($request->user())]);
        }

        $buyers = $this->buyers($request);
        // First the system's guess; after "Check again" what the person chose.
        $chosen = $request->has('buyer') ? $this->chosen($request, $data)
            : collect($data['buyers'])->mapWithKeys(fn ($b) => [$b['key'] => $import->guessBuyer($b['name'], $buyers)])->filter()->all();
        $plan = $import->plan($data, $chosen);

        return view('po-tracking.import', [
            'data' => $data, 'buyers' => $buyers, 'chosen' => $chosen, 'plan' => $plan, 'import' => $import,
            'currencies' => $this->currencies($request, $data), 'perBuyer' => collect($data['pos'])->countBy('buyer'),
            'notes' => collect($plan['add'])->filter(fn ($po) => $po['notes'] !== [])->values(),
            'preview' => collect($plan['add'])->sortByDesc(fn ($po) => $import->firstIhod($po) ?? '')->take(10),
        ]);
    }

    public function upload(Request $request, ExportPoImport $import)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xlsm,xls', 'max:20480']], [
            'file.required' => 'Choose the Excel file first.', 'file.mimes' => 'Choose an Excel file (.xlsx).', 'file.max' => 'The file is larger than 20 MB.',
        ]);
        set_time_limit(180);
        ini_set('memory_limit', '768M'); // a workbook of a few thousand rows needs more than PHP's usual 128 MB

        try {
            $data = $import->read($request->file('file')->getRealPath());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::warning('PO Tracking: an Excel file could not be read.', ['error' => $e->getMessage()]);

            return back()->withErrors(['file' => 'The Excel file could not be read. Open it in Excel, save it as .xlsx and try again.']);
        }
        if ($data['pos'] === []) {
            return back()->withErrors(['file' => 'No PO was found under the headings of the sheet.']);
        }

        // Only what was read is kept, until it is added or cancelled. Nothing is entered yet.
        Storage::disk('local')->put($this->path($request), json_encode($data + [
            'batch' => Str::random(24), 'name' => Str::limit($request->file('file')->getClientOriginalName(), 150),
        ]));

        return redirect()->route('po_tracking.import.index');
    }

    public function save(Request $request, ExportPoImport $import)
    {
        $data = $this->waiting($request);
        if ($data === null || ! hash_equals($data['batch'], (string) $request->input('batch'))) {
            return redirect()->route('po_tracking.import.index')->with('warning', 'This upload was already added or replaced. Nothing was added now.');
        }
        set_time_limit(180);

        try {
            $added = $import->save($data, $this->chosen($request, $data), $this->currencies($request, $data), $data['batch'], $request->user());
        } catch (UniqueConstraintViolationException) {
            return back()->with('warning', 'Someone entered one of these POs just now. Nothing was added. Check the list and press the button again.');
        }
        if ($added === 0) {
            return back()->with('warning', 'There was no PO to add. Choose the buyers first.');
        }
        Storage::disk('local')->delete($this->path($request));

        return redirect()->route('po_tracking.index')->with('success', number_format($added) . ($added === 1 ? ' PO' : ' POs') . ' added from Excel.');
    }

    public function cancel(Request $request)
    {
        Storage::disk('local')->delete($this->path($request));

        return redirect()->route('po_tracking.import.index')->with('success', 'Upload cancelled. Nothing was added.');
    }

    public function undo(Request $request, string $batch, ExportPoImport $import)
    {
        ['deleted' => $deleted, 'kept' => $kept] = $import->undo($batch, $request->user());

        return redirect()->route('po_tracking.import.index')->with('success', number_format($deleted) . ' POs of that upload were deleted.'
            . ($kept ? ' ' . number_format($kept) . ' were kept, because they were changed or got a PDF after the upload.' : ''));
    }

    // ------------------------------------------------------------------

    private function path(Request $request): string
    {
        return 'po-tracking/imports/' . $request->user()->id . '.json';
    }

    private function waiting(Request $request): ?array
    {
        $json = Storage::disk('local')->exists($this->path($request)) ? Storage::disk('local')->get($this->path($request)) : null;

        return $json === null ? null : json_decode($json, true);
    }

    /** The form names a buyer by its place in the list. @return array<string, int> Excel buyer key => a buyer this person may use */
    private function chosen(Request $request, array $data): array
    {
        $allowed = $this->buyers($request)->pluck('id')->all();
        $chosen = [];
        foreach ($data['buyers'] as $i => $buyer) {
            $id = (int) $request->input("buyer.{$i}");
            if (in_array($id, $allowed, true)) {
                $chosen[$buyer['key']] = $id;
            }
        }

        return $chosen;
    }

    /** @return array<string, string> */
    private function currencies(Request $request, array $data): array
    {
        $out = [];
        foreach ($data['buyers'] as $i => $buyer) {
            $currency = $request->input("currency.{$i}");
            $out[$buyer['key']] = in_array($currency, self::CURRENCIES, true) ? $currency : self::CURRENCIES[0];
        }

        return $out;
    }
}
