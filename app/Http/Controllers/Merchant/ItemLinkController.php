<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\MaterialItem;
use App\Services\MaterialItemLinker;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * "Link BOM lines to Items": old BOM lines (Excel upload or typed by hand) that
 * are not linked to a Material Item are grouped by material; the merchant
 * confirms the item for each group. Merchandising (own buyers) and Admin.
 * Only bom_items.material_item_id changes.
 */
class ItemLinkController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request, MaterialItemLinker $linker)
    {
        $user = $request->user();
        $confined = $user->isBuyerConfined() ? $user->scopedBuyerIds() : null;
        $buyers = Buyer::active()->when($confined !== null, fn ($q) => $q->whereIn('id', $confined))->orderBy('buyer_name')->get();
        $buyerId = $buyers->firstWhere('id', (int) $request->query('buyer'))?->id;
        $term = trim((string) $request->query('q', ''));

        $all = $linker->groups($confined, $buyerId, $term);
        $page = max(1, (int) $request->query('page', 1));
        $groups = new LengthAwarePaginator($all->forPage($page, self::PER_PAGE)->values(), $all->count(), self::PER_PAGE, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);

        $items = $groups->isEmpty() ? collect() : MaterialItem::usable()->get(['id', 'sku', 'name', 'sap_code']);
        $suggestions = $groups->getCollection()->map(fn ($g) => $linker->suggest($g, $items))->all();

        return view('merchant.item-links', [
            'groups' => $groups,
            'suggestions' => $suggestions,
            'buyers' => $buyers->keyBy('id'),
            'buyerId' => $buyerId,
            'term' => $term,
            'totalLines' => $all->sum('lines'),
        ]);
    }

    public function link(Request $request, MaterialItemLinker $linker)
    {
        $data = $request->validate([
            'buyer_id' => ['required', 'integer'],
            'variants' => ['required', 'array', 'min:1', 'max:50'],
            'variants.*.description' => ['required', 'string', 'max:255'],
            'variants.*.sap_code' => ['nullable', 'string', 'max:60'],
            'item_id' => ['nullable', 'integer'],
            'sku' => ['nullable', 'string', 'max:40'],
        ]);

        abort_unless($request->user()->hasBuyerAccess((int) $data['buyer_id']), 403);

        $item = MaterialItem::usable()
            ->when(! empty($data['item_id']), fn ($q) => $q->where('id', $data['item_id']),
                fn ($q) => $q->where('sku', strtoupper(trim((string) ($data['sku'] ?? '')))))
            ->first();

        if (! $item) {
            return back()->with('warning', 'That item was not found, or it is not approved and active yet.');
        }

        $count = $linker->link((int) $data['buyer_id'], $data['variants'], $item);

        return back()->with('success', $count . ' BOM line(s) linked to ' . $item->sku . '.');
    }
}
