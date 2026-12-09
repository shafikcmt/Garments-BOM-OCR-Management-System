<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * Material Items: Merchandising adds and edits the items (they know the
 * material and its details); the Store keeps the stock side (receiving, issue)
 * and can look the items up. Types & Categories stay with Admin, who can hand
 * production_items.setup to a named user. The Store can tick an item as "Store
 * verified" (production_items.store_verify). Users given a permission one by
 * one are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $merchant = Role::where('name', 'merchant')->first();
            foreach (['production_items.view', 'production_items.create', 'production_items.edit'] as $name) {
                $merchant?->givePermissionTo(Permission::findOrCreate($name, 'web'));
            }

            $store = Role::where('name', 'store')->first();
            foreach (['production_items.create', 'production_items.edit', 'production_items.setup'] as $name) {
                if ($permission = Permission::where('name', $name)->first()) {
                    $store?->revokePermissionTo($permission);
                }
            }
            $store?->givePermissionTo(Permission::findOrCreate('production_items.store_verify', 'web'));

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $merchant = Role::where('name', 'merchant')->first();
            foreach (['production_items.create', 'production_items.edit'] as $name) {
                if ($permission = Permission::where('name', $name)->first()) {
                    $merchant?->revokePermissionTo($permission);
                }
            }

            $store = Role::where('name', 'store')->first();
            foreach (['production_items.create', 'production_items.edit', 'production_items.setup'] as $name) {
                $store?->givePermissionTo(Permission::findOrCreate($name, 'web'));
            }
            Permission::where('name', 'production_items.store_verify')->first()?->delete();

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
};
