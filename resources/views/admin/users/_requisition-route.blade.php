{{--
    Requisition approval route — says, as the admin fills in the form, who will
    check this person's requisitions.

    Display only. It mirrors RequisitionReviewChain (the nearest head only -
    section head, else department head - then the Store; a head's own sheet goes straight to the Store)
    from the same data the chain reads, so the admin can see a wrong
    department, role or section BEFORE saving instead of finding out when a
    requisition goes to the wrong person.

    The department comes from the chosen ROLE, exactly as it does on the server:
    a role mapped to no department (Requisition Raiser) has no heads at all.
--}}
@php
    $routeDepartments = \App\Models\Department::query()->active()->with('head:id,name')->get(['id', 'key', 'label', 'head_user_id'])
        ->mapWithKeys(fn ($d) => [$d->key => ['label' => $d->label, 'head' => $d->head ? ['id' => $d->head->id, 'name' => $d->head->name] : null]]);
    $routeSections = \App\Models\IndentSection::selectable()->with('head:id,name')->get(['id', 'name', 'department_key', 'head_user_id'])
        ->mapWithKeys(fn ($s) => [$s->id => ['name' => $s->name, 'department' => $s->department_key, 'head' => $s->head ? ['id' => $s->head->id, 'name' => $s->head->name] : null]]);

    $routePayload = [
        'departments' => $routeDepartments,
        'sections' => $routeSections,
        'selfId' => isset($user) ? $user->id : null,
        'storeSide' => ['store', 'management'],
    ];

    $heads = collect();
    if (isset($user)) {
        $routeDepartments->each(fn ($d, $key) => ($d['head']['id'] ?? null) === $user->id ? $heads->push('Department Head of '.$d['label']) : null);
        $routeSections->each(fn ($s) => ($s['head']['id'] ?? null) === $user->id ? $heads->push('Section Head of '.$s['name']) : null);
    }
@endphp

<div class="gx-route" data-route='@json($routePayload)'>
    <div class="gx-route-body">
        <ol class="gx-route-flow js-route-flow" aria-live="polite"></ol>
        <p class="gx-route-note js-route-note mb-0"></p>

        @if($heads->isNotEmpty())
            <p class="gx-route-heads mb-0">
                <strong>{{ $heads->implode(' · ') }}.</strong>
                Their own requisitions skip the head step and go straight to the Store.
            </p>
        @endif

        @if($scope->isSuperAdmin())
            <a href="{{ route('admin.departments.index') }}" class="gx-route-link">
                <i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Set Section and Department Heads
            </a>
        @endif
    </div>
</div>

<style>
    .gx-route-body { display: grid; gap: .6rem; }
    .gx-route-flow { list-style: none; margin: 0; padding: 0; display: flex; align-items: stretch; }
    .gx-route-step { flex: 1 1 0; display: flex; align-items: center; gap: 12px; min-width: 0; padding: 12px 14px; border: 1px solid var(--gx-border, #e2e8f0); border-radius: 12px; background: #fff; line-height: 1.3; }
    .gx-route-step.is-head { border-color: var(--gx-secondary-border, #BFDBFE); background: #f0f5ff; }
    .gx-route-dot { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 50%; background: #f1f5f9; color: #475569; font-size: calc(15px * var(--uf-k, 1)); font-weight: 700; }
    .is-head .gx-route-dot { background: var(--gx-secondary, #2563EB); color: #fff; font-size: calc(13px * var(--uf-k, 1)); }
    .is-store .gx-route-dot { background: #e8f6ee; color: #0b6b4a; }
    .gx-route-text { min-width: 0; }
    .gx-route-text small { display: block; font-size: calc(11.5px * var(--uf-k, 1)); font-weight: 600; color: var(--gx-text-muted, #64748B); }
    .gx-route-text b { display: block; font-size: calc(14px * var(--uf-k, 1)); font-weight: 700; color: var(--gx-text, #1E293B); overflow-wrap: anywhere; }
    .gx-route-text em { display: block; font-style: normal; font-size: calc(12px * var(--uf-k, 1)); color: var(--gx-text-muted, #64748B); }
    .gx-route-arrow { flex: 0 0 34px; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 15px; }
    @media (max-width: 767.98px) {
        .gx-route-flow { flex-direction: column; }
        .gx-route-arrow { flex-basis: 26px; } .gx-route-arrow i { transform: rotate(90deg); }
    }
    .gx-route-note { font-size: calc(12.5px * var(--uf-k, 1)); color: var(--gx-text-muted, #64748B); }
    .gx-route-note.is-warning { color: #b45309; }
    .gx-route-heads { font-size: calc(12.5px * var(--uf-k, 1)); color: var(--gx-text, #1E293B); }
    .gx-route-link { font-size: calc(12.5px * var(--uf-k, 1)); font-weight: 600; text-decoration: none; }
</style>

<script>
    (function () {
        var box = document.querySelector('.gx-route');
        if (! box) { return; }

        var data = JSON.parse(box.dataset.route);
        var flow = box.querySelector('.js-route-flow');
        var note = box.querySelector('.js-route-note');
        var roleSelect = document.querySelector('.js-role');

        function el(tag, cls, text) {
            var node = document.createElement(tag);
            if (cls) { node.className = cls; }
            if (text) { node.textContent = text; }
            return node;
        }

        function initials(name) {
            var parts = name.split(/\s+/).filter(Boolean);
            return (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
        }

        // icon: a Bootstrap icon name, or nothing to show the person's initials.
        function step(label, text, cls, icon, under) {
            var li = el('li', 'gx-route-step ' + (cls || ''));
            var dot = el('span', 'gx-route-dot', icon ? '' : initials(text));
            dot.setAttribute('aria-hidden', 'true');
            if (icon) { dot.appendChild(el('i', 'bi ' + icon)); }
            var body = el('span', 'gx-route-text');
            body.appendChild(el('small', '', label));
            body.appendChild(el('b', '', text));
            if (under) { body.appendChild(el('em', '', under)); }
            li.appendChild(dot);
            li.appendChild(body);
            return li;
        }

        function arrow() {
            var li = el('li', 'gx-route-arrow');
            li.setAttribute('aria-hidden', 'true');
            li.appendChild(el('i', 'bi bi-arrow-right'));
            return li;
        }

        function render(steps, message, warn) {
            flow.innerHTML = '';
            steps.forEach(function (s, i) {
                if (i) { flow.appendChild(arrow()); }
                flow.appendChild(s);
            });
            note.textContent = message || '';
            note.classList.toggle('is-warning', !! warn);
        }

        function update() {
            // Read each time: the section box comes after this script on the page.
            var sectionSelect = document.getElementById('requisitionSection');
            var option = roleSelect && roleSelect.selectedOptions[0];
            var department = option && option.value ? option.dataset.department : '';

            if (! option || ! option.value) {
                render([], 'Choose a department and role to see the route.');
                return;
            }

            var me = step('Raised by', 'This person', '', 'bi-person');
            var store = step('Then', 'Store', 'is-store', 'bi-box-seam');

            // A role mapped to no department has no heads at all.
            if (! department || department === 'other') {
                render([me, store], 'This role belongs to no department, so requisitions skip every head and go straight to the Store. Pick the department’s own role to route them through its heads.', true);
                return;
            }

            if (data.storeSide.indexOf(department) !== -1) {
                render([me, step('Then', 'Store Head', 'is-store', 'bi-box-seam')], 'A Store or Management user raises the final requisition. It has no department head step.');
                return;
            }

            var dept = data.departments[department] || null;
            var section = sectionSelect && sectionSelect.value ? data.sections[sectionSelect.value] : null;
            var message = '';
            var warn = false;

            if (section && section.department !== department) {
                message = section.name + ' is not a ' + (dept ? dept.label : 'this department') + ' section, so its head is ignored. Pick one of this department\u2019s sections.';
                warn = true;
                section = null;
            }

            var sectionHead = section && section.head ? section.head : null;
            var departmentHead = dept && dept.head ? dept.head : null;

            // A head left over from another department is not used (the same
            // rule as RequisitionReviewChain::sectionHeadFor()).
            if (sectionHead && departmentHead && sectionHead.id !== departmentHead.id
                && Object.keys(data.departments).some(function (key) {
                    return key !== department && data.departments[key].head && data.departments[key].head.id === sectionHead.id;
                })) {
                sectionHead = null;
            }

            // The nearest head is the ONLY one a sheet stops at (the same rule
            // as RequisitionReviewChain::stepsFor()[0]): the Section Head when
            // the section has one, otherwise the Department Head. A head's own
            // requisition skips their own step.
            var head = null;

            if (sectionHead && sectionHead.id !== data.selfId) {
                head = step('Section Head', sectionHead.name, 'is-head', '', section.name);
            } else if (departmentHead && departmentHead.id !== data.selfId) {
                head = step('Department Head', departmentHead.name, 'is-head', '', dept.label);
            }

            // A Section Head's own requisition goes straight to the Store.
            var isSectionHead = Object.keys(data.sections).some(function (id) {
                return data.sections[id].head && data.sections[id].head.id === data.selfId;
            });

            if (isSectionHead) { head = null; }

            var steps = head ? [me, head, store] : [me, store];

            if (message === '') {
                if (isSectionHead) {
                    message = 'This person is a Section Head, so their own requisitions go straight to the Store.';
                } else if (head && section && ! sectionHead) {
                    message = section.name + ' has no Section Head yet, so its requisitions go to the Department Head.';
                } else if (head) {
                    message = 'A requisition stops at one head only: the Section Head when the section has one, otherwise the Department Head. Then it goes to the Store.';
                } else if ((sectionHead && sectionHead.id === data.selfId) || (departmentHead && departmentHead.id === data.selfId)) {
                    message = 'This person is a head, so their own requisitions skip that step.';
                } else {
                    message = 'No Section or Department Head is set for ' + (dept ? dept.label : 'this department') + ', so requisitions go straight to the Store.';
                    warn = true;
                }
            }

            render(steps, message, warn);
        }

        document.addEventListener('change', function (event) {
            if (event.target.matches && event.target.matches('.js-department, .js-role, #requisitionSection')) { setTimeout(update, 0); }
        });

        document.addEventListener('DOMContentLoaded', update);
        update();
    })();
</script>
