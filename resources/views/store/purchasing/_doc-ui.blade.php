{{-- Shared look for the Comparative Statement and Internal PO screens: a summary card
     (who / what / totals) with the approval steps under it, and one action bar. --}}
@once
<style>
    .po-hero { border: 1px solid #e2e8f0; border-radius: 1rem; background: #fff; overflow: hidden; margin-bottom: 1rem; }
    .po-hero-top { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 1.25rem; padding: 1.25rem 1.5rem; }
    .po-hero-supplier { flex: 1 1 260px; min-width: 0; }
    .po-hero-supplier .po-k { font-size: .7rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #64748b; }
    .po-hero-supplier .po-name { font-size: 1.25rem; font-weight: 700; color: #0f172a; line-height: 1.25; margin: .15rem 0 .3rem; }
    .po-tiles { display: flex; flex-wrap: wrap; gap: .75rem; }
    .po-tile { min-width: 120px; padding: .65rem .9rem; border: 1px solid #e2e8f0; border-radius: .75rem; background: #f8fafc; }
    .po-tile .po-k { font-size: .68rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #64748b; }
    .po-tile .po-v { font-size: 1.2rem; font-weight: 700; color: #0f172a; }
    .po-tile.accent { background: #eff6ff; border-color: #bfdbfe; } .po-tile.accent .po-v { color: #1d4ed8; }
    .po-steps { display: flex; flex-wrap: wrap; border-top: 1px solid #e2e8f0; background: #f8fafc; }
    .po-step { flex: 1 1 180px; display: flex; gap: .65rem; align-items: flex-start; padding: .85rem 1.25rem; position: relative; }
    .po-step + .po-step { border-left: 1px solid #e2e8f0; }
    .po-dot { flex: 0 0 auto; width: 1.7rem; height: 1.7rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: .85rem; font-weight: 700; background: #e2e8f0; color: #64748b; }
    .po-step.done .po-dot { background: #16a34a; color: #fff; }
    .po-step.current .po-dot { background: #f59e0b; color: #fff; box-shadow: 0 0 0 4px rgba(245, 158, 11, .2); }
    .po-step .po-s-label { font-weight: 700; font-size: .85rem; color: #0f172a; }
    .po-step.todo .po-s-label { color: #94a3b8; }
    .po-step .po-s-sub { font-size: .76rem; color: #64748b; }
    .po-step.current .po-s-sub { color: #b45309; font-weight: 600; }
    .po-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; padding: .75rem 1.25rem; border: 1px solid #e2e8f0; border-radius: 1rem; background: #fff; margin-bottom: 1rem; }
    .po-bar form { margin: 0; }
    .po-bar .po-note { flex: 1 1 280px; font-size: .84rem; color: #475569; }
    .po-bar-end { margin-left: auto; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    /* Cancel / Send back: a reason box that opens under the bar only when asked for. */
    .po-reason { flex: 1 1 100%; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding-top: .6rem; border-top: 1px dashed #e2e8f0; }
    .po-reason .form-control { flex: 1 1 260px; max-width: 520px; }
    .po-card-title { display: flex; align-items: center; gap: .5rem; font-size: .95rem; font-weight: 700; margin-bottom: .6rem; }
    .po-card-title .po-count { margin-left: auto; font-size: .78rem; font-weight: 500; color: #64748b; }
</style>
<script>
    // A button with data-reason-toggle="id" opens / closes that reason box and focuses it.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-reason-toggle]');
        if (!btn) return;
        var box = document.getElementById(btn.dataset.reasonToggle);
        if (!box) return;
        box.hidden = !box.hidden;
        btn.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
        if (!box.hidden) { var f = box.querySelector('input,textarea'); if (f) f.focus(); }
    });
</script>
@endonce
