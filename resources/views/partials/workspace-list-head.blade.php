{{-- Slim page header for the department Workspace file lists: one line with
     an icon, the title and a short note, instead of a tall hero card and a
     single "Uploaded Files" tab. Params: icon (bootstrap-icons name), title,
     note. --}}
<div class="ws-list-head d-flex align-items-center flex-wrap gap-2 py-2">
    <span class="ws-list-head-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
    <h1 class="ws-list-head-title mb-0">{{ $title }}</h1>
    <span class="ws-list-head-note">{{ $note }}</span>
</div>
<style>
    .ws-list-head-icon { width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: #E0F2FE; color: #006C9D; font-size: 14px; }
    .ws-list-head-title { font-size: 16px; font-weight: 800; letter-spacing: -.01em; color: #0B2B3C; }
    .ws-list-head-note { font-size: 12.5px; color: #64748b; }
</style>
