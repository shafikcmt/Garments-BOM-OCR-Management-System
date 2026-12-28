<?php

use Illuminate\Support\Facades\File;

/**
 * Every generated PDF opens in a new tab: the response is inline and the link
 * carries target="_blank". The user saves or prints it from there.
 */
it('sends every generated PDF inline', function () {
    $found = collect(File::allFiles(app_path('Http/Controllers')))
        ->filter(fn ($f) => preg_match('/\$pdf(->setPaper\([^)]*\))?->download\(|->download\([^;\n]*[\'"]pdf[\'"]\)|->download\([^;\n]*\.pdf[\'"]\)/', $f->getContents()))
        ->map->getRelativePathname()->values()->all();

    expect($found)->toBe([]);
});

it('opens every PDF link in a new tab', function () {
    $links = 0;
    $missing = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        preg_match_all('/<a\s[^>]*?href="\{\{ route\(\'(?:[\w.\-]*[._]pdf|supply_chain\.bookings\.download|admin\.po-generate-control\.download)\'.*?\}\}"[^>]*>/s', $file->getContents(), $m);
        foreach ($m[0] as $tag) {
            $links++;
            str_contains($tag, 'target="_blank"') || $missing[] = $file->getRelativePathname().': '.$tag;
        }
    }

    expect($links)->toBeGreaterThan(25)->and($missing)->toBe([]);
});
