<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bill Tracker permissions. view: open the tracker and download it. edit: fill
 * the stage dates, add a manual bill, set the alert days. Given to the Supply
 * Chain General role only (Admin has everything through Gate::before); others
 * are added by Admin from the permission matrix, General Stock > Bill Tracker.
 *
 * Additive: findOrCreate and givePermissionTo.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['store.bill_tracker.view', 'store.bill_tracker.edit'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }

            $role = Role::where('guard_name', 'web')->get()
                ->first(fn (Role $r) => preg_replace('/[^a-z0-9]/', '', strtolower($r->name)) === 'supplychaingeneral');

            foreach ($role ? self::PERMISSIONS : [] as $name) {
                $role->givePermissionTo($name);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
