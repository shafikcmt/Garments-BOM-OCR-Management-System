<?php

use Illuminate\Support\Facades\File;

/**
 * One look for every confirmation and message: layouts/_dialogs.blade.php.
 */
it('never falls back to the browser\'s own alert, confirm or prompt box', function () {
    $offenders = [];

    foreach ([resource_path('views'), resource_path('js')] as $folder) {
        foreach (File::allFiles($folder) as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                // A call with something in it: comments write confirm() empty.
                if (preg_match('/(?<![\w$.\-])(?:window\.)?(?:alert|confirm|prompt)\((?!\))/', $line)) {
                    $offenders[] = $file->getRelativePathname().':'.($number + 1);
                }
            }
        }
    }

    expect($offenders)->toBe([], 'Use data-confirm-message, appConfirm(), appAlert() or appToast() instead.');
});

it('shows a flash message as text, never as markup', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->withSession(['warning' => 'Vendor <b>A&B</b> was skipped.'])
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('app-flash-warning', false)
        ->assertSee('Vendor <b>A&B</b> was skipped.')
        ->assertDontSee('Vendor <b>A&B</b> was skipped.', false)
        ->assertSee('id="appDialog"', false);
});
