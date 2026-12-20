<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Production Reports permissions. Names follow module.section.action so the
 * admin permission matrix picks them up on its own (Admin > Users > Permissions).
 *
 * Roles that exist today get a sensible starting set; Admin has everything
 * through Gate::before and anyone else is given access from the matrix.
 * Additive: findOrCreate and givePermissionTo only.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'production_reports.view',                // open the dashboard and details
        'production_reports.dashboard.export',    // download the dashboard Excel
        'production_reports.line_plan.view',
        'production_reports.line_plan.create',    // add plan rows by hand
        'production_reports.dpr.view',
        'production_reports.dpr.create',          // daily entry
        'production_reports.dpr.approve',         // approve a day's entry
        'production_reports.upload.create',       // upload the Excel reports
    ];

    private const ROLE_GRANTS = [
        'production' => [
            'production_reports.view', 'production_reports.dashboard.export',
            'production_reports.line_plan.view', 'production_reports.line_plan.create',
            'production_reports.dpr.view', 'production_reports.dpr.create', 'production_reports.upload.create',
        ],
        'management' => [
            'production_reports.view', 'production_reports.dashboard.export',
            'production_reports.line_plan.view', 'production_reports.dpr.view',
        ],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }

            foreach (self::ROLE_GRANTS as $roleName => $names) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($names);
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
