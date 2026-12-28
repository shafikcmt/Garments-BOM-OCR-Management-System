<?php

namespace App\Support;

use App\Models\Department;
use App\Models\DepartmentRole;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every active department has at least one role.
 *
 * A user's department is read off their role, so a department added on
 * Admin > Settings > Departments with no role chosen could not be given a
 * single user: the Role list on the user form came up empty. Such a
 * department now gets a role named after it, holding what HARC and
 * Maintenance were given: view and raise its own requisitions, nothing else.
 * Anything more is granted per person on the user form.
 *
 * Additive: a department that already has a role is never touched, and a role
 * that belongs to another department is never taken from it.
 */
final class DepartmentOwnRole
{
    private const PERMISSIONS = ['store.requisition.view', 'store.requisition.create'];

    /** Never handed to a department because its name happens to match. */
    private const RESERVED = ['admin', 'management', 'requisition_raiser'];

    /** @return list<string> labels of the departments that were given a role */
    public static function ensureAll(): array
    {
        $done = [];

        foreach (Department::query()->active()->ordered()->get() as $department) {
            if ($department->key !== 'management' && self::ensure($department)) {
                $done[] = $department->label;
            }
        }

        return $done;
    }

    /** True when the department had no usable role and was given one. */
    private static function ensure(Department $department): bool
    {
        $linked = DepartmentRole::query()->where('department_key', $department->key)->pluck('role_name');

        // A link can outlive its role (renamed or deleted on Admin > Roles).
        // The built-in departments are exempt: on a fresh install their roles
        // are seeded after the links.
        if ($linked->isNotEmpty() && (DepartmentRoles::isBuiltIn($department->key)
            || Role::query()->where('guard_name', 'web')->whereIn('name', $linked)->exists())) {
            return false;
        }

        $role = self::roleFor($department);

        // Someone's own set of rights on an existing role is left as it is.
        if ($role->permissions()->doesntExist()) {
            foreach (self::PERMISSIONS as $name) {
                $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
            }
        }

        DepartmentRole::updateOrCreate(
            ['role_name' => $role->name],
            ['department_key' => $department->key, 'is_primary' => true, 'sort_order' => 10],
        );

        DepartmentRoles::refresh();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return true;
    }

    /** The unfiled role already named after the department, else a new one. */
    private static function roleFor(Department $department): Role
    {
        $taken = DepartmentRole::query()->where('department_key', '!=', $department->key)
            ->pluck('role_name')->merge(self::RESERVED)->all();

        $existing = Role::query()->where('guard_name', 'web')->whereNotIn('name', $taken)
            ->orderBy('id')->get()
            ->first(fn (Role $role) => Str::slug($role->name, '_') === $department->key);

        if ($existing) {
            return $existing;
        }

        $name = $department->key;

        for ($n = 1; in_array($name, $taken, true) || Role::query()->where('name', $name)->exists(); $n++) {
            $name = $department->key.'_staff'.($n > 1 ? '_'.$n : '');
        }

        return Role::create(['name' => $name, 'guard_name' => 'web']);
    }
}
