<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A day the factory did not work. Missing-data alerts skip it, and a plan or a zero-output row left
 * in an Excel for that day does not count. If something was made that day, the day counts as usual.
 */
class ProductionOffDay extends Model
{
    protected $fillable = ['off_date', 'reason', 'created_by'];

    protected $casts = ['off_date' => 'date'];

    /** Off days between two dates as 'Y-m-d' => true, for quick lookups. */
    public static function between(string $from, string $to): Collection
    {
        return static::whereDate('off_date', '>=', $from)->whereDate('off_date', '<=', $to)
            ->pluck('off_date')->mapWithKeys(fn ($d) => [\Carbon\Carbon::parse($d)->toDateString() => true]);
    }

    /**
     * Leave out the rows of off days on which nothing was made. With $by (say 'stage') each group is judged on its own.
     * Pass the rows of every line, before narrowing to a floor: one floor's output makes it a worked day for all.
     */
    public static function withoutIdle(Collection $rows, string $dateColumn, string $outputColumn, ?string $by = null): Collection
    {
        $day = fn ($r) => $r->{$dateColumn}->toDateString();
        if ($rows->isEmpty()) {
            return $rows;
        }
        $off = static::between($rows->min($day), $rows->max($day));
        if ($off->isEmpty()) {
            return $rows;
        }
        $key = fn ($r) => $day($r).'|'.($by ? $r->{$by} : '');
        $worked = $rows->where($outputColumn, '>', 0)->map($key)->flip();

        return $rows->filter(fn ($r) => ! $off->has($day($r)) || $worked->has($key($r)))->values();
    }
}
