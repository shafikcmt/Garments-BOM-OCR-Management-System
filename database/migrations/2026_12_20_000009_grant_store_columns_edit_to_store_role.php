<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Let a Store Admin hand out "Edit Store columns in Workspace".
 *
 * bom.store_columns.edit is granted per user, from the Additional Permissions
 * matrix, to narrow Store users (Buyer / Style Stock, General Stock) who were
 * given Workspace. But a department admin may grant only what they hold
 * themselves, and the store role reached the Store columns by OWNING them, not
 * through this permission - so a Store Admin could tick Workspace for a user
 * and never the edit that goes with it. The user opened the sheet and every
 * cell was read-only.
 *
 * Giving it to the store role changes nobody's access: a store-role user
 * already edits the Store columns as their owner, and ExcelFileController::
 * getRoleIds() adds exactly that same role for a holder of this permission.
 * It only puts the permission in the Store Admin's grantable set. The narrow
 * roles still do not get it by role; it stays a per-user choice.
 */
return new class extends Migration
{
    private const PERMISSION = 'bom.store_columns.edit';

    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        Role::where('name', 'store')->where('guard_name', 'web')->first()?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->first();

        if ($permission) {
            Role::where('name', 'store')->where('guard_name', 'web')->first()?->revokePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
