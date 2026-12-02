<?php

use App\Models\SalesContract;
use App\Services\B2bDashboard;
use App\Support\SheetPaste;

it('works out the back-to-back limit per SC/LC', function () {
    $contract = new SalesContract(['sc_no' => 'HAPLHB/WI26/08', 'amount' => 1000, 'btb_percent' => 55, 'status' => 'running']);
    $rows = collect([
        ['sc_key' => 'HAPLHB/WI26/08', 'sc_no' => 'HAPLHB/WI26/08', 'pi_value' => 300.0, 'done' => true],
        ['sc_key' => 'HAPLHB/WI26/08', 'sc_no' => 'HAPLHB/WI26/08', 'pi_value' => 200.0, 'done' => false],
        ['sc_key' => 'OTHER/SC', 'sc_no' => 'OTHER/SC', 'pi_value' => 50.0, 'done' => false],
    ]);

    $result = (new B2bDashboard())->build(collect([$contract]), $rows);
    $line = $result['lines'][0];

    expect($line['eligible'])->toBe(550.0)       // 1000 x 55%
        ->and($line['approved'])->toBe(500.0)
        ->and($line['done'])->toBe(300.0)
        ->and($line['pending'])->toBe(200.0)
        ->and($line['remaining'])->toBe(250.0)
        ->and($line['status'])->toBe('Available')
        ->and(round($line['opened_pct'], 4))->toBe(round(300 / 550, 4));
    expect($result['unmatched'])->toHaveCount(1)->and($result['unmatched'][0]['sc_no'])->toBe('OTHER/SC');
});

it('flags a limit that is used up or exceeded', function () {
    $full = new SalesContract(['sc_no' => 'A', 'amount' => 200, 'btb_percent' => 50]);
    $over = new SalesContract(['sc_no' => 'B', 'amount' => 100, 'btb_percent' => 50]);
    $rows = collect([
        ['sc_key' => 'A', 'sc_no' => 'A', 'pi_value' => 100.0, 'done' => true],
        ['sc_key' => 'B', 'sc_no' => 'B', 'pi_value' => 60.0, 'done' => true],
    ]);

    $lines = (new B2bDashboard())->build(collect([$full, $over]), $rows)['lines'];

    expect($lines[0]['status'])->toBe('Full Utilized')->and($lines[1]['status'])->toBe('Exceeded');
});

it('matches an SC/LC number whatever the case or spacing', function () {
    expect(SalesContract::keyFor('  haplhb/wi26/08 '))->toBe('HAPLHB/WI26/08')
        ->and(SalesContract::keyFor("Asmara/Marc/Humana  /010/2026"))->toBe('ASMARA/MARC/HUMANA /010/2026');
});

it('reads numbers and dates the way Excel pastes them', function () {
    expect(SheetPaste::number('1,234.50'))->toBe(1234.5)
        ->and(SheetPaste::number('=55/100'))->toBe(0.55)
        ->and(SheetPaste::number('55%'))->toBe(55.0)
        ->and(SheetPaste::number(''))->toBeNull()
        ->and(SheetPaste::date('2026-04-06 00:00:00'))->toBe('2026-04-06')
        ->and(SheetPaste::date('06-Apr-2026'))->toBe('2026-04-06')
        ->and(SheetPaste::date('6/4/2026'))->toBe('2026-04-06')
        ->and(SheetPaste::date('45753'))->toBe('2025-04-06')
        ->and(SheetPaste::date('nonsense'))->toBeNull();
});
