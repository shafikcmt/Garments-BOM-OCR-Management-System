<?php

namespace App\Services;

use App\Models\BomItem;
use App\Models\MaterialItem;
use App\Models\OrderLine;
use Illuminate\Support\Collection;

/**
 * Finds BOM lines that are not linked to a Material Item, groups them by
 * material (buyer + description + SAP code), suggests approved items and links
 * a whole group at once. Nothing is linked without a person choosing it.
 */
class MaterialItemLinker
{
    /**
     * Unlinked groups, biggest first. $buyerIds null = every buyer.
     *
     * @param  list<int>|null  $buyerIds
     */
    public function groups(?array $buyerIds, ?int $buyerId = null, string $term = ''): Collection
    {
        $rows = BomItem::query()
            ->join('order_lines', 'order_lines.id', '=', 'bom_items.order_line_id')
            ->whereNull('bom_items.material_item_id')
            ->when($buyerIds !== null, fn ($q) => $q->whereIn('order_lines.buyer_id', $buyerIds))
            ->when($buyerId, fn ($q) => $q->where('order_lines.buyer_id', $buyerId))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereLike('bom_items.material_description', '%' . $term . '%')
                ->orWhereLike('bom_items.sap_code', '%' . $term . '%')))
            ->groupBy('order_lines.buyer_id', 'bom_items.material_description', 'bom_items.sap_code')
            ->selectRaw('order_lines.buyer_id as buyer_id, bom_items.material_description as description, bom_items.sap_code as sap_code, MAX(bom_items.uom) as uom, COUNT(*) as lines')
            ->get();

        // Spelling in capitals or with extra spaces is the same material.
        return $rows->groupBy(fn ($r) => $r->buyer_id . '|' . $this->norm($r->description) . '|' . $this->norm($r->sap_code))
            ->map(fn ($g) => [
                'buyer_id' => $g->first()->buyer_id,
                'description' => $g->first()->description,
                'sap_code' => $g->first()->sap_code,
                'uom' => $g->first()->uom,
                'lines' => (int) $g->sum('lines'),
                'variants' => $g->map(fn ($r) => ['description' => $r->description, 'sap_code' => $r->sap_code])->all(),
            ])->sortByDesc('lines')->values();
    }

    /**
     * Up to three approved items that look like this group: SAP code first (strong), then shared words (maybe).
     *
     * @param  Collection<int, MaterialItem>  $items
     */
    public function suggest(array $group, Collection $items): array
    {
        $sap = $this->norm($group['sap_code']);
        $words = $this->words($group['description']);
        $out = [];

        foreach ($items as $item) {
            if ($sap !== '' && $this->norm($item->sap_code) === $sap) {
                $out[] = ['item' => $item, 'level' => 'Strong', 'score' => 2];

                continue;
            }
            $itemWords = $this->words($item->name . ' ' . $item->sap_code);
            if ($words === [] || $itemWords === []) {
                continue;
            }
            $score = count(array_intersect($words, $itemWords)) / count($words);
            if ($score >= 0.6) {
                $out[] = ['item' => $item, 'level' => $score >= 0.9 ? 'Good' : 'Maybe', 'score' => $score];
            }
        }

        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($out, 0, 3);
    }

    /**
     * Link every unlinked line of this group (all spelling variants) to the item.
     *
     * @param  list<int>|null  $buyerIds
     * @return int lines linked
     */
    public function link(int $buyerId, array $variants, MaterialItem $item): int
    {
        $lineIds = OrderLine::where('buyer_id', $buyerId)->select('id');
        $count = 0;

        foreach ($variants as $v) {
            $count += BomItem::whereNull('material_item_id')
                ->whereIn('order_line_id', $lineIds)
                ->where('material_description', $v['description'])
                ->when(($v['sap_code'] ?? null) === null, fn ($q) => $q->whereNull('sap_code'), fn ($q) => $q->where('sap_code', $v['sap_code']))
                ->update(['material_item_id' => $item->id]);
        }

        return $count;
    }

    private function norm(?string $v): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $v)));
    }

    /** @return list<string> */
    private function words(?string $v): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $v), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($parts, fn ($w) => mb_strlen($w) > 1)));
    }
}
