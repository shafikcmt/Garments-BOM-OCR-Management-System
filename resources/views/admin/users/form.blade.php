{{--
    The fields of a user, as section cards. ONE FORM FOR BOTH SCREENS: create and
    edit include this file, so the two always look and read the same. $user is
    set on edit only; $isSelf locks the controls a person may not change on
    their own account.
--}}
@php
    $editing = isset($user);
    $isSelf = $isSelf ?? false;
    $currentRole = $editing ? $user->getRoleNames()->first() : '';
    $currentRoleName = old('role', $currentRole);
    $currentDepartment = old('department', \App\Support\DepartmentRoles::departmentOf($currentRoleName));

    // Whether there is anything to say about buyers at all for this person.
    $showBuyers = $editing
        ? ($assignableBuyers->isNotEmpty() || $assignedBuyers->isNotEmpty() || $ownableBuyers->isNotEmpty()
            || ($user->isDepartmentAdmin() && $user->isMerchantDepartment()))
        // Empty for an actor with no buyers to hand out. A department admin
        // holding exactly one still passes it on silently, with no field shown
        // for a decision that does not exist.
        : $assignableBuyers->count() > ($mayChooseBuyerScope ? 0 : 1);
@endphp

{{-- 1. Profile and sign-in --}}
<section class="uf-card" id="uf-profile" aria-labelledby="ufProfileTitle">
    <header class="uf-head">
        <span class="uf-ico" aria-hidden="true"><i class="bi bi-person-vcard"></i></span>
        <div>
            <h2 class="uf-title" id="ufProfileTitle">Profile and sign-in</h2>
            <p class="uf-sub">Who this person is and how they sign in.</p>
        </div>
    </header>
    <div class="uf-body uf-fields">
        <div>
            <label class="form-label" for="userName">Full Name <span class="uf-req" aria-hidden="true">*</span></label>
            <input type="text" name="name" id="userName" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name ?? '') }}" required maxlength="255" autocomplete="off">
            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        {{-- Super admin only: the Employee ID and the title printed under the
             user's signature on PRA documents. A department admin's form omits
             both, and the controller refuses them from anyone else. --}}
        @if($scope->isSuperAdmin())
            {{-- The HR Employee ID, on the employees table (the seed of the
                 future Employee Master) and linked to this account. Typed in,
                 never generated: it must match the group's real HR records. --}}
            <div>
                <label class="form-label" for="employeeId">Employee ID</label>
                <input type="text" name="employee_id" id="employeeId" class="form-control @error('employee_id') is-invalid @enderror"
                       value="{{ old('employee_id', $user->employee->employee_id ?? '') }}" maxlength="50" placeholder="e.g. 074047" autocomplete="off">
                @error('employee_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <div class="form-text">The real ID from HR records. They can sign in with it. Letters, numbers and dashes only.</div>
            </div>

            <div>
                <label class="form-label" for="userDesignation">Designation</label>
                <input type="text" name="designation" id="userDesignation" class="form-control @error('designation') is-invalid @enderror" value="{{ old('designation', $user->designation ?? '') }}" maxlength="120" placeholder="e.g. Senior Merchandiser">
                @error('designation')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <div class="form-text">Printed under the name on signed documents. Blank prints the department.</div>
            </div>
        @endif

        <div>
            <label class="form-label" for="userEmail">Email Address <span class="uf-req" aria-hidden="true">*</span></label>
            <input type="email" name="email" id="userEmail" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email ?? '') }}" required maxlength="255" placeholder="name@company.com" autocomplete="off">
            @error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @if($scope->isSuperAdmin())
                <button type="button" class="uf-link" id="ufStaffEmail" data-domain="staff.humanaapparels.com">
                    <i class="bi bi-magic me-1" aria-hidden="true"></i>No company email? Make one from the Employee ID
                </button>
                <div class="uf-hint" id="ufStaffEmailHint" role="status" hidden>Type the Employee ID first.</div>
            @endif
        </div>

        <div>
            <label class="form-label" for="userPhone">Phone Number</label>
            <input type="tel" name="phone" id="userPhone" class="form-control @error('phone') is-invalid @enderror"
                   value="{{ old('phone', $user->phone ?? '') }}" maxlength="20" placeholder="e.g. +880 1711-000000" autocomplete="off">
            @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        @if($editing)
            <div>
                <label class="form-label" for="userPhoto">Profile Photo</label>
                <input type="file" name="profile_photo" id="userPhoto" accept="image/*" class="form-control @error('profile_photo') is-invalid @enderror">
                @error('profile_photo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <div class="form-text">JPG, PNG or WEBP. Max 2 MB.</div>
            </div>
        @else
            <div>
                <label class="form-label" for="userPassword">Password <span class="uf-req" aria-hidden="true">*</span></label>
                <input type="password" name="password" id="userPassword" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required minlength="6">
                @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <button type="button" class="uf-link" data-suggest-password="#userPassword">
                    <i class="bi bi-magic me-1" aria-hidden="true"></i>Suggest a password
                </button>
                <div class="form-text">Minimum 6 characters.</div>
            </div>
        @endif
    </div>
</section>

{{-- 2. Department and role --}}
<section class="uf-card" id="uf-role" aria-labelledby="ufRoleTitle">
    <header class="uf-head">
        <span class="uf-ico is-violet" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
        <div>
            <h2 class="uf-title" id="ufRoleTitle">Department and role</h2>
            <p class="uf-sub">
                @if($scope->isSuperAdmin())
                    Choose the department first. It decides which roles are offered.
                @else
                    You can add and manage {{ $scope->departmentLabel() }} users only.
                @endif
            </p>
        </div>
    </header>
    <div class="uf-body">
        {{-- Department leads, Role follows. Department is not stored on the
             user (the role still decides it), so this select exists to narrow
             the role list and keep a Store user out of a Management role. --}}
        <div class="uf-fields uf-fields--two">
            <div>
                <label class="form-label" for="departmentSelect">Department <span class="uf-req" aria-hidden="true">*</span></label>
                <select name="department" id="departmentSelect" class="form-select js-department @error('department') is-invalid @enderror" required @disabled($isSelf)>
                    {{-- A department admin is offered their own department and
                         nothing else, so there is no empty choice to leave. --}}
                    @if($scope->isSuperAdmin())
                        <option value="">Select Department</option>
                    @endif
                    @foreach($departments as $key => $label)
                        <option value="{{ $key }}" @selected($currentDepartment === $key || ! $scope->isSuperAdmin())>{{ $label }}</option>
                    @endforeach
                </select>
                @if($isSelf)<input type="hidden" name="department" value="{{ $currentDepartment }}">@endif
                @error('department')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="form-label" for="roleSelect">Role <span class="uf-req" aria-hidden="true">*</span></label>
                <select name="role" id="roleSelect" class="form-select js-role @error('role') is-invalid @enderror" required @disabled($isSelf)>
                    <option value="">Select Role</option>
                    @foreach($roles as $role)
                        <option value="{{ $role->name }}"
                                data-department="{{ $roleDepartments[$role->name] ?? \App\Support\DepartmentRoles::UNASSIGNED }}"
                                @selected($currentRoleName === $role->name)>{{ \App\Support\DepartmentRoles::roleLabel($role->name) }}</option>
                    @endforeach
                </select>
                @if($isSelf)<input type="hidden" name="role" value="{{ $currentRole }}">@endif
                @error('role')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="alert alert-warning small py-2 mt-3 mb-0" id="departmentNoRole" hidden>
            This department has no role yet.
            @if($scope->isSuperAdmin())
                Open <a href="{{ route('admin.departments.index') }}">Departments</a>, open this department and press Save. Its role is created for you.
            @else
                Ask your administrator to add one.
            @endif
        </div>

        <div class="uf-toggles">
            <label class="uf-toggle" for="statusSwitch">
                <span class="uf-toggle-text">
                    <b>Active</b>
                    <small>Can sign in. Switch off to block the account.</small>
                </span>
                <input type="hidden" name="status" value="{{ $isSelf ? 1 : 0 }}">
                <input type="checkbox" role="switch" id="statusSwitch" name="status" value="1"
                       @checked((int) old('status', $user->status ?? 1) === 1) @disabled($isSelf)>
                <span class="uf-track" aria-hidden="true"></span>
            </label>

            {{-- Department Admin: a promotion, not an access setting. Super
                 admin only, and never on your own account, for the same reason
                 your role and status are locked.

                 The hidden marker says the control was on the page: an unticked
                 checkbox posts nothing, so without it a save from a form that
                 never showed this field would read as "untick it" and quietly
                 demote someone. --}}
            @if($scope->maySetDepartmentAdminFlag() && ! $isSelf)
                <label class="uf-toggle" for="departmentAdminSwitch">
                    <span class="uf-toggle-text">
                        <b>Department Admin</b>
                        <small>Can create and manage users of their own department only, and give them permissions they hold themselves.</small>
                    </span>
                    <input type="hidden" name="department_admin_control" value="1">
                    <input type="checkbox" role="switch" id="departmentAdminSwitch" name="is_department_admin" value="1"
                           @checked(old('is_department_admin', $user->is_department_admin ?? false))>
                    <span class="uf-track" aria-hidden="true"></span>
                </label>
            @endif

            {{-- BOM upload override: Merchandising only, and the one control on
                 this form that belongs to a department admin rather than a super
                 admin. A merchant scoped to a buyer does not upload unless the
                 admin who owns that buyer says so.

                 Shown and hidden with the Department select; while hidden its
                 inputs are disabled, so nothing is posted and the stored value
                 is left alone (absent control = unchanged). --}}
            @if($editing)
                @can('setCanUpload', $user)
                    @php($bomUploadVisible = $currentDepartment === 'merchandising')
                    <label class="uf-toggle js-dept-only" for="canUploadSwitch" data-departments="merchandising" @unless($bomUploadVisible) hidden @endunless>
                        <span class="uf-toggle-text">
                            <b>BOM Upload</b>
                            <small>Can upload BOM files{{ $user->buyer ? ' for '.$user->buyer->buyer_name : '' }}. Off by default. It applies to your buyer only.</small>
                        </span>
                        <input type="hidden" name="can_upload_control" value="1" @disabled(! $bomUploadVisible)>
                        <input type="checkbox" role="switch" id="canUploadSwitch" name="can_upload" value="1"
                               @checked(old('can_upload', $user->can_upload)) @disabled(! $bomUploadVisible)>
                        <span class="uf-track" aria-hidden="true"></span>
                    </label>
                @endcan
            @endif
        </div>
    </div>
</section>

{{-- 3. Buyers --}}
@if($showBuyers)
    <section class="uf-card uf-buyers" id="uf-buyers" aria-labelledby="ufBuyersTitle">
        <header class="uf-head">
            <span class="uf-ico is-amber" aria-hidden="true"><i class="bi bi-tags"></i></span>
            <div>
                <h2 class="uf-title" id="ufBuyersTitle">Buyers</h2>
                <p class="uf-sub">Which buyers' files this person works on.</p>
            </div>
        </header>
        <div class="uf-body">
            @if($editing)
                @include('admin.users._buyer-section')
            @else
                {{-- The same block the edit screen uses. It stays hidden until a
                     buyer-scoped department is chosen, and the server re-derives
                     everything from the role actually posted. --}}
                @include('admin.users._buyer-access', [
                    'currentBuyerScopeMode' => 'all',
                    'currentBuyerIds' => [],
                    'scopeDepartments' => $buyerScopedDepartments,
                    'unscopedRoles' => $buyerUnscopedRoles,
                ])
            @endif

            {{-- Seen only while the tick list above is hidden (CSS :has). --}}
            <p class="uf-buyers-off">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Buyers are chosen only for
                {{ collect($buyerScopedDepartments)->map(fn ($key) => \App\Support\DepartmentRoles::labelOf($key))->implode(' and ') }} users.
                Anyone else works with every buyer's files.
            </p>
        </div>
    </section>
@endif

{{-- 4. Portal access --}}
@unless($isSelf)
    @include('admin.users._requisition-access')
@endunless

{{-- 5. Requisition approval --}}
<section class="uf-card" id="uf-requisition" aria-labelledby="ufRequisitionTitle">
    <header class="uf-head">
        <span class="uf-ico is-teal" aria-hidden="true"><i class="bi bi-signpost-split"></i></span>
        <div>
            <h2 class="uf-title" id="ufRequisitionTitle">Requisition approval route</h2>
            <p class="uf-sub">Who checks this person's requisitions, from their department, role and section.</p>
        </div>
    </header>
    <div class="uf-body {{ $scope->isSuperAdmin() ? 'uf-split' : '' }}">
        @include('admin.users._requisition-route')
        @if($scope->isSuperAdmin())
            @include('admin.users._requisition-section')
        @endif
    </div>
</section>

{{-- After every block it filters: the role list, BOM Upload, the section list. --}}
@include('admin.users._department-roles')

{{-- 6. Additional permissions, saved by this same form so role and permissions
     can never be posted apart. --}}
<section class="uf-card" id="uf-permissions" aria-labelledby="ufPermissionsTitle">
    <header class="uf-head">
        <span class="uf-ico is-green" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
        <div>
            <h2 class="uf-title" id="ufPermissionsTitle">Additional permissions</h2>
            <p class="uf-sub">
                @if($isSelf)
                    Your own permissions are locked here, like your role and status.
                @else
                    The role already gives the grey ticks. Tick anything extra for this person only.
                @endif
            </p>
        </div>
    </header>
    <div class="uf-body">
        @include('admin.users._permission-matrix', ['selectedRole' => $currentRoleName, 'readonly' => $isSelf])
    </div>
</section>
