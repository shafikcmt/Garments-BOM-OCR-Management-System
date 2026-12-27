<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\ProductionMachineEntry;
use App\Services\ProductionMachineService;
use App\Services\ProductionOverviewService;
use App\Support\ProductionFloors;
use Carbon\Carbon;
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

    public function machine(Request $request, ProductionMachineService $machines)
    {
        [$month, $upTo, $floor] = $this->filters($request);
        // With no month chosen, open the newest month of this Excel: it can be behind the DPR.
        if (! $request->query('month') && $last = ProductionMachineEntry::max('report_date')) {
            $month = Carbon::parse($last)->format('Y-m');
        }
        $upTo = $upTo && str_starts_with($upTo, $month) ? $upTo : null;
        $m = $machines->build($month, ProductionFloors::lines($floor), $upTo);

        return view('production-reports.machine', ['m' => $m, 'filters' => $this->filterBag($month, $upTo ?? $m['last'] ?? null, $floor)]);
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
