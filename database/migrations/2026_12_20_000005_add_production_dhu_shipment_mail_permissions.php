<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMS = [
        'production_reports.dhu.view', 'production_reports.dhu.create', 'production_reports.dhu.approve',
        'production_reports.shipment.view', 'production_reports.shipment.create',
        'production_reports.mail.receive', 'production_reports.mail.send',
    ];

    private const GRANTS = [
        'production' => ['production_reports.dhu.view', 'production_reports.dhu.create', 'production_reports.shipment.view'],
        'management' => ['production_reports.dhu.view', 'production_reports.shipment.view', 'production_reports.mail.receive'],
    ];

    public function up(): void
    {
        foreach (self::PERMS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::GRANTS as $role => $names) {
            Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($names);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
