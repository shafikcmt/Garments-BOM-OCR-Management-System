<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * PO Tracking is only for the Export/Import Tracking role (owner's decision,
 * 2026-12-24): the supply_chain role loses it, so it leaves the menu and the
 * addresses of every other Supply Chain user. Management keeps its read access.
 * A permission ticked for one person in Portal Access stays.
 */
return new class extends Migration
{
    private const NAMES = ['po_tracking.view', 'po_tracking.create', 'po_tracking.edit', 'po_tracking.delete', 'po_tracking.export'];

    public function up(): void
    {
        $this->change(fn (Role $role) => $role->permissions()->detach(
            DB::table('permissions')->whereIn('name', self::NAMES)->where('guard_name', 'web')->pluck('id')->all()
        ));
    }

    public function down(): void
    {
        $this->change(fn (Role $role) => $role->givePermissionTo(['po_tracking.view', 'po_tracking.create', 'po_tracking.edit', 'po_tracking.export']));
    }

    private function change(callable $do): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::where('name', 'supply_chain')->where('guard_name', 'web')->first();
        if ($role) {
            $do($role);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
