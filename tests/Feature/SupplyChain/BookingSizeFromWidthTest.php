<?php

use App\Http\Controllers\SupplyChain\BookingController;
use App\Support\BookingItemText;

/**
 * The Size column of the PO / WO / Booking format: the Material Size, and when
 * the workspace has none, the Width (a tape or elastic is sized by its width).
 */
it('prints the width in the Size column when the material size is empty', function () {
    expect(BookingItemText::size(['size' => 'N/A', 'width' => '2 1/4"']))->toBe('2 1/4"')
        ->and(BookingItemText::size(['size' => '', 'width' => '1 1/2"']))->toBe('1 1/2"')
        ->and(BookingItemText::size(['size' => ' - ', 'width' => '60"']))->toBe('60"')
        ->and(BookingItemText::size(['width' => '60"']))->toBe('60"');
});

it('keeps the material size when there is one, and says N/A when there is neither', function () {
    expect(BookingItemText::size(['size' => 'XL', 'width' => '2 1/4"']))->toBe('XL')
        ->and(BookingItemText::size(['size' => 'N/A', 'width' => 'N/A']))->toBe('N/A')
        ->and(BookingItemText::size([]))->toBe('N/A');
});

it('carries the workspace width onto the booking line', function () {
    $controller = app(BookingController::class);
    $make = new ReflectionMethod($controller, 'bookingLineItemFromData');
    $make->setAccessible(true);

    $item = $make->invoke($controller, ['item_name' => 'Crochet Tape', 'description' => 'Crochet 39233', 'size' => '', 'width' => '2 1/4"', 'qty' => 2010], null, 3.0);

    expect($item['width'])->toBe('2 1/4"')->and($item['size'])->toBe('N/A')
        // ...and the printed Size column shows that width.
        ->and(BookingItemText::size($item))->toBe('2 1/4"');
});
