<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Services\ProductionOverviewService;
use App\Support\ProductionFloors;
use Illuminate\Http\Request;

/** Management overview (Humana total, all reports together) and the day-by-day details behind it. */
class ProductionOverviewController extends Controller
{
    public function __construct(private ProductionOverviewService $overview)
    {
    }

    public function index(Request $request)
    {
        [$month, $upTo, $floor] = $this->filters($request);
        $d = $this->overview->build($month, $upTo, $floor);

        return view('production-reports.overview', ['d' => $d, 'filters' => $this->filterBag($month, $d['up_to'] ?? $upTo, $floor)]);
    }

    public function days(Request $request)
    {
        [$month, $upTo, $floor] = $this->filters($request);
        $days = $this->overview->days($month, $upTo, $floor);

        $detail = null;
        $date = $request->query('date');
        $date = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : ($days['up_to'] ?? null);
        if ($days['has_data'] && $date && $days['rows']->contains('date', $date)) {
            $detail = $this->overview->dayDetail($month, $date, $floor);
        }

        return view('production-reports.days', ['days' => $days, 'detail' => $detail, 'selected' => $date, 'filters' => $this->filterBag($month, $days['up_to'] ?? $upTo, $floor)]);
    }

    /** @return array{0: string, 1: ?string, 2: ?string} */
    private function filters(Request $request): array
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'up_to' => ['nullable', 'date'], 'floor' => ['nullable', 'in:'.implode(',', array_keys(ProductionFloors::MAP))]]);

        return [$request->query('month') ?: $this->overview->latestMonth(), $request->query('up_to') ?: null, $request->query('floor') ?: null];
    }

    private function filterBag(string $month, ?string $upTo, ?string $floor): array
    {
        return ['month' => $month, 'up_to' => $upTo, 'floor' => $floor];
    }
}
