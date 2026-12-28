{{--
    Portal Access — one row per switch in App\Support\PortalAccess.

    Each switch grants a small bundle of existing permissions to THIS user, on
    top of their role. The same boxes live in the permission matrix below; the
    script keeps the two in step, and shows "Included in role" and locks the row
    when the chosen role already carries the whole bundle.

    The hidden marker says the block was on the page: an unticked switch posts
    nothing, and without the marker a save from a form that never showed this
    block would read as "switch everything off".
--}}
@php
    $mine = isset($user) ? $user->getAllPermissions()->pluck('name') : collect();
    $rows = collect(\App\Support\PortalAccess::toggles())
        ->filter(fn ($t) => collect($t['permissions'])->every(fn ($p) => $scope->mayGrant($p)))
        ->map(function ($t, $key) use ($mine) {
            $held = collect($t['permissions'])->every(fn ($p) => $mine->contains($p));
            $t['held'] = $held;
            $t['on'] = old('portal_access_control') ? (bool) old('portal_access.'.$key) : $held;

            return $t;
        });
@endphp

@if($rows->isNotEmpty())
    <input type="hidden" name="portal_access_control" value="1">
    @foreach($rows as $key => $toggle)
        <input type="hidden" name="portal_access_was[{{ $key }}]" value="{{ old('portal_access_control') ? old('portal_access_was.'.$key, 0) : ($toggle['held'] ? 1 : 0) }}">
    @endforeach

    @php
        $groupNotes = [
            'Production Data Entry' => 'Which production data this person enters or uploads. Each switch also opens that data\'s own page.',
        ];
    @endphp
    <section class="uf-card" id="uf-access" aria-labelledby="ufAccessTitle">
    <header class="uf-head">
        <span class="uf-ico is-sky" aria-hidden="true"><i class="bi bi-toggles"></i></span>
        <div>
            <h2 class="uf-title" id="ufAccessTitle">Portal Access</h2>
            <p class="uf-sub">Extra abilities for this person, on top of their role.</p>
        </div>
    </header>
    <div class="uf-body">
    @foreach($rows->groupBy(fn ($t) => $t['group'] ?? 'Portal Access', true) as $group => $groupRows)
    <div class="gx-access" @if($group !== 'Portal Access') role="group" aria-labelledby="portalAccessTitle{{ $loop->index }}" @endif>
        @if($group !== 'Portal Access')
            <h3 id="portalAccessTitle{{ $loop->index }}" class="gx-access-title">{{ $group }}</h3>
            <p class="gx-access-sub">{{ $groupNotes[$group] ?? '' }}</p>
        @endif

        <ul class="gx-access-list">
            @foreach($groupRows as $key => $toggle)
                <li class="gx-access-row js-access-row" data-permissions='@json($toggle['permissions'])'>
                    <label class="gx-access-label" for="access_{{ $key }}">
                        <span class="gx-access-icon" aria-hidden="true"><i class="bi {{ $toggle['icon'] }}"></i></span>
                        <span class="gx-access-text">
                            <span class="gx-access-name">{{ $toggle['label'] }}</span>
                            <span class="gx-access-desc js-access-desc" data-default="{{ $toggle['description'] }}">{{ $toggle['description'] }}</span>
                        </span>
                    </label>

                    <span class="gx-access-badge js-access-badge" hidden>Included in role</span>

                    <label class="gx-access-switch" for="access_{{ $key }}">
                        <input type="checkbox" class="js-access-input" id="access_{{ $key }}"
                               name="portal_access[{{ $key }}]" value="1" role="switch" @checked($toggle['on'])>
                        <span class="gx-access-track" aria-hidden="true"></span>
                        <span class="visually-hidden">{{ $toggle['label'] }}</span>
                    </label>
                </li>
            @endforeach
        </ul>
    </div>
    @endforeach
    </div>
    </section>

    <style>
        .gx-access + .gx-access { margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--gx-row-line, #EEF2F7); }
        .gx-access-title { margin: 0; font-size: calc(13.5px * var(--uf-k, 1)); font-weight: 700; color: var(--gx-text, #1E293B); }
        .gx-access-sub { margin: 1px 0 10px; font-size: calc(12.5px * var(--uf-k, 1)); color: var(--gx-text-muted, #64748B); }
        .gx-access-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: 10px; }
        .gx-access-row { display: flex; align-items: center; gap: .75rem; padding: .7rem .85rem; border: 1px solid var(--gx-border, #e2e8f0); border-radius: 12px; transition: border-color .15s ease, background .15s ease; }
        .gx-access-row:hover { border-color: var(--gx-secondary-border, #BFDBFE); }
        .gx-access-row:has(.js-access-input:checked) { border-color: var(--gx-secondary-border, #BFDBFE); background: #f5f8ff; }
        .gx-access-label { display: flex; align-items: center; gap: .75rem; flex: 1 1 auto; min-width: 0; margin: 0; cursor: pointer; }
        .gx-access-icon { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 36px; width: 36px; height: 36px; border-radius: 10px; background: var(--gx-secondary-bg, #DBEAFE); color: #1d4ed8; font-size: 1rem; }
        .gx-access-text { display: flex; flex-direction: column; min-width: 0; }
        .gx-access-name { font-size: calc(14.08px * var(--uf-k, 1)); font-weight: 600; color: var(--gx-text, #1E293B); }
        .gx-access-desc { font-size: calc(12.16px * var(--uf-k, 1)); color: var(--gx-text-muted, #64748B); }
        .gx-access-badge { flex: 0 0 auto; padding: .15rem .55rem; border-radius: 999px; background: #f1f5f9; color: #64748b; font-size: calc(10.88px * var(--uf-k, 1)); font-weight: 600; }

        .gx-access-switch { position: relative; flex: 0 0 auto; width: 42px; height: 24px; margin: 0; cursor: pointer; }
        .gx-access-switch input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: inherit; }
        .gx-access-track { position: absolute; inset: 0; border-radius: 999px; background: #94a3b8; transition: background .15s ease; pointer-events: none; }
        .gx-access-track::after { content: ''; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, .25); transition: transform .15s ease; }
        .gx-access-switch input:checked + .gx-access-track { background: var(--gx-secondary, #3B82F6); }
        .gx-access-switch input:checked + .gx-access-track::after { transform: translateX(18px); }
        .gx-access-switch input:focus-visible + .gx-access-track { outline: 2px solid var(--gx-secondary, #3B82F6); outline-offset: 2px; }
        .gx-access-switch input:disabled { cursor: not-allowed; }
        .gx-access-switch input:disabled + .gx-access-track { opacity: .55; }

        @media (max-width: 575.98px) { .gx-access-badge { display: none !important; } }
    </style>

    <script>
        (function () {
            var rows = Array.prototype.slice.call(document.querySelectorAll('.js-access-row'));
            if (! rows.length) { return; }

            function boxesFor(row) {
                return JSON.parse(row.dataset.permissions).map(function (name) {
                    return document.querySelector('.js-perm-box[data-permission="' + name + '"]');
                }).filter(Boolean);
            }

            // Mirror the matrix: on when every box of the bundle is ticked,
            // locked on when the chosen role already carries all of them.
            function sync(row) {
                var boxes = boxesFor(row);
                if (boxes.length !== JSON.parse(row.dataset.permissions).length) { return; }

                var input = row.querySelector('.js-access-input');
                var badge = row.querySelector('.js-access-badge');
                var fromRole = boxes.every(function (b) { return b.disabled && b.checked; });

                input.disabled = fromRole;
                badge.hidden = ! fromRole;
                input.checked = fromRole || boxes.every(function (b) { return b.checked; });
            }

            rows.forEach(function (row) {
                row.querySelector('.js-access-input').addEventListener('change', function (e) {
                    // A box another switched-on row still needs (e.g. the shared "view" right) stays ticked.
                    var keep = [];
                    // Read once: ticking the first box re-syncs this very switch, which
                    // used to flip it back off halfway through a bundle of several.
                    var on = e.target.checked;
                    if (! on) {
                        rows.forEach(function (other) {
                            if (other !== row && other.querySelector('.js-access-input').checked) {
                                keep = keep.concat(JSON.parse(other.dataset.permissions));
                            }
                        });
                    }
                    boxesFor(row).forEach(function (b) {
                        if (b.disabled || b.checked === on) { return; }
                        if (! on && keep.indexOf(b.dataset.permission) !== -1) { return; }
                        b.checked = on;
                        b.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                });
            });

            function syncAll() { rows.forEach(sync); }

            document.addEventListener('change', function (e) {
                if (e.target.closest && e.target.closest('.js-perm-box')) { syncAll(); }
            });

            var role = document.querySelector('.js-role');
            if (role) { role.addEventListener('change', function () { setTimeout(syncAll, 0); }); }

            document.addEventListener('DOMContentLoaded', syncAll);
        })();
    </script>
@endif
