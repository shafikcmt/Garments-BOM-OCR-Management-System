<?php

use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\UserAdministrationScope;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * A Store — Buyer / Style Stock user given Workspace must also be given the
 * Store columns edit, or every cell on the sheet is read-only.
 *
 *  - The Edit box sits on the General Stock / Workspace row, beside View.
 *  - The store role holds it, so a Store Admin may hand it out.
 */
it('draws the Store columns edit beside Workspace view in the permission matrix', function () {
    Permission::findOrCreate('store.workspace.view', 'web');
    Permission::findOrCreate('bom.store_columns.edit', 'web');

    $groups = app(PermissionCatalog::class)->grouped();

    expect($groups->has('bom'))->toBeFalse();

    $row = collect($groups['store']['rows'])->firstWhere('key', 'workspace');

    expect($row['section'])->toBe('Workspace')
        ->and($row['actions']['view']['name'])->toBe('store.workspace.view')
        ->and($row['actions']['edit']['name'])->toBe('bom.store_columns.edit');
});

it('lets a Store Admin grant the Store columns edit', function () {
    // The role is seeded, not migrated, so run the grant against it here.
    $store = Role::findOrCreate('store', 'web');
    (require database_path('migrations/2026_12_20_000009_grant_store_columns_edit_to_store_role.php'))->up();
    $store->refresh();

    expect($store->hasPermissionTo('bom.store_columns.edit'))->toBeTrue();

    $storeAdmin = User::factory()->create()->assignRole($store);

    expect((new UserAdministrationScope($storeAdmin->fresh()))->mayGrant('bom.store_columns.edit'))->toBeTrue();
});
