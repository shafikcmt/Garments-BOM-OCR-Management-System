<?php

use App\Support\BookingFormat;

it('leaves out a first address line that repeats the Ship To name', function () {
    expect(BookingFormat::shipToDetails('Humana Apparels Private Limited', "HUMANA  Apparels Private Limited.\r\nMomin Nagar\r\nBIN: 1"))->toBe("Momin Nagar\r\nBIN: 1")
        ->and(BookingFormat::shipToDetails('Humana', 'Humana'))->toBe('');
});

it('keeps the whole address when the first line is not the name', function () {
    expect(BookingFormat::shipToDetails('CTG Warehouse', "Humana Apparels\nMomin Nagar"))->toBe("Humana Apparels\nMomin Nagar")
        ->and(BookingFormat::shipToDetails('Humana', "Humana Apparels\nMomin Nagar"))->toBe("Humana Apparels\nMomin Nagar")
        ->and(BookingFormat::shipToDetails('', "Humana\nMomin Nagar"))->toBe("Humana\nMomin Nagar")
        ->and(BookingFormat::shipToDetails('Humana', null))->toBe('');
});
