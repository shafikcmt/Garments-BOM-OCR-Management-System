<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DepartmentRoles;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;

/**
 * Read-only overview: which user can do what in which module.
 * Changes are still made on each user's own edit screen, so there is one
 * place that writes permissions and this page can never drift from it.
 */
class ModuleAccessController extends Controller
{
    public function index(Request $request, PermissionCatalog $catalog)
    {
        $modules = $catalog->grouped()->reject(fn ($m, $key) => $key === 'Special Approvals');

        $moduleKey = $request->query('module');
        $department = $request->query('department');
        $noAccess = $request->boolean('no_access');

        $selected = $moduleKey && $modules->has($moduleKey) ? $moduleKey : null;

        $users = User::with('roles', 'permissions')->where('status', 1)->orderBy('name')->get()
            ->map(function (User $u) use ($modules) {
                $isAdmin = $u->hasRole('admin');
                $names = $isAdmin ? null : $u->getAllPermissions()->pluck('name')->flip();
                $role = $u->roles->pluck('name')->first();

                $access = [];
                foreach ($modules as $key => $module) {
                    $all = collect($module['rows'])->flatMap(fn ($r) => collect($r['actions'])->merge($r['extra']))->pluck('name');
                    $granted = $isAdmin ? $all : $all->filter(fn ($n) => $names->has($n));
                    $access[$key] = ['granted' => $granted->count(), 'total' => $all->count(), 'names' => $granted->values()->all()];
                }

                return [
                    'user' => $u, 'role' => $role, 'is_admin' => $isAdmin,
                    'department' => DepartmentRoles::departmentOf($role), 'access' => $access,
                    'direct' => $u->permissions->count(),
                ];
            })
            ->when($department, fn ($c) => $c->filter(fn ($r) => $r['department'] === $department))
            ->when($selected, fn ($c) => $c->filter(fn ($r) => $noAccess ? $r['access'][$selected]['granted'] === 0 : $r['access'][$selected]['granted'] > 0))
            ->values();

        return view('admin.module-access.index', [
            'modules' => $modules, 'rows' => $users, 'selected' => $selected, 'department' => $department,
            'noAccess' => $noAccess, 'departments' => DepartmentRoles::departments(),
            'shown' => $selected ? collect([$selected => $modules[$selected]]) : $modules,
        ]);
    }
}
