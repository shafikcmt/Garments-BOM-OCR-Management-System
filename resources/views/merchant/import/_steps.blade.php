@php($labels = [1 => 'Choose file', 2 => 'Match columns', 3 => 'Preview and import'])
<style>
    .gx-stepper { display: flex; align-items: center; gap: 0; margin: 0 0 1.25rem; padding: 0; list-style: none; flex-wrap: wrap; row-gap: .5rem; }
    .gx-stepper li { display: flex; align-items: center; gap: .55rem; font-size: .9rem; font-weight: 600; color: var(--bs-secondary-color, #64748b); }
    .gx-stepper li + li::before { content: ""; width: 44px; height: 2px; margin: 0 .75rem; background: var(--bs-border-color, #cbd5e1); }
    .gx-stepper li.is-done + li::before, .gx-stepper li.is-current::before { background: #22c55e; }
    .gx-stepper .gx-step-dot { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 50%; background: var(--bs-tertiary-bg, #e2e8f0); color: var(--bs-secondary-color, #64748b); font-size: .8rem; }
    .gx-stepper li.is-current { color: var(--bs-body-color, #0f172a); }
    .gx-stepper li.is-current .gx-step-dot { background: var(--bs-primary, #2563eb); color: #fff; box-shadow: 0 0 0 4px var(--bs-primary-bg-subtle, #dbeafe); }
    .gx-stepper li.is-done { color: #15803d; }
    .gx-stepper li.is-done .gx-step-dot { background: #22c55e; color: #fff; }
    .gx-action-bar { position: sticky; bottom: 0; z-index: 5; margin-top: 1rem; padding: .85rem 1rem; background: var(--bs-body-bg, #fff); border: 1px solid var(--bs-border-color, #e2e8f0); border-radius: 14px; box-shadow: 0 -4px 18px rgba(15, 23, 42, .08); }
</style>
<ol class="gx-stepper" aria-label="Import steps">
    @foreach($labels as $n => $label)
        <li class="{{ $n === $current ? 'is-current' : ($n < $current ? 'is-done' : '') }}" @if($n === $current) aria-current="step" @endif>
            <span class="gx-step-dot">@if($n < $current)<i class="bi bi-check-lg" aria-hidden="true"></i>@else{{ $n }}@endif</span>{{ $label }}
        </li>
    @endforeach
</ol>
