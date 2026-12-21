@php
    $workspaceLockRoles = $workspaceLockRoles ?? collect();
    $workspaceLockUsers = $workspaceLockUsers ?? collect();
    $authUser = auth()->user();
    $canLockFiles = $authUser?->hasRole('admin');

    // Role half of the Delete gate only. This list used to stop here, which
    // made it weaker than the file page and than destroy() itself: a merchant
    // saw a live red Delete on a file the admin lock or the buyer lock had
    // already made read-only for them. Pressing it earned a 403. The two
    // per-file lock checks are applied inside the row loop below, so the gate
    // here now matches $canDeleteFile in ExcelFileController::show() exactly.
    $canDeleteFilesByRole = $authUser?->hasRole('admin') || $authUser?->hasRole('merchant');

    // Resolved by ExcelFileSummaryService in the controller. Falling back to
    // resolving it here would reintroduce the cell-hydration cost this replaced,
    // so an unset value simply shows blanks.
    $fileSummaries = $fileSummaries ?? [];

    $statusOptions = collect($files)->pluck('status')->filter()->unique()->sort()->values();

    // Built from the buyer names already resolved for the rows on this page, so
    // the dropdown can never offer a buyer the list cannot show. Display-only:
    // every department still receives every file from the controller.
    $buyerOptions = collect($fileSummaries)
        ->pluck('Buyer Name')
        ->filter()
        ->unique()
        ->sort()
        ->values();
@endphp

<div class="card shadow-sm border-0 gx-card" data-file-table>
    <div class="card-body">
        {{-- Filtering runs in the browser over rows already on the page, which
             suits a list this size and keeps the lock/permission logic below
             server-rendered. --}}
        <div class="row g-2 align-items-end mb-3">
            <div class="col-12 col-lg-4">
                <label class="form-label small fw-semibold mb-1" for="fileSearch">Search</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                    <input type="search" id="fileSearch" class="form-control" data-file-search
                           placeholder="Buyer, season, style or contract…" autocomplete="off">
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1" for="fileBuyer">Buyer</label>
                <select id="fileBuyer" class="form-select" data-file-buyer>
                    <option value="">All buyers</option>
                    @foreach($buyerOptions as $option)
                        <option value="{{ strtolower($option) }}">{{ $option }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold mb-1" for="fileStatus">Status</label>
                <select id="fileStatus" class="form-select" data-file-status>
                    <option value="">All statuses</option>
                    @foreach($statusOptions as $option)
                        <option value="{{ strtolower($option) }}">{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-lg-3 d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary" data-file-clear>Clear</button>
                <button type="button" class="btn btn-outline-primary" data-file-export disabled>
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Export <span data-file-export-count></span>
                </button>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-2 d-none" data-file-chips></div>

        <div class="small text-muted mb-2" data-file-count aria-live="polite"></div>

        <div class="table-responsive gx-table-scroll">
        <table class="table align-middle mb-0 gx-file-table gx-file-table--modern">
            <thead>
                <tr>
                    <th style="width:38px;">
                        <input type="checkbox" class="form-check-input" data-file-select-all
                               aria-label="Select all files">
                    </th>
                    <th>#</th>
                    <th><button type="button" class="gx-sort" data-sort="1">Buyer Name <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                    <th><button type="button" class="gx-sort" data-sort="2">Season Name <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                    <th><button type="button" class="gx-sort" data-sort="3">Style Name <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                    <th><button type="button" class="gx-sort" data-sort="4">Contract Number <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                    <th><button type="button" class="gx-sort" data-sort="5">Contract Shipment Date <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                    <th><button type="button" class="gx-sort" data-sort="6">Status <i class="bi bi-arrow-down-up" aria-hidden="true"></i></button></th>
                    <th width="280">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($files as $file)
                    @php
                        $summary = ($fileSummaries[$file->id] ?? []) + [
                            'Buyer Name' => '',
                            'Season Name' => '',
                            'Style Name' => '',
                            'Contract Number' => '',
                            'Contract Shipment Date' => '',
                        ];

                        $status = strtolower($file->status ?? 'pending');
                        $isFileLocked = (bool) ($file->is_locked ?? false);
                        $isLockedForCurrentUser = $file->isLockedForUser($authUser);
                        $isBuyerLockedForCurrentUser = $file->isBuyerLockedForUser($authUser);

                        // Same three conditions destroy() enforces, in the same
                        // order: the role, the admin lock, the buyer lock.
                        $canDeleteThisFile = $canDeleteFilesByRole
                            && ! $isLockedForCurrentUser
                            && ! $isBuyerLockedForCurrentUser;

                        // Adding rows from a new Excel, and undoing the latest such
                        // import, share the More menu with Delete.
                        $canAppendThisFile = $authUser?->mayUploadBom()
                            && ($authUser->hasRole('admin') || $authUser->hasRole('merchant'))
                            && ! $isLockedForCurrentUser
                            && ! $isBuyerLockedForCurrentUser
                            && $file->buyer_id && $file->buyer_season_id;
                        $latestImport = $canAppendThisFile ? app(\App\Services\ExcelFileAppend::class)->latestActive($file) : null;

                        $statusClass = match($status) {
                            'pending' => 'warning',
                            'processing' => 'info',
                            'completed' => 'success',
                            'locked' => 'secondary',
                            default => 'secondary',
                        };

                        $actionLabel = $isLockedForCurrentUser
                            ? 'View'
                            : match($status) {
                                'pending' => 'Open',
                                'processing' => 'Edit',
                                'completed' => 'Open',
                                'locked' => 'View',
                                default => 'Open',
                            };
                    @endphp

                    <tr class="{{ $isLockedForCurrentUser ? 'table-warning' : '' }}"
                        data-file-row
                        data-status="{{ $status }}"
                        data-buyer="{{ strtolower($summary['Buyer Name']) }}"
                        data-search="{{ strtolower(collect($summary)->filter()->implode(' ')) }}">
                        <td>
                            <input type="checkbox" class="form-check-input" data-file-check
                                   value="{{ $file->id }}"
                                   data-export="{{ collect([$summary['Buyer Name'], $summary['Season Name'], $summary['Style Name'], $summary['Contract Number'], $summary['Contract Shipment Date'], $status])->implode('|') }}"
                                   aria-label="Select this file">
                        </td>
                        <td>{{ $loop->iteration }}</td>
                        <td>
                            @if($summary['Buyer Name'])
                                <div class="d-flex align-items-center gap-2">
                                    <span class="gx-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($summary['Buyer Name'], 0, 1)) }}</span>
                                    <span class="fw-semibold">{{ $summary['Buyer Name'] }}</span>
                                </div>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            @if($summary['Season Name'])<span class="gx-chip">{{ $summary['Season Name'] }}</span>@else<span class="text-muted">-</span>@endif
                        </td>
                        <td class="fw-semibold">{{ $summary['Style Name'] ?: '-' }}</td>
                        <td>{{ $summary['Contract Number'] ?: '-' }}</td>
                        <td class="text-nowrap">
                            @if($summary['Contract Shipment Date'])
                                <i class="bi bi-calendar-event text-muted me-1" aria-hidden="true"></i>{{ $summary['Contract Shipment Date'] }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex flex-column gap-1 align-items-start">
                                <span class="gx-status gx-status--{{ $statusClass }}">
                                    <span class="gx-status-dot" aria-hidden="true"></span>{{ ucfirst($status) }}
                                </span>

                                @if($isFileLocked)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" title="{{ $file->lock_reason ?: 'Locked by admin' }}">
                                        <i class="bi bi-lock-fill me-1" aria-hidden="true"></i>{{ $file->lockScopeLabel() }} lock
                                    </span>
                                    @if($isLockedForCurrentUser)
                                        <small class="text-danger fw-semibold">Read only for you</small>
                                    @endif
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="d-flex gap-1 flex-wrap">
                                <a href="{{ route('uploaded-files.show', $file->id) }}"
                                   class="btn btn-sm {{ $isLockedForCurrentUser ? 'btn-outline-secondary' : 'btn-primary' }}"
                                   title="{{ $isLockedForCurrentUser ? 'This file is locked. You can view only.' : 'Open file' }}">
                                    <i class="bi {{ $isLockedForCurrentUser ? 'bi-eye' : 'bi-box-arrow-up-right' }} me-1" aria-hidden="true"></i>{{ $actionLabel }}
                                </a>

                                @if($canLockFiles)
                                    <button type="button"
                                            class="btn btn-sm {{ $isFileLocked ? 'btn-warning' : 'btn-outline-warning' }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#fileLockModal{{ $file->id }}">
                                        <i class="bi {{ $isFileLocked ? 'bi-lock-fill' : 'bi-unlock' }}"></i>
                                        {{ $isFileLocked ? 'Manage' : 'Lock' }}
                                    </button>
                                @endif

                                @if($canDeleteThisFile || $canAppendThisFile)
                                    {{-- Delete sits behind "More" so a stray click on the
                                         row cannot remove a file. data-file-delete-form
                                         carries the id so the handler below can drop this
                                         file's unsaved-draft key on the way out. --}}
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown"
                                                data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                            <i class="bi bi-three-dots me-1" aria-hidden="true"></i>More
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            @if($canAppendThisFile)
                                                <li>
                                                    <a class="dropdown-item" href="{{ route('merchant.import.index', ['file' => $file->id]) }}">
                                                        <i class="bi bi-file-earmark-plus me-2" aria-hidden="true"></i>Add rows from Excel
                                                    </a>
                                                </li>
                                            @endif
                                            @if($latestImport)
                                                <li>
                                                    <form action="{{ route('merchant.import.undo', $latestImport->id) }}" method="POST"
                                                          data-confirm-title="Undo the last import?"
                                                          data-confirm-message="The {{ $latestImport->row_count }} rows added from {{ $latestImport->source_name }} are removed again. This works only while nobody has worked on them."
                                                          data-confirm-label="Undo import">
                                                        @csrf
                                                        <button type="submit" class="dropdown-item">
                                                            <i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i>Undo last import ({{ $latestImport->row_count }} rows)
                                                        </button>
                                                    </form>
                                                </li>
                                            @endif
                                            @if($canDeleteThisFile)
                                            <li>
                                                <form action="{{ route('uploaded-files.destroy', $file->id) }}"
                                                      method="POST"
                                                      data-file-delete-form
                                                      data-confirm-title="Delete this file?"
                                                      data-confirm-message="This removes the uploaded file and all of its worksheet rows. It cannot be undone."
                                                      data-confirm-label="Delete file"
                                                      data-file-id="{{ $file->id }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item text-danger">
                                                        <i class="bi bi-trash me-2" aria-hidden="true"></i>Delete file
                                                    </button>
                                                </form>
                                            </li>
                                            @endif
                                        </ul>
                                    </div>
                                @endif
                            </div>

                            @if($isFileLocked && ($file->lockedBy || $file->locked_at))
                                <div class="small text-muted mt-1">
                                    @if($file->lockedBy)
                                        By {{ $file->lockedBy->name }}
                                    @endif
                                    @if($file->locked_at)
                                        {{ $file->lockedBy ? ' · ' : '' }}{{ $file->locked_at->format('Y-m-d H:i') }}
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9">
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-inbox d-block mb-2" style="font-size:32px;"></i>
                                <div class="fw-semibold mb-1">No BOM files yet</div>
                                <p class="small mb-3">Upload a merchant input file to start the workspace.</p>
                                @if(! empty($uploadModalId))
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#{{ $uploadModalId }}">
                                        <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Upload your first BOM
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse

                {{-- Shown when a filter matches nothing; the empty row above is
                     for when there is genuinely no data at all. --}}
                <tr class="d-none" data-file-no-match>
                    <td colspan="9" class="text-center text-muted py-4">
                        No file matches the current filters.
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>
</div>

@if($canLockFiles)
    @foreach($files as $file)
        @php
            $isFileLocked = (bool) ($file->is_locked ?? false);
            $lockScope = $file->lock_scope ?: 'all_users';
            $lockedUserIds = collect($file->locked_user_ids ?? [])->map(fn ($id) => (int) $id)->all();
            $lockedRoleIds = collect($file->locked_role_ids ?? [])->map(fn ($id) => (int) $id)->all();
        @endphp

        <div class="modal fade" id="fileLockModal{{ $file->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <form method="POST" action="{{ route('uploaded-files.lock', $file->id) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="locked" value="0">

                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title mb-0">Workspace File Lock Control</h5>
                                <small class="text-muted">{{ $file->original_file_name ?? $file->file_name }}</small>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <div class="alert alert-info py-2 small">
                                Admin lock makes matching users read-only. Locked users cannot edit, update, paste changes, or add rows. Delete remains available only for admin and merchant.
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch" id="workspaceFileLocked{{ $file->id }}" name="locked" value="1" @checked($isFileLocked)>
                                <label class="form-check-label fw-bold" for="workspaceFileLocked{{ $file->id }}">Lock this workspace file</label>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Lock scope</label>
                                    <select name="lock_scope" class="form-select">
                                        <option value="all_users" @selected($lockScope === 'all_users')>Lock all users</option>
                                        <option value="specific_roles" @selected($lockScope === 'specific_roles')>Lock specific roles</option>
                                        <option value="specific_users" @selected($lockScope === 'specific_users')>Lock specific users</option>
                                    </select>
                                    <small class="text-muted">Choose who cannot edit this file.</small>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Specific roles</label>
                                    <select name="locked_role_ids[]" class="form-select" multiple size="6">
                                        @foreach($workspaceLockRoles as $role)
                                            <option value="{{ $role->id }}" @selected(in_array((int) $role->id, $lockedRoleIds, true))>
                                                {{ ucfirst(str_replace('_', ' ', $role->name)) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted">Used only when scope is specific roles.</small>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Specific users</label>
                                    <select name="locked_user_ids[]" class="form-select" multiple size="6">
                                        @foreach($workspaceLockUsers as $lockUser)
                                            <option value="{{ $lockUser->id }}" @selected(in_array((int) $lockUser->id, $lockedUserIds, true))>
                                                {{ $lockUser->name }} - {{ $lockUser->email }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted">Used only when scope is specific users.</small>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label fw-semibold">Lock reason / note</label>
                                <textarea name="lock_reason" rows="3" class="form-control" placeholder="Why is this file locked?">{{ $file->lock_reason }}</textarea>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save Lock Control</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
@endif

{{-- Dense list: one hairline between rows, no floating row cards, so a
     screen shows many more files. Always loaded (it used to sit inside the
     delete-permission block, so Store users got a different table). --}}
<style>
    .content .table.gx-file-table--modern { border-collapse: collapse !important; border-spacing: 0 !important; min-width: 0; }
    .content .table.gx-file-table--modern thead th { border: 0 !important; border-bottom: 1px solid #E2EAF2 !important; border-radius: 0 !important; background: #F6F9FC !important; padding: 8px 10px !important; font-size: 11px !important; letter-spacing: .04em; text-transform: uppercase; color: #5B7383 !important; white-space: nowrap; }
    .content .table.gx-file-table--modern tbody tr { box-shadow: none !important; transform: none !important; }
    .content .table.gx-file-table--modern tbody td { border: 0 !important; border-bottom: 1px solid #EEF3F8 !important; border-radius: 0 !important; box-shadow: none !important; background: #fff !important; padding: 6px 10px !important; font-size: 13px !important; line-height: 1.3; }
    .content .table.gx-file-table--modern tbody tr:hover td { background: #F2F8FD !important; }
    .content .table.gx-file-table--modern tbody tr.table-warning td { background: #fffbeb !important; }
    .content .table.gx-file-table--modern tbody td:first-child { color: inherit !important; font-weight: 400; }
    .content .table.gx-file-table--modern .btn-sm { min-height: 26px; height: 26px; padding: 2px 10px; font-size: 12px; line-height: 1.6; border-radius: 6px !important; }
    [data-file-table] .card-body { padding: 10px 12px; }
    [data-file-table] .gx-table-scroll { max-height: calc(100vh - 210px); }
</style>

@if($canDeleteFilesByRole)
    {{-- The row cards each form their own stacking layer; lift the row whose
         menu is open so the menu is not painted under the row below it. --}}
    <style>
        .gx-avatar { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; flex: 0 0 30px; border-radius: 50%; background: var(--bs-primary-bg-subtle, #dbeafe); color: var(--bs-primary, #2563eb); font-weight: 700; font-size: .8rem; }
        .gx-chip { display: inline-block; padding: .15rem .55rem; border-radius: 999px; background: var(--bs-tertiary-bg, #f1f5f9); border: 1px solid var(--bs-border-color, #e2e8f0); font-size: .78rem; font-weight: 600; }
        .gx-status { display: inline-flex; align-items: center; gap: 6px; padding: .2rem .6rem; border-radius: 999px; font-size: .78rem; font-weight: 600; }
        .gx-status-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
        .gx-status--warning { background: #fef3c7; color: #b45309; }
        .gx-status--info { background: #dbeafe; color: #1d4ed8; }
        .gx-status--success { background: #dcfce7; color: #15803d; }
        .gx-status--secondary { background: #e2e8f0; color: #475569; }

        tr:has(.dropdown-menu.show) { position: relative; z-index: 20; }
        tr:has(.dropdown-menu.show) .dropdown-menu { z-index: 30; }
        /* The scrolling table box clips a menu that opens past its last row, so
           it grows while a row menu is open (three entries need about 170px). */
        .gx-table-scroll:has(.dropdown-menu.show) { min-height: 260px; }

        /* Toolbar: every control the same height so labels and boxes line up. */
        [data-file-table] .form-label { font-size: 12px; margin-bottom: 6px; }
        [data-file-table] .form-control,
        [data-file-table] .form-select,
        [data-file-table] .input-group-text { height: 40px; min-height: 40px; }
        [data-file-table] .row > div > .btn { height: 40px; }
        [data-file-table] [data-file-count] { font-size: 13px; color: #64748b; }
        .gx-file-table--modern td:nth-child(3) { white-space: nowrap; }

        /* Row menu: roomier, readable, and a quiet More button. */
        .gx-file-table .dropdown-menu { min-width: 210px; padding: 6px; border: 1px solid #e2e8f0; border-radius: 14px; box-shadow: 0 12px 32px rgba(15, 23, 42, .14); }
        .gx-file-table .dropdown-item { display: flex; align-items: center; gap: 8px; padding: .55rem .75rem; border-radius: 9px; font-size: 13px; font-weight: 500; }
        .gx-file-table .dropdown-item:hover { background: #f1f5f9; }
        .gx-file-table .dropdown-item.text-danger:hover { background: #fef2f2; }
        .gx-file-table .btn-outline-secondary { background: #fff !important; color: #475569 !important; border-color: #cbd5e1 !important; }
        .gx-file-table .btn-outline-secondary:hover,
        .gx-file-table .btn-outline-secondary.show { background: #f1f5f9 !important; color: #0f172a !important; }
    </style>
    {{-- Delete used to sit on the file page, where submitting it also cleared
         that file's unsaved-draft key from localStorage. The button moved here,
         so the clearing moves with it — otherwise a draft would outlive the
         file it belongs to and be offered back on the next file to take that
         id. Delegated, so it covers every row including any added later. --}}
    <script>
        // A fixed-position row menu would stay behind when the page scrolls; close it instead.
        document.addEventListener('scroll', function () {
            document.querySelectorAll('.gx-file-table .dropdown-menu.show').forEach(function (menu) {
                var toggle = menu.parentElement && menu.parentElement.querySelector('[data-bs-toggle="dropdown"]');
                var inst = toggle && window.bootstrap && window.bootstrap.Dropdown.getInstance(toggle);
                if (inst) inst.hide();
            });
        }, true);
    </script>
    <script>
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('[data-file-delete-form]');

        if (! form) {
            return;
        }

        // The confirmation is the shared dialog (data-confirm-* on the form);
        // this runs again once it is confirmed, and only then clears the draft.
        if (form.dataset.confirmed !== '1') {
            return;
        }

        try {
            localStorage.removeItem(`excel_draft_user_{{ auth()->id() }}_file_${form.dataset.fileId}`);
        } catch (e) {
            // Private mode or a full quota — the delete itself still proceeds.
        }
    });
    </script>
@endif
