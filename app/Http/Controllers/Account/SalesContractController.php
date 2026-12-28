<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\SalesContract;
use App\Support\Concerns\ScopesToAssignedBuyers;
use App\Support\SheetPaste;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The export SC/LC list behind the back-to-back dashboard: add / edit one, or paste many from Excel. */
class SalesContractController extends Controller
{
    use ScopesToAssignedBuyers;

    public function index(Request $request)
    {
        $editing = $request->query('edit') ? SalesContract::find((int) $request->query('edit')) : null;

        return view('account.contracts', [
            'contracts' => SalesContract::query()->tap(fn ($q) => $this->applyBuyerScopeToNames($q))->orderByDesc('lc_date')->orderByDesc('id')->get(),
            'editing' => $editing && $this->allowsBuyerName($editing->buyer_name) ? $editing : null,
            'canEdit' => $request->user()->hasAnyRole(['account', 'admin']),
        ]);
    }

    public function save(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['account', 'admin']), 403);

        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'sc_no' => ['required', 'string', 'max:120'],
            'buyer_name' => ['nullable', 'string', 'max:120'],
            'season_name' => ['nullable', 'string', 'max:60'],
            'importer' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'lc_date' => ['nullable', 'date'],
            'last_shipment_date' => ['nullable', 'date'],
            'btb_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'lien_bank' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['running', 'closed'])],
            'shipped_qty' => ['nullable', 'numeric', 'min:0'],
            'shipped_value' => ['nullable', 'numeric', 'min:0'],
        ]);

        $key = SalesContract::keyFor($data['sc_no']);
        $existing = SalesContract::where('sc_key', $key)->first();
        $contract = ! empty($data['id']) ? SalesContract::findOrFail((int) $data['id']) : $existing;

        if ($existing && $contract && $existing->id !== $contract->id) {
            return back()->withInput()->withErrors(['sc_no' => 'That SC/LC number already exists.']);
        }

        $this->assertBuyerNameAccess($contract?->buyer_name);
        $this->assertBuyerNameAccess($data['buyer_name'] ?? null);

        unset($data['id']);
        $contract ? $contract->update($data) : SalesContract::create($data);

        return redirect()->route('account.contracts.index')->with('success', 'Sales contract saved.');
    }

    public function destroy(Request $request, SalesContract $contract)
    {
        abort_unless($request->user()->hasAnyRole(['account', 'admin']), 403);
        $this->assertBuyerNameAccess($contract->buyer_name);
        $contract->delete();

        return redirect()->route('account.contracts.index')->with('success', 'Sales contract removed from the list.');
    }

    /**
     * Paste rows copied from Excel. Column order, as in the Dashboard sheet of the old tracker:
     * SC/LC No | LC Date | Last Shipment Date | SC/LC Amount | Importer | Buyer | Season | BTB %
     * then, optional: Lien Bank | Season Status | Total Shipped Qty | Total Shipped Value.
     * A heading row is skipped. An SC/LC number already in the list is updated.
     */
    public function import(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['account', 'admin']), 403);
        $text = (string) $request->validate(['pasted' => ['required', 'string', 'max:300000']])['pasted'];

        $created = $updated = $skipped = $noAccess = 0;

        foreach (SheetPaste::rows($text) as $cells) {
            $cells = array_pad($cells, 12, '');
            $scNo = trim($cells[0]);
            $amount = SheetPaste::number($cells[3]);

            // Heading row, or a row without an SC/LC number and amount.
            if ($scNo === '' || $amount === null || preg_match('/lc\s*\/?\s*sc|sc\s*\/\s*lc/i', $scNo) && ! preg_match('/\d/', $scNo)) {
                $skipped++;
                continue;
            }

            $btb = SheetPaste::number($cells[7]);
            if ($btb !== null && $btb <= 1) {
                $btb *= 100; // 0.55 from Excel means 55%
            }
            $status = strtolower(trim($cells[9])) === 'closed' ? 'closed' : 'running';

            $values = [
                'sc_no' => $scNo,
                'lc_date' => SheetPaste::date($cells[1]),
                'last_shipment_date' => SheetPaste::date($cells[2]),
                'amount' => $amount,
                'importer' => trim($cells[4]) ?: null,
                'buyer_name' => trim($cells[5]) ?: null,
                'season_name' => trim($cells[6]) ?: null,
                'btb_percent' => $btb ?? 55,
                'lien_bank' => trim($cells[8]) ?: null,
                'status' => $status,
                'shipped_qty' => SheetPaste::number($cells[10]),
                'shipped_value' => SheetPaste::number($cells[11]),
            ];

            $existing = SalesContract::where('sc_key', SalesContract::keyFor($scNo))->first();
            if (! $this->allowsBuyerName($values['buyer_name']) || ($existing && ! $this->allowsBuyerName($existing->buyer_name))) {
                $noAccess++;
                continue;
            }
            $existing ? $existing->update($values) : SalesContract::create($values);
            $existing ? $updated++ : $created++;
        }

        return redirect()->route('account.contracts.index')
            ->with('success', "Pasted rows read: {$created} added, {$updated} updated".($skipped ? ", {$skipped} skipped (heading or incomplete)" : '').($noAccess ? ", {$noAccess} left out (another buyer)" : '').'.');
    }
}
