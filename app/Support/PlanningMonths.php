<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Which "To Be Procured for N months" groups a Monthly sheet shows beside the
 * 1 month group. The user picks them (owner, 2026-12-29); until then they were
 * always 2 and 3. The figures themselves are PlanningQty's.
 *
 * The 1 month group is the quantity that is purchased, so it always shows and
 * is not part of the list.
 */
class PlanningMonths
{
    /** What every sheet showed before the months could be chosen. */
    public const DEFAULT = [2, 3];

    public const MIN = 2;

    public const MAX = 12;

    /** More groups than this cannot be read on an A4 page. */
    public const MAX_GROUPS = 4;

    /** Remembers the user's last choice in their browser. */
    public const COOKIE = 'requisition_planning_months';

    /** @return array<string, list<mixed>> validation rules for the "months" checkboxes */
    public static function rules(): array
    {
        // 0 is the hidden field that says "the boxes were on the form": with
        // it, no box ticked means "1 month only", not "nothing was sent".
        return [
            'months' => ['nullable', 'array', 'max:'.(self::MAX_GROUPS + 1)],
            'months.*' => ['integer', 'min:0', 'max:'.self::MAX],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'months.max' => 'Choose at most '.self::MAX_GROUPS.' extra months.',
            'months.*.integer' => 'Choose months from '.self::MIN.' to '.self::MAX.'.',
            'months.*.min' => 'Choose months from '.self::MIN.' to '.self::MAX.'.',
            'months.*.max' => 'Choose months from '.self::MIN.' to '.self::MAX.'.',
        ];
    }

    /**
     * A clean list: whole numbers in range, once each, in order. Null (nothing
     * chosen yet) is the default; an empty choice stays empty.
     *
     * @return list<int>
     */
    public static function clean(mixed $months): array
    {
        if (! is_array($months)) {
            return self::DEFAULT;
        }

        return collect($months)
            ->filter(fn ($m) => is_numeric($m))
            ->map(fn ($m) => (int) $m)
            ->filter(fn (int $m) => $m >= self::MIN && $m <= self::MAX)
            ->unique()->sort()->take(self::MAX_GROUPS)->values()->all();
    }

    /**
     * The months for this request: what it asks for, else the user's last
     * choice, else the default.
     *
     * @return list<int>
     */
    public static function fromRequest(Request $request): array
    {
        if (is_array($request->input('months'))) {
            return self::clean($request->input('months'));
        }

        $saved = $request->cookie(self::COOKIE);

        return is_string($saved) ? self::clean(explode(',', $saved)) : self::DEFAULT;
    }

    /** @param  list<int>  $months */
    public static function remember(array $months): void
    {
        Cookie::queue(self::COOKIE, implode(',', $months), 60 * 24 * 365);
    }

    /**
     * The list as a link carries it; [0] keeps "1 month only" in the address.
     *
     * @param  list<int>  $months
     * @return list<int>
     */
    public static function forUrl(array $months): array
    {
        return $months ?: [0];
    }

    /** @param  list<int>  $months  e.g. "1, 2, 3" */
    public static function label(array $months): string
    {
        return implode(', ', [1, ...$months]);
    }
}
