<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * The main menu is a panel opened from the top bar on every screen size, so
 * the bar must always carry the way in, and Alerts and Logout with it.
 */
it('opens the menu from the top bar and keeps alerts and logout there', function () {
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();

    $header = substr($html, strpos($html, '<header class="header">'));
    $header = substr($header, 0, strpos($header, '</header>'));
    $menu = substr($html, strpos($html, 'id="appSidebar"'));
    $menu = substr($menu, 0, strpos($menu, '</nav>'));

    expect($header)->toMatch('/id="sidebarToggle"[^>]*aria-controls="appSidebar"[^>]*aria-expanded="false"/')
        ->toContain('>Menu</span>')
        ->toContain('>Alerts</span>')
        ->toContain(route('logout'))
        ->not->toContain('d-lg-none');

    expect($menu)->toMatch('/id="sidebarClose"[^>]*>\s*<i[^>]*><\/i>Close/')
        ->not->toContain('sidebarCollapseToggle');
});
