<?php

namespace App\Services;

use App\Models\ProductionDhuEntry;
use App\Models\ProductionDprEntry;
use App\Models\ProductionLinePlan;
use App\Models\ProductionMachineEntry;
use App\Models\ProductionShipmentRow;
use App\Models\User;
use Carbon\Carbon;

/**
 * Which production data is missing, so each person is told what they still
 * owe and management sees the gaps on the Overview.
 *
 * A "working day" is any day the Line Plan has pieces on, so Fridays and
 * holidays never raise an alert. A day marked as an off day on the Line Plan
 * screen (ProductionOffDay) is never a working day, even if it has a plan. A day marked as a duty day
 * (ProductionDutyDay) always is, even without a plan. Looked at: the last 30 days up to yesterday
 * (today's numbers usually arrive at the end of the day). Drafts do not count,
 * the same as on the dashboards.
 */
class ProductionDataGaps
{
    private const LOOKBACK_DAYS = 30;

    /** Data type => the permission that shows its alert to a person. */
    public const VIEW_PERMISSIONS = [
        'line_plan' => 'production_reports.line_plan.view',
        'dpr' => 'production_reports.dpr.view',
        'dhu' => 'production_reports.dhu.view',
        'shipment' => 'production_reports.shipment.view',
        'machine' => 'production_reports.machine.view',
    ];

    /**
     * One message per data type that has a gap, only for the types asked.
     *
     * @param  list<string>  $types
     * @return array<string, array{label: string, message: string, days: list<string>, route: string}>
     */
    public function for(array $types, ?Carbon $now = null): array
    {
        $today = ($now ?? Carbon::now('Asia/Dhaka'))->copy()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $from = $today->copy()->subDays(self::LOOKBACK_DAYS);
        $out = [];

        $planDays = null;
        $workDays = function () use (&$planDays, $from, $yesterday) {
            return $planDays ??= ProductionLinePlan::whereDate('plan_date', '>=', $from->toDateString())
                ->whereDate('plan_date', '<=', $yesterday->toDateString())->where('plan_qty', '>', 0)
                ->pluck('plan_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->merge(\App\Models\ProductionDutyDay::between($from->toDateString(), $yesterday->toDateString()))->unique()
                ->diff(\App\Models\ProductionOffDay::between($from->toDateString(), $yesterday->toDateString())->keys())->sort()->values();
        };

        if (in_array('line_plan', $types, true)) {
            $last = ProductionLinePlan::where('plan_qty', '>', 0)->max('plan_date');
            if (! $last) {
                $out['line_plan'] = $this->row('Line Plan', 'No Line Plan has been added yet.', [], 'production_reports.plan');
            } elseif (Carbon::parse($last)->lt($today)) {
                $out['line_plan'] = $this->row('Line Plan', 'The Line Plan ends on '.Carbon::parse($last)->format('j M').'. Add the plan for today onwards.', [], 'production_reports.plan');
            }
        }

        foreach (['dpr' => [ProductionDprEntry::class, 'Daily Production (DPR)', 'production_reports.entry'], 'dhu' => [ProductionDhuEntry::class, 'DHU Quality', 'production_reports.dhu.entry']] as $type => [$model, $label, $route]) {
            if (! in_array($type, $types, true) || $workDays()->isEmpty()) {
                continue;
            }
            $have = $model::whereDate('report_date', '>=', $from->toDateString())->whereDate('report_date', '<=', $yesterday->toDateString())
                ->counted()
                ->pluck('report_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->flip();
            $missing = $workDays()->reject(fn ($d) => $have->has($d))->values()->all();
            if ($missing) {
                $out[$type] = $this->row($label, count($missing).' working day(s) have no '.(config('production.manual_entry') ? 'submitted' : 'uploaded').' data.', $missing, $route);
            }
        }

        // Asked for only once the report is in use, so a factory that never uploads it is not nagged.
        if (in_array('machine', $types, true) && $workDays()->isNotEmpty() && ($first = ProductionMachineEntry::min('report_date'))) {
            $have = ProductionMachineEntry::whereDate('report_date', '>=', $from->toDateString())->whereDate('report_date', '<=', $yesterday->toDateString())
                ->pluck('report_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->flip();
            $missing = $workDays()->reject(fn ($d) => $have->has($d) || $d < Carbon::parse($first)->toDateString())->values()->all();
            if ($missing) {
                $out['machine'] = $this->row('Machine Efficiency', count($missing).' working day(s) are not in the uploaded Excel.', $missing, 'production_reports.upload');
            }
        }

        if (in_array('shipment', $types, true)) {
            $month = $today->copy()->startOfMonth();
            $has = ProductionShipmentRow::whereDate('ex_factory_date', '>=', $month->toDateString())
                ->whereDate('ex_factory_date', '<=', $month->copy()->endOfMonth()->toDateString())->exists();
            if (! $has) {
                $out['shipment'] = $this->row('Shipment Plan', 'No shipment rows for '.$month->format('F Y').' yet.', [], 'production_reports.shipment');
            }
        }

        return $out;
    }

    /** The gaps this person is responsible for, or can see. */
    public function forUser(User $user, ?array $only = null): array
    {
        $types = array_keys(array_filter(self::VIEW_PERMISSIONS, fn ($perm) => $user->can($perm)));
        if ($only !== null) {
            $types = array_values(array_intersect($types, $only));
        }

        return $types ? $this->for($types) : [];
    }

    private function row(string $label, string $message, array $days, string $route): array
    {
        return ['label' => $label, 'message' => $message, 'days' => array_map(fn ($d) => Carbon::parse($d)->format('j M'), $days), 'raw_days' => $days, 'route' => $route];
    }
}
