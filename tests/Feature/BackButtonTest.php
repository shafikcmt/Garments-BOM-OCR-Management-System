<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

/**
 * One Back button, in the top bar of every page. Its link is where it goes
 * when the page was opened directly; the way back through the pages already
 * visited is in resources/js/modules/back-button.js.
 */
beforeEach(function () {
    Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

function backButton(string $html): string
{
    preg_match_all('/<a [^>]*id="appBack".*?<\/a>/s', $html, $found);
    expect($found[0])->toHaveCount(1);

    return $found[0][0];
}

it('goes to the page above when there is no earlier page', function () {
    $this->actingAs($this->admin);

    // Named by the page itself.
    expect(backButton($this->get(route('admin.users.create'))->assertOk()->getContent()))
        ->toContain('href="' . route('admin.users.index') . '"')
        ->toContain('>Back</span>')
        ->not->toContain(' hidden');

    // Taken from the breadcrumb.
    expect(backButton($this->get(route('store.stock.requisitions.create'))->assertOk()->getContent()))
        ->toContain('href="' . route('store.stock.requisitions.index') . '"');

    // Neither: the dashboard.
    expect(backButton($this->get(route('profile.edit'))->assertOk()->getContent()))
        ->toContain('href="' . route('dashboard') . '"');
});

it('stays out of sight on a dashboard, where there is nothing above', function () {
    $this->actingAs($this->admin);

    expect(backButton($this->get(route('admin.dashboard'))->assertOk()->getContent()))->toContain(' hidden');
});

it('is the only back button: pages do not carry their own in the page heading', function () {
    // Steps of a wizard and buttons beside a form's Save are part of that form.
    $steps = ['store/purchasing/po-preview', 'store/purchasing/po-direct', 'store/purchasing/cs-review', 'store/material-stock/receivings'];

    $own = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_contains($file->getContents(), "@extends('layouts.app')"))
        ->filter(fn ($file) => preg_match('/bi-arrow-left["\s]|←|url\(\)->previous/u', $file->getContents()))
        ->map(fn ($file) => str_replace('.blade.php', '', str_replace('\\', '/', $file->getRelativePathname())))
        ->reject(fn ($view) => in_array($view, $steps, true));

    expect($own->values()->all())->toBe([]);
});
