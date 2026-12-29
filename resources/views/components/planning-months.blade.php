{{--
    Chooses the "To Be Procured for N months" groups: a button that opens a
    small panel of months to tick. 1 month always shows, so it is ticked and
    locked. Sits inside a form and posts months[]; the hidden 0 says the boxes
    were on the form, so ticking none means "1 month only".

    <x-planning-months :value="$planningMonths" apply="Show" />

    value   the extra months ticked now (App\Support\PlanningMonths).
    apply   when given, the panel has its own submit button with this label.
--}}
@props(['value' => \App\Support\PlanningMonths::DEFAULT, 'label' => 'To Be Procured for', 'apply' => null, 'end' => false])

@php($limit = \App\Support\PlanningMonths::MAX_GROUPS)

<div class="gx-pm dropdown" data-planning-months data-limit="{{ $limit }}">
    @if($label)<div class="form-label">{{ $label }}</div>@endif
    <input type="hidden" name="months[]" value="0">
    <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle gx-pm-open" data-bs-toggle="dropdown"
            data-bs-auto-close="outside" aria-expanded="false">
        <i class="bi bi-calendar-range me-1" aria-hidden="true"></i>Months: <span data-pm-text>{{ \App\Support\PlanningMonths::label($value) }}</span>
    </button>
    <div class="dropdown-menu gx-pm-pop {{ $end ? 'dropdown-menu-end' : '' }}">
        <div class="gx-pm-grid" role="group" aria-label="Months to show">
            <label class="gx-pm-cell is-locked"><input type="checkbox" checked disabled><span>1</span></label>
            @foreach(range(\App\Support\PlanningMonths::MIN, \App\Support\PlanningMonths::MAX) as $month)
                <label class="gx-pm-cell">
                    <input type="checkbox" name="months[]" value="{{ $month }}" @checked(in_array($month, $value, true))><span>{{ $month }}</span>
                </label>
            @endforeach
        </div>
        <div class="gx-pm-note">1 month always shows. Choose up to {{ $limit }} more.</div>
        @if($apply)
            <button type="submit" class="btn btn-sm btn-primary w-100 mt-2"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>{{ $apply }}</button>
        @endif
    </div>
</div>

@once
<style>
    .gx-pm-open { min-height: 36px; background: #fff; white-space: nowrap; }
    .gx-pm-open:hover, .gx-pm-open.show { background: #f1f5f9; color: #1d4ed8; }
    .gx-pm-pop { width: 252px; padding: .75rem; border-radius: .9rem; z-index: 1060; }
    .gx-pm-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: .35rem; }
    .gx-pm-cell { position: relative; margin: 0; cursor: pointer; }
    .gx-pm-cell input { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: inherit; }
    .gx-pm-cell span { display: block; text-align: center; padding: .45rem 0; border: 1px solid #e2e8f0; border-radius: .6rem; background: #f8fafc; font-size: .85rem; font-weight: 600; color: #334155; }
    .gx-pm-cell input:checked + span { background: #2563eb; border-color: #2563eb; color: #fff; }
    .gx-pm-cell input:focus-visible + span { outline: 2px solid #93c5fd; outline-offset: 1px; }
    .gx-pm-cell input:disabled:not(:checked) + span { color: #cbd5e1; background: transparent; }
    .gx-pm-cell.is-locked { cursor: default; }
    .gx-pm-cell.is-locked span { opacity: .65; }
    .gx-pm-note { margin-top: .55rem; font-size: .74rem; color: #64748b; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-planning-months]').forEach(function (box) {
        var ticks = Array.prototype.slice.call(box.querySelectorAll('input[type="checkbox"][name]'));
        function draw() {
            var on = ticks.filter(function (t) { return t.checked; });
            box.querySelector('[data-pm-text]').textContent = [1].concat(on.map(function (t) { return t.value; })).join(', ');
            ticks.forEach(function (t) { t.disabled = !t.checked && on.length >= +box.dataset.limit; });
        }
        ticks.forEach(function (t) { t.addEventListener('change', draw); });
        draw();
    });
});
</script>
@endonce
