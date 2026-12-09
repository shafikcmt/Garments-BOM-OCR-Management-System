<?php

namespace App\Services;

use App\Models\MaterialCategory;
use App\Models\MaterialItem;
use App\Models\MaterialOption;
use Illuminate\Database\UniqueConstraintViolationException;

/** Naming, SKU, duplicate detection and learned suggestions for the Production Item Master. */
class MaterialItemService
{
    /** Only the category's own fields, trimmed, empty ones dropped. @return array<string, string> */
    public function cleanSpecs(MaterialCategory $category, array $input): array
    {
        $out = [];
        foreach ($category->fields() as $f) {
            $v = trim((string) ($input[$f['key']] ?? ''));
            if ($v !== '') {
                $out[$f['key']] = mb_substr($v, 0, 120);
            }
        }

        return $out;
    }

    /**
     * "Thread - Polyester Spun Tex 27 - White": category, the details in order,
     * then the colour last. The JavaScript on the form builds the same text.
     */
    public function nameFor(MaterialCategory $category, array $specs): string
    {
        $parts = [];
        $color = '';
        foreach ($category->fields() as $f) {
            $v = trim((string) ($specs[$f['key']] ?? ''));
            if ($v === '') {
                continue;
            }
            if ($f['key'] === 'color') {
                $color = $v;
            } else {
                $parts[] = $v;
            }
        }

        return $category->name . ($parts ? ' - ' . implode(' ', $parts) : '') . ($color !== '' ? ' - ' . $color : '');
    }

    /** Same category + same details (any capitals or spacing) = the same item. */
    public function signature(MaterialCategory $category, array $specs, ?string $articleNo = null): string
    {
        ksort($specs);
        $flat = collect($specs)->map(fn ($v, $k) => $k . '=' . mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $v))))->implode('|');

        return md5($category->id . '|' . $flat . '|' . mb_strtolower(trim((string) $articleNo)));
    }

    /** @return \Illuminate\Support\Collection<int, MaterialItem> */
    public function duplicates(string $signature, ?int $exceptId = null)
    {
        return MaterialItem::query()->where('spec_signature', $signature)
            ->when($exceptId, fn ($q) => $q->where('id', '<>', $exceptId))->limit(5)->get();
    }

    /** Next SKU for the category: THD-00012. Retries if two people save at once. */
    public function createItem(MaterialCategory $category, array $attributes): MaterialItem
    {
        for ($try = 0; $try < 5; $try++) {
            try {
                $item = new MaterialItem($attributes);
                $item->item_type_id = $category->item_type_id;
                $item->category_id = $category->id;
                $item->sku = $this->nextSku($category);
                $item->save();

                return $item;
            } catch (UniqueConstraintViolationException $e) {
                if ($try === 4) {
                    throw $e;
                }
            }
        }
        throw new \RuntimeException('Could not create the item code.');
    }

    public function nextSku(MaterialCategory $category): string
    {
        $last = MaterialItem::where('category_id', $category->id)->orderByDesc('id')->value('sku');
        $seq = $last && preg_match('/(\d+)$/', $last, $m) ? ((int) $m[1]) + 1 : 1;

        return $category->short_code . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }

    /** Remember a new value (a colour, a material) so it is offered next time. */
    public function learn(MaterialCategory $category, array $specs): void
    {
        $known = MaterialOption::query()->whereIn('field_key', array_keys($specs))
            ->where(fn ($q) => $q->whereNull('category_id')->orWhere('category_id', $category->id))
            ->get(['field_key', 'value'])
            ->map(fn ($o) => $o->field_key . '|' . mb_strtolower(trim($o->value)))->all();

        foreach ($specs as $key => $value) {
            if (! in_array($key . '|' . mb_strtolower($value), $known, true) && mb_strlen($value) <= 60) {
                MaterialOption::create(['field_key' => $key, 'category_id' => $category->id, 'value' => $value]);
            }
        }
    }

    /** Suggestions per field for one category. @return array<string, list<string>> */
    public function suggestions(MaterialCategory $category): array
    {
        $keys = collect($category->fields())->pluck('key')->all();

        return MaterialOption::query()->whereIn('field_key', $keys)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('category_id')->orWhere('category_id', $category->id))
            ->orderBy('value')->get(['field_key', 'value'])
            ->groupBy('field_key')->map(fn ($g) => $g->pluck('value')->unique()->values()->all())->all();
    }
}
