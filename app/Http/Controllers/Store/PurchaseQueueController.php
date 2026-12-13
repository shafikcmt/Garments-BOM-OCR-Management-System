<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\PurchaseQueueService;
use Illuminate\Http\Request;

/**
 * General Stock purchasing: the "To Purchase" queue. Approved requisition lines
 * nobody has put on a Comparative Statement yet. The Supply Chain General desk
 * ticks lines here and starts a CS from them. Read-only.
 */
class PurchaseQueueController extends Controller
{
    public function __construct(private readonly PurchaseQueueService $queue)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:final,individual'],
            'q' => ['nullable', 'string', 'max:100'],
            'requisition' => ['nullable', 'integer'],
            'section' => ['nullable', 'integer'],
            'category' => ['nullable', 'string', 'max:120'],
            'group' => ['nullable', 'in:category,requisition'],
        ]);

        // Grouped by category, as before, unless asked for by requisition. Individual
        // requisitions default to by requisition: each is one department's one-off need.
        $group = $filters['group'] ?? (($filters['type'] ?? null) === 'individual' ? 'requisition' : 'category');
        $queueFilters = array_diff_key($filters, ['group' => 1]);

        // Categories are listed from everything waiting, so picking one never hides the others from the list.
        $categories = $this->queue->lines(array_diff_key($queueFilters, ['category' => 1]))
            ->groupBy('category_name')->map->count()->sortKeys();

        // The requisitions and sections to pick from: what is waiting, before those two filters.
        $waiting = $this->queue->lines(array_diff_key($queueFilters, ['requisition' => 1, 'section' => 1]));
        $requisitions = $waiting->pluck('requisition')->unique('id')->sortBy('requisition_no')->values();
        $sections = $waiting->pluck('requisition.indentSection')->filter()->unique('id')->sortBy('name')->values();

        $lines = $this->queue->lines($queueFilters);

        // Everything still waiting (names by id), and the ids already chosen if the user is coming back
        // from the review page. The page keeps the selection across filters with these.
        $everything = $this->queue->lines()->mapWithKeys(fn ($l) => [$l->id => [
            'name' => $l->displayName(),
            'spec' => (string) $l->specification,
            'uom' => (string) ($l->uom_snapshot ?: $l->stockItem?->uom),
            'qty' => rtrim(rtrim(number_format((float) $l->outstanding_qty, 4, '.', ''), '0'), '.'),
            'rate' => $l->last_purchase_rate_snapshot !== null ? rtrim(rtrim(number_format((float) $l->last_purchase_rate_snapshot, 2, '.', ''), '0'), '.') : '',
            'cat' => $l->category_name,
            'req' => (string) $l->requisition?->requisition_no,
            'kind' => $l->requisition?->isIndividual() ? 'Individual' : 'Final',
        ]]);
        $chosen = $request->session()->has('cs_start_lines')
            ? collect((array) $request->session()->get('cs_start_lines'))->map(fn ($v) => (int) $v)->filter(fn ($id) => $everything->has($id))->values()->all()
            : null;

        $sorted = $lines->sortBy(fn ($l) => ($group === 'requisition'
            ? $l->requisition?->requisition_no.'|'.$l->sort_order
            : $l->category_name.'|'.$l->purchase_requisition_id.'|'.$l->sort_order));

        return view('store.purchasing.queue', [
            'groups' => $group === 'requisition'
                ? $sorted->groupBy('purchase_requisition_id')
                : $sorted->groupBy('category_name'),
            'group' => $group,
            'categories' => $categories,
            'requisitions' => $requisitions,
            'sections' => $sections,
            'total' => $lines->count(),
            'filters' => $filters,
            'everything' => $everything,
            'chosen' => $chosen,
            // Ticking items is for anyone who can start a CS or a PO; each button shows only for what the user may make.
            'canMakeCs' => $request->user()->can('store.purchase_cs.create'),
            'canMakePo' => $request->user()->can('store.purchase_po.create'),
            'canCreate' => $request->user()->can('store.purchase_cs.create') || $request->user()->can('store.purchase_po.create'),
        ]);
    }
}
