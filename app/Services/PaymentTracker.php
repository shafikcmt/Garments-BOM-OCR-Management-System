<?php

namespace App\Services;

use App\Models\ExcelCell;
use App\Models\ExcelRow;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestItem;
use App\Models\SalesContract;
use Illuminate\Support\Collection;

/**
 * The Accounts payment tracker: one row per PI line of every PRA that has been PREPARED
 * (submitted), whatever step of approval or payment it has reached. Everything that already
 * lives in the PRA and the Workspace is filled in automatically; Accounts only add the few
 * payment details the system does not hold (stored in the PRA's own `data.account`).
 */
class PaymentTracker
{
    /** Statuses that are not "prepared yet" or are no longer a live payment. */
    public const EXCLUDED = ['preview', 'draft', PaymentRequest::STATUS_REJECTED, PaymentRequest::STATUS_CANCELLED];

    public const PAYMENT_TYPES = ['LC', 'TT', 'RTGS', 'BFTN', 'Cash', 'CAD'];

    /** Columns Accounts add by hand, per PRA. */
    public const DETAIL_FIELDS = ['payment_type', 'lc_open_date', 'lc_commission', 'swift_charge', 'stamp_duty', 'acceptance_commission', 'remarks'];

    public function __construct(private HeaderAliasResolver $headers, private BookingPoSourceService $source)
    {
    }

    /**
     * @param  callable(\Illuminate\Database\Eloquent\Builder): void  $scope  the viewer's buyer scope
     * @param  array{q?: string, buyer?: string, season?: string, sc?: string, state?: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(callable $scope, array $filters = []): Collection
    {
        $query = PaymentRequest::query()
            ->whereNotIn('status', self::EXCLUDED)
            ->with(['items', 'createdBy:id,name'])
            ->withCount('items');
        $scope($query);

        $pras = $query->orderByDesc('id')->limit(1500)->get();
        app(PaymentPosition::class)->annotate($pras);

        $items = $pras->flatMap->items;
        $rowIds = $items->pluck('excel_row_id')->filter()->unique()->values();

        $payRefByRow = $this->paymentRefsByRow($rowIds);
        $scByRow = $this->salesContractsByRow($items);

        $rows = collect();
        $sl = 0;

        foreach ($pras as $pra) {
            $account = (array) data_get($pra->data, 'account', []);
            $first = true;

            foreach ($pra->items as $item) {
                /** @var PaymentRequestItem $item */
                $ref = $payRefByRow[$item->excel_row_id] ?? null;
                $refValue = filled($ref) ? $ref : ($pra->data['payment_reference'] ?? null);
                $done = filled($ref) || $pra->payment_state === 'paid';
                $scNo = data_get($item->data, 'sales_contract') ?: ($scByRow[$item->excel_row_id] ?? null);

                $sl++;
                $rows->push([
                    'sl' => $sl,
                    'pra_id' => $pra->id,
                    'first_of_pra' => $first,
                    'pra_no' => $pra->request_no,
                    'pra_status' => $pra->status,
                    'buyer' => trim((string) ($item->buyer_name ?: $pra->buyer_name)),
                    'season' => trim((string) ($item->season_name ?: $pra->season_name)),
                    'supplier' => trim((string) ($item->supplier_name ?: $pra->supplier_name)),
                    'style' => (string) $item->style_name,
                    'po_no' => (string) $item->po_no,
                    'pi_no' => (string) $item->pi_number,
                    'item' => (string) $item->material_description,
                    'qty' => $item->qty !== null ? (float) $item->qty : null,
                    'pi_value' => (float) $item->pi_amount,
                    'delivery_term' => (string) $item->delivery_term,
                    'payment_term' => (string) $item->payment_term,
                    'sc_no' => trim((string) $scNo),
                    'sc_key' => SalesContract::keyFor($scNo),
                    'payment_ref' => (string) ($refValue ?? ''),
                    'submitted' => $pra->created_at?->format('Y-m-d'),
                    'approved' => $pra->approved_at?->format('Y-m-d'),
                    'prepared_by' => $pra->createdBy?->name,
                    'required_date' => $item->payment_required_date?->format('Y-m-d'),
                    'done' => $done,
                    'status' => $done ? 'Payment Done' : 'Payment Pending',
                    'account' => $account,
                ]);
                $first = false;
            }
        }

        return $this->filter($rows, $filters)->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function filter(Collection $rows, array $filters): Collection
    {
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $buyer = trim((string) ($filters['buyer'] ?? ''));
        $season = trim((string) ($filters['season'] ?? ''));
        $sc = SalesContract::keyFor($filters['sc'] ?? '');
        $state = (string) ($filters['state'] ?? '');

        return $rows->filter(function (array $r) use ($q, $buyer, $season, $sc, $state) {
            if ($buyer !== '' && $r['buyer'] !== $buyer) return false;
            if ($season !== '' && $r['season'] !== $season) return false;
            if ($sc !== '' && $r['sc_key'] !== $sc) return false;
            if ($state === 'pending' && $r['done']) return false;
            if ($state === 'done' && ! $r['done']) return false;
            if ($q !== '') {
                $hay = mb_strtolower(implode(' ', [$r['pra_no'], $r['supplier'], $r['po_no'], $r['pi_no'], $r['style'], $r['sc_no'], $r['buyer'], $r['payment_ref']]));
                if (! str_contains($hay, $q)) return false;
            }

            return true;
        });
    }

    /** @return array<int, string> workspace row id => Pmt Doc No */
    private function paymentRefsByRow(Collection $rowIds): array
    {
        $headerId = $this->headers->resolveHeaderId('pmt_doc_no');
        if (! $headerId || $rowIds->isEmpty()) {
            return [];
        }

        $found = [];
        foreach ($rowIds->chunk(900) as $chunk) {
            ExcelCell::where('header_id', $headerId)->whereIn('row_id', $chunk->all())
                ->whereNotNull('value')->where('value', '!=', '')
                ->get(['row_id', 'value'])
                ->each(function ($cell) use (&$found) { $found[(int) $cell->row_id] = trim((string) $cell->value); });
        }

        return $found;
    }

    /** Sales Contract of the Workspace row, only for lines whose saved snapshot has none. @return array<int, string> */
    private function salesContractsByRow(Collection $items): array
    {
        $need = $items->filter(fn ($i) => ! data_get($i->data, 'sales_contract') && $i->excel_row_id)->pluck('excel_row_id')->unique();
        $found = [];

        foreach ($need->chunk(200) as $chunk) {
            ExcelRow::with('cells.header')->whereIn('id', $chunk->all())->get()->each(function (ExcelRow $row) use (&$found) {
                $value = $this->source->sourceValueForRow($row, 'sales_contract');
                if (filled($value)) {
                    $found[(int) $row->id] = $value;
                }
            });
        }

        return $found;
    }
}
