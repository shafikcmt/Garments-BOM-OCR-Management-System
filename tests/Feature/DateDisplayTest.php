<?php

use App\Support\DateDisplay;
use Carbon\Carbon;

it('shows dates as DD-MMM-YYYY in capitals', function () {
    expect(DateDisplay::dmy('2026-01-01'))->toBe('01-JAN-2026')
        ->and(DateDisplay::dmy('2027-04-08 10:00:00'))->toBe('08-APR-2027')
        ->and(DateDisplay::dmy(Carbon::parse('2026-12-31')))->toBe('31-DEC-2026')
        ->and(DateDisplay::dmy('not a date'))->toBe('not a date')
        ->and(DateDisplay::dmy(''))->toBe('')
        ->and(DateDisplay::dmy('2026-13-40'))->toBe('2026-13-40');
});

it('has dmy macros on Carbon', function () {
    $d = Carbon::parse('2026-03-05 15:04');

    expect($d->dmy())->toBe('05-MAR-2026')
        ->and($d->dmyTime())->toBe('05-MAR-2026, 03:04 PM')
        ->and($d->dmyTime24())->toBe('05-MAR-2026 15:04')
        ->and(now()->toImmutable()->dmy())->toBe(strtoupper(now()->format('d-M-Y')));
});
