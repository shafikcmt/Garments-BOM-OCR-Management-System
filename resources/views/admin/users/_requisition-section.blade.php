{{--
    Requisition Section — the section a department user raises requisitions for.

    Shared by the Create and Edit screens (it used to exist on Create only, so a
    section could not be set or changed on an account that already existed).
    Super admin only, like Designation and Employee ID: the caller wraps it.

    It fixes the Section, User Dept. and requisition number on the person's
    form, AND it decides who checks their requisitions first: the Section Head
    of this section, named in Admin > Settings > Departments. Sections are
    grouped by department, and the Users form shows only the chosen
    department's sections (_department-roles).
--}}
@php
    $currentSection = (string) old('requisition_section_id', $user->requisition_section_id ?? '');
    // Only sections that have a Section Head change anything here (they decide who
    // checks the requisition first). Sections used just to track stock issues
    // (Line-01, Line-02 ...) have no head and are not offered. The section the
    // person already holds always stays in the list.
    $sectionRows = \App\Models\IndentSection::selectable()
        ->where(fn ($q) => $q->whereNotNull('head_user_id')->orWhere('id', (int) $currentSection))
        ->get(['id', 'name', 'department_key']);
    $sectionDepartments = \App\Support\DepartmentRoles::departments();
@endphp
<details class="mb-3 border rounded-3 px-3 py-2" @if($currentSection !== '') open @endif>
    <summary class="fw-semibold" style="cursor:pointer;">Requisition approval: Section Head <span class="text-muted fw-normal">(optional)</span></summary>
    <div class="mt-2">
        <label class="form-label small mb-1" for="requisitionSection">Checked first by the Section Head of</label>
        <select name="requisition_section_id" id="requisitionSection" class="form-select">
            <option value="">No section: goes to the Department Head</option>
            @foreach($sectionRows->groupBy(fn ($s) => (string) $s->department_key) as $departmentKey => $group)
                <optgroup label="{{ $sectionDepartments[$departmentKey] ?? 'Other' }}">
                    @foreach($group as $section)
                        <option value="{{ $section->id }}" data-department="{{ $section->department_key }}" @selected($currentSection === (string) $section->id)>{{ $section->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div class="form-text">
            Most people need nothing here: choosing the Department and Role is enough, and their requisitions go to the
            Department Head. Pick a section only when a Section Head (set in Admin &gt; Settings &gt; Departments) should check
            this person's requisitions first. Sections used only for issue tracking, such as production lines, are not listed.
        </div>
    </div>
</details>
