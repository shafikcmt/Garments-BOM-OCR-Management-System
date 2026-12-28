<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DepartmentRole;
use App\Models\IndentSection;
use App\Models\User;
use App\Support\DepartmentOwnRole;
use App\Support\DepartmentRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Admin > Settings > Departments.
 *
 * One screen for the company's structure as the requisition workflow sees
 * it: each department, the roles that belong to it, who heads it, and the
 * sections under it with their own heads. A department's requisition goes
 * to the nearest of those heads before the Store (RequisitionReviewChain),
 * and the user form offers a department's roles from the same list, so
 * this is the one place either is edited.
 *
 * Sections are indent_sections rows — the Store's Issue Setup master — so
 * a section added here is at once available on the issue register, and
 * "removing" one from a department only unfiles it: the row stays, as
 * every issue that names it must keep doing so.
 *
 * Roles themselves are Spatie's and are not renamed here; only which
 * department each belongs to. The one role made here is a department's own,
 * when it would otherwise have none (DepartmentOwnRole). admin and management stay under
 * Management / Admin and are never offered to another department.
 */
class DepartmentController extends Controller
{
    /** Roles that stay where they are: moving them would hand oversight to a department. */
    private const PINNED_ROLES = ['admin', 'management'];

    public function index()
    {
        $departments = Department::query()->ordered()
            ->with(['head', 'roleLinks', 'sections.head'])
            ->get();

        return view('admin.departments.index', [
            'departments' => $departments,
            'users' => User::query()->where('status', 1)->orderBy('name')->get(['id', 'name', 'designation']),
            // The Store's indent sections (Issue Setup), to be filed under a department.
            'indentSections' => IndentSection::selectable()->get(['id', 'name', 'department_key']),
            'roles' => $this->assignableRoles(),
            // role => department key, so the form can say where a role is now.
            'roleHomes' => DepartmentRole::query()->pluck('department_key', 'role_name')->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in(array_keys($this->assignableRoles()))],
            'section_ids' => ['nullable', 'array'],
            'section_ids.*' => ['integer', 'exists:indent_sections,id'],
            'sections' => ['nullable', 'string', 'max:4000'],
            'default_section' => ['nullable', 'boolean'],
        ], [
            'label.required' => 'Give the department a name.',
        ]);

        $key = $this->uniqueKey($data['label']);
        $skipped = [];
        $made = 0;

        DB::transaction(function () use ($data, $key, $request, &$skipped, &$made) {
            $department = Department::create([
                'key' => $key,
                'label' => trim($data['label']),
                'head_user_id' => $data['head_user_id'] ?? null,
                'is_active' => true,
                'sort_order' => ((int) Department::query()->max('sort_order')) + 10,
            ]);

            $this->syncRoles($department, $data['roles'] ?? []);

            // Sections are how an issue is tied to a department. The indent sections
            // picked from the Store's list are filed under it; names typed (older
            // form), else (when asked) one section named after the department, are
            // created.
            foreach ($data['section_ids'] ?? [] as $sectionId) {
                if ($section = IndentSection::find($sectionId)) {
                    $this->fileExisting($department, $section);
                    $made++;
                }
            }

            $names = $this->splitNames($data['sections'] ?? '');
            if ($names === [] && $made === 0 && $request->boolean('default_section')) {
                $names = [trim($data['label'])];
            }

            foreach ($names as $name) {
                [$section, $problem] = $this->fileSection($department, $name, null);
                $problem ? $skipped[] = $problem : $made++;
            }

            DepartmentRoles::refresh();
            DepartmentOwnRole::ensureAll();
        });

        DepartmentRoles::refresh();

        $message = 'Department "'.trim($data['label']).'" added'.($made ? ' with '.$made.' '.Str::plural('section', $made) : '').'.'.$this->followHeads();
        $redirect = redirect()->route('admin.departments.index')->with('success', $message);

        return $skipped ? $redirect->with('info', 'Not added: '.implode(' ', $skipped)) : $redirect;
    }

    public function update(Request $request, Department $department)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in(array_keys($this->assignableRoles()))],
            'sections' => ['nullable', 'array'],
            'sections.*.id' => ['required', 'integer'],
            'sections.*.name' => ['required', 'string', 'max:255'],
            'sections.*.head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'sections.*.replace_with' => ['nullable', 'integer', 'exists:indent_sections,id'],
        ], [
            'label.required' => 'Give the department a name.',
            'sections.*.name.required' => 'Every section needs a name.',
        ]);

        $withNewRole = [];

        DB::transaction(function () use ($data, $department, &$withNewRole) {
            $department->update([
                'label' => trim($data['label']),
                'head_user_id' => $data['head_user_id'] ?? null,
                // Management / Admin cannot be switched off: its people raise
                // the Store's own sheet and the user form must always offer it.
                'is_active' => $department->key === 'management' || (bool) ($data['is_active'] ?? false),
                'sort_order' => $data['sort_order'] ?? $department->sort_order,
            ]);

            if ($department->key !== 'management') {
                $this->syncRoles($department, $data['roles'] ?? []);
            }

            // Only the sections already filed under this department are on the
            // form; each is renamed / re-headed in place, in the order shown.
            $own = $department->sections()->pluck('id')->all();

            foreach (array_values($data['sections'] ?? []) as $i => $row) {
                $id = (int) ($row['id'] ?? 0);

                if (! in_array($id, $own, true)) {
                    continue;
                }

                // Edit Section can swap this row for another indent section from the
                // Store's list: the chosen one is filed here in this row's place and
                // this one is released (it stays on the issue register).
                $swap = (int) ($row['replace_with'] ?? 0);
                if ($swap > 0 && $swap !== $id && ($new = IndentSection::find($swap))) {
                    $this->fileExisting($department, $new);
                    IndentSection::query()->whereKey($id)->update(['department_key' => null, 'head_user_id' => null, 'sort_order' => 0, 'updated_at' => now()]);
                    $new->forceFill(['sort_order' => ($i + 1) * 10])->save();

                    continue;
                }

                IndentSection::query()->whereKey($id)->update([
                    'name' => trim($row['name']),
                    'head_user_id' => $row['head_user_id'] ?? null,
                    'sort_order' => ($i + 1) * 10,
                    'updated_at' => now(),
                ]);
            }

            // Also covers a department whose only role was just moved here.
            DepartmentRoles::refresh();
            $withNewRole = DepartmentOwnRole::ensureAll();
        });

        DepartmentRoles::refresh();

        return redirect()->route('admin.departments.index')
            ->with('success', $department->label.' saved.'
                .($withNewRole ? ' Role created for '.implode(', ', $withNewRole).'.' : '')
                .$this->followHeads());
    }

    /** Waiting requisitions go to the heads as they are set now; says how many moved. */
    private function followHeads(): string
    {
        $moved = app(\App\Services\RequisitionWorkflow::class)->followHeads(auth()->user());

        return $moved > 0 ? ' '.$moved.' waiting requisition(s) sent to the right head.' : '';
    }

    /** A new section under a department — a new Issue Setup row, filed here. */
    public function storeSection(Request $request, Department $department)
    {
        // The usual way: pick indent sections from the Store's list. A section already
        // under another department moves here (like a role), and its old head is
        // cleared, because a head belongs to the department it was set under.
        if ($request->has('section_ids')) {
            $request->validate(['section_ids' => ['required', 'array', 'min:1'], 'section_ids.*' => ['integer', 'exists:indent_sections,id']], [
                'section_ids.required' => 'Choose at least one section.',
                'section_ids.min' => 'Choose at least one section.',
            ]);

            $made = 0;
            foreach (IndentSection::query()->whereIn('id', $request->input('section_ids'))->get() as $section) {
                if ($section->department_key !== $department->key) {
                    $this->fileExisting($department, $section);
                    $made++;
                }
            }

            return redirect()->route('admin.departments.index')
                ->with('success', $made.' '.Str::plural('section', $made).' added under '.$department->label.'.'.$this->followHeads());
        }

        // Several at once: one name per line (or separated by commas).
        if ($request->filled('names')) {
            $request->validate(['names' => ['required', 'string', 'max:4000'], 'head_user_id' => ['nullable', 'integer', 'exists:users,id']]);
            $head = $request->input('head_user_id') ?: null;
            $names = $this->splitNames((string) $request->input('names'));
            $made = 0;
            $skipped = [];

            foreach ($names as $name) {
                [$section, $problem] = $this->fileSection($department, $name, count($names) === 1 ? $head : null);
                $problem ? $skipped[] = $problem : $made++;
            }

            $redirect = redirect()->route('admin.departments.index')
                ->with('success', $made.' '.Str::plural('section', $made).' added under '.$department->label.'.');

            return $skipped ? $redirect->with('info', 'Not added: '.implode(' ', $skipped)) : $redirect;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'name.required' => 'Give the section a name.',
        ]);

        $name = trim($data['name']);

        // The master may already carry this name as a plain issue-register
        // section (or under another department). File that row rather than
        // creating a twin — the register would otherwise offer the name twice.
        $existing = IndentSection::query()->whereLike('name', $name)->first();

        if ($existing && $existing->department_key && $existing->department_key !== $department->key) {
            return back()->withInput()->withErrors([
                'name' => '"'.$existing->name.'" is already a section of '.($existing->department?->label ?? 'another department').'.',
            ]);
        }

        $section = $existing ?: new IndentSection(['name' => $name, 'is_active' => true, 'created_by' => auth()->id()]);
        $section->department_key = $department->key;
        $section->head_user_id = $data['head_user_id'] ?? null;
        $section->sort_order = ((int) $department->sections()->max('sort_order')) + 10;
        $section->is_active = true;
        $section->save();

        return redirect()->route('admin.departments.index')
            ->with('success', 'Section "'.$section->name.'" added under '.$department->label.'.');
    }

    /** File an indent section under a department, clearing a head set under another one. */
    private function fileExisting(Department $department, IndentSection $section): void
    {
        $moved = $section->department_key !== null && $section->department_key !== $department->key;

        $section->department_key = $department->key;
        $section->head_user_id = $moved ? null : $section->head_user_id;
        $section->sort_order = ((int) $department->sections()->max('sort_order')) + 10;
        $section->is_active = true;
        $section->save();
    }

    /** "Cutting, Quilting" or one name per line -> clean unique names. @return list<string> */
    private function splitNames(string $text): array
    {
        return collect(preg_split('/[\r\n,;]+/', $text) ?: [])
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique(fn ($n) => mb_strtolower($n))
            ->values()
            ->all();
    }

    /**
     * File a section under a department: an existing issue-register row of that name is
     * taken in, not duplicated. A name that already belongs to another department is
     * refused (a section sits under one department).
     *
     * @return array{0: ?IndentSection, 1: ?string} the section, or the reason it was skipped
     */
    private function fileSection(Department $department, string $name, ?int $head): array
    {
        $existing = IndentSection::query()->whereLike('name', $name)->first();

        if ($existing && $existing->department_key && $existing->department_key !== $department->key) {
            return [null, '"'.$existing->name.'" is already a section of '.($existing->department?->label ?? 'another department').'.'];
        }

        $section = $existing ?: new IndentSection(['name' => $name, 'is_active' => true, 'created_by' => auth()->id()]);
        $section->department_key = $department->key;
        if ($head !== null || ! $existing) {
            $section->head_user_id = $head;
        }
        $section->sort_order = ((int) $department->sections()->max('sort_order')) + 10;
        $section->is_active = true;
        $section->save();

        return [$section, null];
    }

    /**
     * Take a section out of its department. The Issue Setup row itself is
     * kept — issues and requisitions point at it — it simply belongs to
     * nobody again, and its head is cleared with it.
     */
    public function detachSection(IndentSection $section)
    {
        $label = $section->department?->label;

        $section->update(['department_key' => null, 'head_user_id' => null, 'sort_order' => 0]);

        return redirect()->route('admin.departments.index')
            ->with('success', 'Section "'.$section->name.'" removed from '.($label ?: 'its department').'. It is still available on the issue register.'.$this->followHeads());
    }

    /**
     * Give a department exactly these roles, in this order, the first as
     * primary. A role taken from another department leaves it — a role
     * belongs to one department.
     *
     * @param  list<string>  $roles
     */
    private function syncRoles(Department $department, array $roles): void
    {
        $roles = array_values(array_unique(array_diff($roles, self::PINNED_ROLES)));

        DepartmentRole::query()->where('department_key', $department->key)->delete();
        DepartmentRole::query()->whereIn('role_name', $roles)->delete();

        foreach ($roles as $i => $role) {
            DepartmentRole::create([
                'department_key' => $department->key,
                'role_name' => $role,
                'is_primary' => $i === 0,
                'sort_order' => ($i + 1) * 10,
            ]);
        }
    }

    /** @return array<string, string> role name => label, the roles a department may be given */
    private function assignableRoles(): array
    {
        return Role::query()->where('guard_name', 'web')
            ->whereNotIn('name', self::PINNED_ROLES)
            ->orderBy('name')
            ->pluck('name')
            ->mapWithKeys(fn ($name) => [$name => DepartmentRoles::roleLabel($name)])
            ->all();
    }

    private function uniqueKey(string $label): string
    {
        $base = Str::slug(trim($label), '_') ?: 'department';
        $key = $base;

        for ($n = 2; Department::query()->where('key', $key)->exists(); $n++) {
            $key = $base.'_'.$n;
        }

        return $key;
    }
}
