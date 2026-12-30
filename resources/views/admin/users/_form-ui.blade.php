{{-- Look and live behaviour shared by Create User and Edit User. Display only:
     no field name, value or rule is decided here. --}}
<style>
    /* The page area clips sideways; "clip" keeps that and still lets the save bar and the side card stick. */
    .content:has(.uf) { overflow-x: clip; }
    .uf-grid { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 1rem; align-items: start; margin-top: 1rem; }
    .uf-main { display: grid; gap: 1rem; min-width: 0; }
    .uf-rail { display: grid; gap: 1rem; position: sticky; top: calc(var(--app-header, 48px) + 12px); max-height: calc(100vh - var(--app-header, 48px) - 24px); overflow-y: auto; scrollbar-width: thin; }

    .uf-card { background: #fff; border: 1px solid var(--gx-border); border-radius: 14px; box-shadow: 0 1px 2px rgba(15, 23, 42, .04); min-width: 0; }
    .uf-head { display: flex; align-items: center; gap: 12px; padding: 14px 18px; border-bottom: 1px solid var(--gx-row-line); }
    .uf-ico { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 11px; background: #eef3ff; color: var(--gx-secondary-700); font-size: calc(17px * var(--uf-k, 1)); }
    .uf-ico.is-violet { background: #f1edff; color: #6d28d9; } .uf-ico.is-amber { background: #fff4dd; color: #92400e; } .uf-ico.is-sky { background: #e0f2fe; color: #075985; }
    .uf-ico.is-teal { background: #dff7f3; color: #0f766e; } .uf-ico.is-green { background: #e8f6ee; color: #0b6b4a; } .uf-ico.is-rose { background: #ffe9ec; color: #be123c; }
    .uf-title { margin: 0; font-size: calc(15px * var(--uf-k, 1)); font-weight: 700; line-height: 1.3; color: var(--gx-text); }
    .uf-sub { margin: 1px 0 0; font-size: calc(12.5px * var(--uf-k, 1)); color: var(--gx-text-muted); }
    .uf-body { padding: 18px; }

    .uf-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 16px 20px; }
    /* Exactly four fields: one line of four, not three and one alone. */
    .uf-fields:has(> :nth-child(4):last-child) { grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); }
    .uf-fields--two { grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); }
    .uf-fields > div { min-width: 0; }
    .uf .form-label { margin-bottom: 5px; font-size: calc(13px * var(--uf-k, 1)); font-weight: 600; color: #334155; }
    .uf .uf-body .form-control:not(.form-control-sm), .uf .uf-body .form-select { min-height: 42px; border-radius: 10px; font-size: calc(14px * var(--uf-k, 1)); }
    .uf .uf-body .form-control:focus, .uf .uf-body .form-select:focus { border-color: var(--gx-secondary); box-shadow: 0 0 0 3px var(--gx-secondary-bg); }
    .uf .form-text { margin-top: 5px; font-size: calc(12px * var(--uf-k, 1)); line-height: 1.45; color: var(--gx-text-muted); }
    .uf-req { color: var(--gx-danger-600); }
    .uf-link { display: inline-flex; align-items: center; margin-top: 5px; padding: 2px 0; border: 0; background: none; color: var(--gx-secondary-700); font-size: calc(12.5px * var(--uf-k, 1)); font-weight: 600; text-align: left; }
    .uf-link:hover { text-decoration: underline; }
    .uf-hint { font-size: calc(12px * var(--uf-k, 1)); color: var(--gx-warning-700); }

    /* Switches: the whole tile is the target. */
    .uf-toggles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 12px; margin-top: 16px; }
    .uf-toggle { position: relative; display: flex; align-items: center; gap: 14px; margin: 0; padding: 12px 14px; border: 1px solid var(--gx-border); border-radius: 12px; cursor: pointer; transition: border-color .15s, background .15s; }
    .uf-toggle[hidden] { display: none; }
    .uf-toggle:hover { border-color: var(--gx-secondary-border); }
    .uf-toggle:has(input:checked) { border-color: var(--gx-secondary-border); background: #f5f8ff; }
    .uf-toggle:has(input[type="checkbox"]:disabled) { cursor: not-allowed; opacity: .7; }
    .uf-toggle-text { flex: 1 1 auto; min-width: 0; }
    .uf-toggle-text b { display: block; font-size: calc(13.5px * var(--uf-k, 1)); font-weight: 600; color: var(--gx-text); }
    .uf-toggle-text small { display: block; font-size: calc(12px * var(--uf-k, 1)); line-height: 1.4; color: var(--gx-text-muted); }
    .uf-toggle input[type="checkbox"] { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .uf-track { position: relative; flex: none; width: 42px; height: 24px; border-radius: 999px; background: #94a3b8; transition: background .15s; }
    .uf-track::after { content: ''; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, .25); transition: transform .15s; }
    .uf-toggle input:checked ~ .uf-track { background: var(--gx-secondary); }
    .uf-toggle input:checked ~ .uf-track::after { transform: translateX(18px); }
    .uf-toggle input:focus-visible ~ .uf-track { outline: 2px solid var(--gx-secondary); outline-offset: 2px; }

    /* Buyers */
    .uf-buyers .js-buyer-access { margin: 0 !important; }
    .uf-buyers .js-buyer-access > .form-label { display: none !important; }
    .uf-modes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 12px; margin-bottom: 14px; }
    .uf-modes .gx-choice { margin: 0; border-radius: 12px; }
    .uf .gx-adv { border-radius: 12px; }
    .uf-ticks { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 170px), 1fr)); gap: 8px; transition: opacity .15s; }
    .uf-ticks .form-check { display: flex; align-items: center; gap: 9px; min-height: 0; margin: 0; padding: 0 12px; border: 1px solid var(--gx-border); border-radius: 10px; background: #fff; }
    .uf-ticks .form-check:has(input:checked) { border-color: var(--gx-secondary); background: #f0f5ff; }
    .uf-ticks .form-check-input { float: none; flex: none; margin: 0; }
    .uf-ticks .form-check-label { flex: 1 1 auto; padding: 9px 0; font-size: calc(13.5px * var(--uf-k, 1)); cursor: pointer; overflow-wrap: anywhere; }
    .uf-block + .uf-block { margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--gx-row-line); }
    .uf-buyers-off { display: none; margin: 0; font-size: calc(13px * var(--uf-k, 1)); color: var(--gx-text-muted); }
    .uf-buyers:has(.js-buyer-access[hidden]) .uf-buyers-off { display: block; }
    .uf-buyers:has(.js-buyer-access[hidden]) .js-buyer-open-note { display: none; }
    .uf-buyers .js-buyer-badges:not([hidden]) { margin-bottom: 12px; }

    /* Summary card */
    .uf-avatar { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 50px; height: 50px; border-radius: 50%; overflow: hidden; background: var(--gx-secondary); color: #fff; font-size: calc(18px * var(--uf-k, 1)); font-weight: 700; }
    .uf-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .uf-sum { overflow: hidden; }
    .uf-sum-top, .uf-pills { background: #f3f7ff; }
    .uf-sum-top { display: flex; align-items: center; gap: 12px; padding: 16px 16px 10px; }
    .uf-sum-who { min-width: 0; }
    .uf-sum-who strong { display: block; font-size: calc(15px * var(--uf-k, 1)); line-height: 1.3; color: var(--gx-text); overflow-wrap: anywhere; }
    .uf-sum-who span { display: block; font-size: calc(12.5px * var(--uf-k, 1)); color: var(--gx-text-muted); overflow-wrap: anywhere; }
    .uf-pills { display: flex; flex-wrap: wrap; gap: 6px; padding: 0 16px 14px; }
    .uf-pill { padding: 3px 10px; border-radius: 999px; font-size: calc(12px * var(--uf-k, 1)); font-weight: 600; background: #f1f4f9; color: #475569; }
    .uf-pill.is-blue { background: #eaf1ff; color: var(--gx-secondary-700); }
    .uf-pill.is-on { background: #e8f6ee; color: #0b6b4a; } .uf-pill.is-off { background: #fdecec; color: #b42318; }
    .uf-nav { padding: 8px; border-top: 1px solid var(--gx-row-line); }
    .uf-nav a { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 9px; color: #334155; font-size: calc(13px * var(--uf-k, 1)); font-weight: 600; text-decoration: none; }
    .uf-nav a:hover { background: #f1f6ff; color: var(--gx-secondary-700); }
    .uf-nav a.is-here { background: #eaf1ff; color: var(--gx-secondary-700); }
    .uf-nav i.is-violet { color: #6d28d9; } .uf-nav i.is-amber { color: #b45309; } .uf-nav i.is-sky { color: #0284c7; } .uf-nav i.is-teal { color: #0f766e; } .uf-nav i.is-green { color: #15803d; } .uf-nav i.is-rose { color: #be123c; } .uf-nav i.is-blue { color: #1d4ed8; }
    .uf-nav a > i { font-size: calc(15px * var(--uf-k, 1)); }
    .uf-nav a > span { flex: 1 1 auto; }
    .uf-nav em { font-style: normal; font-size: calc(11.5px * var(--uf-k, 1)); font-weight: 600; color: var(--gx-text-muted); white-space: nowrap; }
    .uf-nav em.is-done { color: #0b6b4a; } .uf-nav em.is-todo { color: #b45309; }
    .uf-meta { margin: 0; padding: 12px 18px 14px; border-top: 1px solid var(--gx-row-line); font-size: calc(12.5px * var(--uf-k, 1)); }
    .uf-meta div { display: flex; justify-content: space-between; gap: 12px; padding: 2px 0; }
    .uf-meta dt { font-weight: 500; color: var(--gx-text-muted); } .uf-meta dd { margin: 0; font-weight: 600; text-align: right; }
    /* Two parts side by side: the main thing, and the optional one behind a line. */
    .uf-split { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 3fr); gap: 28px; align-items: start; }
    .uf-side { padding-left: 28px; border-left: 1px solid var(--gx-border); min-width: 0; }
    .uf-opt { margin-left: 6px; padding: 1px 8px; border-radius: 999px; background: #f1f5f9; color: #64748b; font-size: calc(11px * var(--uf-k, 1)); font-weight: 600; }
    .uf-pane { display: grid; gap: 14px; align-content: start; min-width: 0; margin: 0; }
    .uf-pane > .btn { justify-self: start; }
    .uf-pane-title { margin: 0; font-size: calc(14px * var(--uf-k, 1)); font-weight: 700; color: var(--gx-text); }
    .uf-actions { display: flex; flex-wrap: wrap; gap: 10px; }
    .uf-checks { display: flex; flex-wrap: wrap; gap: 6px 18px; list-style: none; margin: 0; padding: 0; font-size: calc(12.5px * var(--uf-k, 1)); color: var(--gx-text-muted); }
    .uf-checks li::before { content: '\F28A'; margin-right: 6px; font-family: 'bootstrap-icons'; vertical-align: -1px; }
    .uf-checks li.is-ok { color: #0b6b4a; font-weight: 600; } .uf-checks li.is-ok::before { content: '\F26A'; }
    .uf-note { display: flex; gap: 9px; margin-top: 1rem; padding: 10px 14px; border: 1px solid #cfe0ff; border-radius: 12px; background: #f3f7ff; color: #1e3a8a; font-size: calc(13.5px * var(--uf-k, 1)); }

    .uf-save { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; gap: 10px; padding: 12px 16px; background: #fff; border: 1px solid var(--gx-border); border-radius: 14px; box-shadow: 0 -4px 18px rgba(15, 23, 42, .07); }
    .uf-save-state { flex: 1 1 auto; min-width: 0; font-size: calc(13px * var(--uf-k, 1)); font-weight: 600; color: var(--gx-text-muted); }
    .uf-save-state::before { content: ''; display: inline-block; width: 9px; height: 9px; margin-right: 9px; border-radius: 50%; background: #94a3b8; }
    .uf-save-state.is-todo::before { background: #d97706; } .uf-save-state.is-ready::before { background: #16a34a; }
    .uf-save .btn { min-height: 42px; display: inline-flex; align-items: center; justify-content: center; font-size: calc(14px * var(--uf-k, 1)); }
    .uf-save-state.is-todo { color: #b45309; } .uf-save-state.is-ready { color: #0b6b4a; }

    .uf .uf-body .btn:not(.btn-sm):not(.btn-link) { min-height: 40px; display: inline-flex; align-items: center; font-size: calc(13.5px * var(--uf-k, 1)); }

    /* Very wide screens (or a zoomed-out browser): bigger text and a wider side card, not just more empty space. */
    @media (min-width: 1900px) {
        .uf { --uf-k: 1.15; }
        .uf-grid { grid-template-columns: minmax(0, 1fr) 390px; }
        .uf .uf-body .form-control:not(.form-control-sm), .uf .uf-body .form-select { min-height: 48px; }
        .uf-body { padding: 22px; } .uf-head { padding: 16px 22px; } .uf-ico { width: 44px; height: 44px; }
        .uf-nav a { padding: 10px 12px; }
        .uf-modes .gx-choice-title { font-size: 15.5px; } .uf-modes .gx-choice-help { font-size: 13.5px; }
    }
    @media (max-width: 991.98px) {
        .uf-split { grid-template-columns: minmax(0, 1fr); gap: 20px; }
        .uf-side { padding: 20px 0 0; border-left: 0; border-top: 1px solid var(--gx-border); }
    }
    @media (max-width: 1199.98px) {
        .uf-grid { grid-template-columns: minmax(0, 1fr); }
        .uf-rail { display: none; } /* one column: the form itself is in view */
    }
    @media (max-width: 575.98px) {
        .uf-body { padding: 14px; } .uf-head { padding: 12px 14px; }
        .uf-save { flex-wrap: wrap; } .uf-save-state { flex-basis: 100%; } .uf-save .btn { flex: 1 1 0; }
        /* 16px keeps iPhones from zooming in when a field is tapped. */
        .uf .uf-body .form-control:not(.form-control-sm), .uf .uf-body .form-select { font-size: calc(16px * var(--uf-k, 1)); }
    }
    @media (prefers-reduced-motion: reduce) { .uf-toggle, .uf-track, .uf-track::after, .uf-ticks { transition: none; } }
</style>

<script>
    (function () {
        var form = document.getElementById('userForm');
        if (! form) { return; }

        var editing = form.dataset.mode === 'edit';
        var dirty = {{ $errors->any() ? 'true' : 'false' }};
        var saveState = document.getElementById('ufSaveState');

        function one(selector) { return document.querySelector(selector); }
        function value(selector) { var el = one(selector); return el ? el.value.trim() : ''; }

        function pill(selector, text) {
            var el = one(selector);
            el.textContent = text;
            el.hidden = ! text;
        }

        function chosen(selector) {
            var el = one(selector);
            return el && el.value ? el.selectedOptions[0].textContent.trim() : '';
        }

        function initials(name) {
            var parts = name.split(/\s+/).filter(Boolean);
            return parts.length ? (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase() : '';
        }

        function nav(id, text, tone) {
            var link = one('[data-uf-nav="' + id + '"]');
            link.hidden = ! document.getElementById(id);
            link.style.display = link.hidden ? 'none' : '';
            var state = link.querySelector('[data-uf-state]');
            state.textContent = text;
            state.className = tone || '';
        }

        // Required fields still empty, named by their own labels.
        function missing(section) {
            return Array.prototype.filter.call((section || form).querySelectorAll('[required]'), function (el) {
                return ! el.disabled && ! el.value.trim();
            }).map(function (el) {
                return form.querySelector('label[for="' + el.id + '"]').firstChild.textContent.trim();
            });
        }

        function required(id) {
            var left = missing(document.getElementById(id)).length;
            nav(id, left ? left + ' to fill' : 'Done', left ? 'is-todo' : 'is-done');
        }

        function update() {
            var name = value('#userName');
            one('[data-uf-name]').textContent = name || 'New user';
            one('[data-uf-email]').textContent = value('#userEmail') || 'No email yet';

            document.querySelectorAll('[data-uf-avatar]').forEach(function (avatar) {
                if (avatar.querySelector('img')) { return; }
                var letters = initials(name);
                if (letters) { avatar.textContent = letters; } else { avatar.innerHTML = '<i class="bi bi-person"></i>'; }
            });

            var department = chosen('#departmentSelect');
            var role = chosen('#roleSelect');
            pill('[data-uf-dept]', department);
            pill('[data-uf-role]', role === department ? '' : role);
            var admin = one('#departmentAdminSwitch');
            one('[data-uf-admin]').hidden = ! (admin && admin.checked);

            var active = one('#statusSwitch').checked;
            pill('[data-uf-status]', active ? 'Active' : 'Inactive');
            one('[data-uf-status]').className = 'uf-pill ' + (active ? 'is-on' : 'is-off');

            required('uf-profile');
            required('uf-role');

            var block = one('.js-buyer-access');
            var buyers = department ? 'Every buyer' : '';
            if (block && ! block.hidden) {
                var specific = one('#buyerScopeModeSpecific');
                var ticked = block.querySelectorAll('.js-buyer-list input:checked').length;
                buyers = specific && ! specific.checked ? 'All' : ticked + ' chosen';
            }
            nav('uf-buyers', buyers);

            var on = document.querySelectorAll('.js-access-input:checked').length;
            nav('uf-access', on ? on + ' on' : 'None');
            var head = one('.gx-route-step.is-head small');
            nav('uf-requisition', head ? head.textContent : (one('.gx-route-step') ? 'To Store' : ''));

            var extra = document.querySelectorAll('.js-perm-box:checked:not(:disabled)').length;
            nav('uf-permissions', extra ? extra + ' extra' : 'Role only');
            nav('uf-password', '');

            var left = missing();
            if (left.length) {
                saveState.textContent = 'Still needed: ' + left.join(', ');
                saveState.className = 'uf-save-state is-todo';
            } else {
                saveState.textContent = editing ? (dirty ? 'You have unsaved changes' : 'No changes yet') : 'Ready to save';
                saveState.className = 'uf-save-state' + (editing ? (dirty ? ' is-todo' : '') : ' is-ready');
            }
        }

        // Role and department changes set other boxes a moment later, so read the form after them.
        var timer;
        function later() { clearTimeout(timer); timer = setTimeout(update, 30); }

        ['input', 'change', 'click'].forEach(function (type) {
            form.addEventListener(type, function (e) {
                // Searching the permission list is not an edit.
                if (type !== 'click' && e.target.name) { dirty = true; }
                later();
            });
        });

        // --- Photo: show the picked picture before it is saved
        var photo = one('#userPhoto');
        if (photo) {
            photo.addEventListener('change', function () {
                var file = photo.files[0];
                if (! file || file.type.indexOf('image/') !== 0) { return; }
                var url = URL.createObjectURL(file);
                document.querySelectorAll('[data-uf-avatar]').forEach(function (avatar) {
                    var img = document.createElement('img');
                    img.alt = '';
                    img.src = url;
                    avatar.replaceChildren(img);
                });
            });
        }

        // --- Email for staff who have none
        var staffEmail = one('#ufStaffEmail');
        if (staffEmail) {
            staffEmail.addEventListener('click', function () {
                var id = value('#employeeId');
                one('#ufStaffEmailHint').hidden = !! id;
                if (! id) { one('#employeeId').focus(); return; }
                var email = one('#userEmail');
                email.value = id.toLowerCase() + '@' + staffEmail.dataset.domain;
                email.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        // --- Suggested password: 10 characters, none that look alike (0/O, 1/l/I)
        function password() {
            var sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789'];
            var all = sets.join('');
            // Rejection sampling, so every character is equally likely.
            function pick(from) {
                var n = new Uint32Array(1);
                var limit = Math.floor(4294967296 / from.length) * from.length;
                do { crypto.getRandomValues(n); } while (n[0] >= limit);
                return from[n[0] % from.length];
            }
            var out;
            do {
                out = '';
                while (out.length < 10) { out += pick(all); }
            } while (! sets.every(function (set) { return out.split('').some(function (c) { return set.indexOf(c) !== -1; }); }));
            return out;
        }

        document.querySelectorAll('[data-suggest-password]').forEach(function (button) {
            button.addEventListener('click', function () {
                var made = password();
                document.querySelectorAll(button.dataset.suggestPassword).forEach(function (input) {
                    input.value = made;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    // Show it, so it can be given to the person.
                    var toggle = input.parentNode.querySelector('button');
                    if (input.type === 'password' && toggle) { toggle.click(); }
                });
            });
        });

        // --- New password: tell the person what is right as they type
        var fresh = one('#newPassword');
        if (fresh) {
            var again = one('#newPasswordConfirm');
            var check = function () {
                one('[data-check="length"]').classList.toggle('is-ok', fresh.value.length >= 8);
                one('[data-check="match"]').classList.toggle('is-ok', fresh.value !== '' && fresh.value === again.value);
            };
            one('#passwordForm').addEventListener('input', check);
        }

        // --- Mark the section being read in the side card
        var links = Array.prototype.slice.call(document.querySelectorAll('[data-uf-nav]'));
        var queued = false;
        function here() {
            queued = false;
            var shown = links.filter(function (link) { return ! link.hidden; });
            var current = shown[0];
            shown.forEach(function (link) {
                if (document.getElementById(link.dataset.ufNav).getBoundingClientRect().top < window.innerHeight * .4) { current = link; }
            });
            if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) { current = shown[shown.length - 1]; }
            links.forEach(function (link) { link.classList.toggle('is-here', link === current); });
        }
        window.addEventListener('scroll', function () {
            if (! queued) { queued = true; requestAnimationFrame(here); }
        }, { passive: true });

        document.addEventListener('DOMContentLoaded', function () { later(); here(); });
        update();
    })();
</script>
