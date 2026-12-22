<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * PO Tracking permissions, and the role for a person who does only this work.
 *
 * The role sits in the Supply Chain department, so its users get the buyer
 * choice on the user form, but it holds none of the supply_chain role's
 * screens (booking, payment request, workspace): those check the role name.
 * Additive: findOrCreate and givePermissionTo only.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'po_tracking.view',      // the PO list, search and the PDFs
        'po_tracking.create',    // upload PDFs, enter a PO
        'po_tracking.edit',      // change a PO, link a PDF to it
        'po_tracking.delete',    // cancel or delete a PO, delete a PDF
        'po_tracking.export',    // download the Excel
    ];

    private const ROLE = 'po_tracking';

    private const ROLE_GRANTS = [
        'supply_chain' => ['po_tracking.view', 'po_tracking.create', 'po_tracking.edit', 'po_tracking.export'],
        'management' => ['po_tracking.view', 'po_tracking.export'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }

            Role::findOrCreate(self::ROLE, 'web')
                ->givePermissionTo(['po_tracking.view', 'po_tracking.create', 'po_tracking.edit', 'po_tracking.export']);

            foreach (self::ROLE_GRANTS as $roleName => $names) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($names);
            }

            if (Schema::hasTable('department_roles') && ! DB::table('department_roles')->where('role_name', self::ROLE)->exists()) {
                DB::table('department_roles')->insert([
                    'department_key' => 'supply_chain', 'role_name' => self::ROLE, 'is_primary' => false,
                    'sort_order' => 50, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The role goes only while nobody holds it. */
    public function down(): void
    {
        $role = Role::where('name', self::ROLE)->where('guard_name', 'web')->first();
        if ($role && $role->users()->doesntExist()) {
            DB::table('department_roles')->where('role_name', self::ROLE)->delete();
            $role->delete();
        }
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
