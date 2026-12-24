<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * PO Tracking is only for the Export/Import Tracking role (owner's decision,
 * 2026-12-24): the supply_chain and management roles lose it, so it leaves
 * their menu and its addresses are closed to them. Admin passes every check.
 * A permission ticked for one person in Portal Access stays.
 */
return new class extends Migration
{
    /** What the first PO Tracking migration gave these roles. */
    private const GRANTED = [
        'supply_chain' => ['po_tracking.view', 'po_tracking.create', 'po_tracking.edit', 'po_tracking.export'],
        'management' => ['po_tracking.view', 'po_tracking.export'],
    ];

    public function up(): void
    {
        $ids = DB::table('permissions')->where('name', 'like', 'po_tracking.%')->where('guard_name', 'web')->pluck('id')->all();
        $this->change(fn (Role $role) => $role->permissions()->detach($ids));
    }

    public function down(): void
    {
        $this->change(fn (Role $role) => $role->givePermissionTo(self::GRANTED[$role->name]));
    }

    private function change(callable $do): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::whereIn('name', array_keys(self::GRANTED))->where('guard_name', 'web')->get()->each($do);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
