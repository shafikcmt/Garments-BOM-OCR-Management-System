@extends('layouts.app')

@section('title', 'Booking Format - ' . $bookingPo->po_no)

@php
    $revisionNo = max(0, (int) (($bookingData['revision_no'] ?? 0)));
@endphp

@section('styles')
@include('supply-chain.bookings.partials._po-module-theme')
<style>
    /* Page chrome only. NOTHING here reaches inside .booking-format-preview-box
       — the Humana Apparels sheet is the official paper format and is styled
       entirely by the preview partial. These rules stop at its edge.

       Everything visual comes from the module theme partial, so this screen and
       the list it was opened from are built from the same objects. */
    .booking-format-wrap {
        min-height: calc(100vh - 110px);
        background: linear-gradient(180deg, #FFFFFF 0%, var(--po-paper) 220px, var(--po-paper) 100%);
        /* The generated PO has no zoom control — it is read-only — so it takes
           the partial's 1.35 default and needs somewhere to scroll on a narrow
           laptop rather than clamping the sheet. */
        overflow-x: auto;
    }
    .booking-format-shell {
        /* Full width for the CHROME — header, action bar, email history — so
           this page fills the screen like the rest of the app. The printable
           sheet inside is a fixed 198mm and keeps centring itself via its own
           `margin: 0 auto`, so widening the shell gives the chrome room without
           stretching the document. */
        max-width: none;
        margin: 0 auto;
    }
    .booking-show-actionbar {
        background: var(--po-surface);
        border: 1px solid var(--po-line);
        border-radius: var(--po-r-surface);
        box-shadow: var(--po-shadow-sm);
        padding: 12px 16px;
    }
    .booking-show-actionbar .btn { font-weight: 700; border-radius: var(--po-r-control); }
</style>
@endsection

@section('content')
<div class="booking-format-wrap po-scope p-2 p-md-3">
    <div class="booking-format-shell">
        <div class="po-head po-rail po-rail-ok mb-3">
            <div class="d-flex align-items-center gap-3">
                <span class="po-head-icon"><i class="bi bi-file-earmark-check" aria-hidden="true"></i></span>
                <div>
                    <div class="po-micro">Supply Chain / Generated PO</div>
                    <h4 class="po-head-title">Booking Format</h4>
                </div>
            </div>
            {{-- The same three facts the old subtitle sentence carried, promoted
                 to pills so PO number, revision and read-only state are legible
                 at a glance instead of buried in a line of muted prose. --}}
            <div class="d-flex gap-2 flex-wrap">
                <span class="po-pill po-pill-blue"><i class="bi bi-upc-scan" aria-hidden="true"></i>{{ $bookingPo->po_no }}</span>
                @if($revisionNo > 0)
                    <span class="po-pill po-pill-warn"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>R-{{ $revisionNo }}</span>
                @endif
                <span class="po-pill"><i class="bi bi-lock" aria-hidden="true"></i>Read-only</span>
            </div>
        </div>

        {{-- Buttons unchanged: same routes, same labels, same outline styles. --}}
        <div class="booking-show-actionbar mb-3 d-flex gap-2 flex-wrap">
            <a href="{{ route('supply_chain.bookings.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back</a>
            <a href="{{ route('supply_chain.bookings.print', $bookingPo) }}" target="_blank" class="btn btn-outline-primary btn-sm"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</a>
            <a href="{{ route('supply_chain.bookings.download', $bookingPo) }}" target="_blank" class="btn btn-outline-success btn-sm"><i class="bi bi-filetype-pdf me-1" aria-hidden="true"></i>Download PDF</a>
            <a href="{{ route('supply_chain.bookings.download_excel', $bookingPo) }}" target="_blank" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Export Excel</a>
            {{-- Admin, or a Supply Chain user Admin authorized on this PO (Admin > PO Generate Control > Control). --}}
            @if($canRevisePo ?? false)
                {{-- Opens the PO in edit mode (attention, address, notes...), then Re-generate PO confirms it. --}}
                <button type="button" class="btn btn-warning btn-sm booking-show-regenerate-start" data-url="{{ route('supply_chain.bookings.regenerate_preview', $bookingPo) }}" title="Edit the PO if needed, then re-generate it as the next revision">
                    <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Re-generate PO
                </button>
            @endif
            <button type="button" class="btn btn-primary btn-sm ms-auto" data-bs-toggle="modal" data-bs-target="#bookingEmailModal" title="Email this PO Booking to the supplier as a PDF attachment"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Email to Supplier</button>
        </div>

        @if(session('success'))
            <div class="alert alert-success border-0 shadow-sm rounded-3 py-2">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger border-0 shadow-sm rounded-3 py-2">{{ session('error') }}</div>
        @endif

        @include('partials.email-history', [
            'emailLogs' => $emailLogs ?? collect(),
            'composeModalId' => 'bookingEmailModal',
            'composeEditorId' => 'bookingEmailBodyEditor',
            'composeInputId' => 'bookingEmailBodyInput',
            'attachmentName' => $bookingPo->po_no . '_booking_format.pdf',
        ])

        <div id="bookingShowAlert"></div>
        <div id="bookingShowPreviewContent">
            @include('supply-chain.bookings.partials.preview', [
                'bookingPo' => $bookingPo,
                'bookingData' => $bookingData,
                'previewMode' => false,
                'generateUrl' => null,
                'instructionOptions' => $instructionOptions ?? collect(),
                'deliveryDestinationOptions' => $deliveryDestinationOptions ?? collect(),
            ])
        </div>
    </div>
</div>

<div class="modal fade" id="bookingEmailModal" tabindex="-1" aria-labelledby="bookingEmailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:var(--gx-radius);overflow:hidden;">
            <form method="POST" action="{{ route('supply_chain.bookings.email', $bookingPo) }}"
                  style="display:flex;flex-direction:column;min-height:0;overflow:hidden;">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="bookingEmailModalLabel"><i class="bi bi-envelope me-1" aria-hidden="true"></i> Email PO Booking to Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="flex:1 1 auto;overflow-y:auto;min-height:0;">
                    <div class="alert alert-info border-0 small py-2">
                        <i class="bi bi-paperclip me-1" aria-hidden="true"></i> The PO Booking PDF (<strong>{{ $bookingPo->po_no }}</strong>) will be attached automatically.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">From</label>
                        <input type="email" name="from" class="form-control" maxlength="255"
                               value="{{ old('from', $emailDefaults['from']) }}"
                               placeholder="your@email.com">
                        <div class="form-text">Used as the Reply-To address. Pre-filled with your email; you can change it.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">To <span class="text-danger">*</span></label>
                        <input type="text" name="to" class="form-control" required value="{{ old('to', $emailDefaults['to']) }}"
                               placeholder="supplier@example.com, another@example.com">
                        <div class="form-text">Pre-filled with the supplier's email. Separate multiple recipients with commas.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Cc</label>
                        <input type="text" name="cc" class="form-control" value="{{ old('cc', $emailDefaults['cc']) }}"
                               placeholder="optional, comma separated">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Subject <span class="text-danger">*</span></label>
                        <input type="text" name="subject" class="form-control" maxlength="255" required
                               value="{{ old('subject', $emailDefaults['subject']) }}">
                    </div>

                    <div class="mb-1">
                        <label class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
                        <div class="btn-toolbar mb-2" role="toolbar" aria-label="Formatting">
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-light border" data-rt-cmd="bold"><i class="bi bi-type-bold me-1" aria-hidden="true"></i>Bold</button>
                                <button type="button" class="btn btn-light border" data-rt-cmd="italic"><i class="bi bi-type-italic me-1" aria-hidden="true"></i>Italic</button>
                                <button type="button" class="btn btn-light border" data-rt-cmd="underline"><i class="bi bi-type-underline me-1" aria-hidden="true"></i>Underline</button>
                                <button type="button" class="btn btn-light border" data-rt-cmd="insertUnorderedList"><i class="bi bi-list-ul me-1" aria-hidden="true"></i>List</button>
                            </div>
                        </div>
                        <div id="bookingEmailBodyEditor" class="form-control" contenteditable="true"
                             style="height:220px;max-height:40vh;overflow-y:auto;font-size:14px;line-height:1.6;">{!! old('body', $emailDefaults['body']) !!}</div>
                        <textarea name="body" id="bookingEmailBodyInput" class="d-none" required>{{ old('body', $emailDefaults['body']) }}</textarea>
                        <div class="form-text">Pre-filled from the admin template. Edit the text directly — formatting is kept in the email.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i> Send</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
@if($canRevisePo ?? false)
    @include('supply-chain.bookings.partials._ex-mill-autofill')
    @include('supply-chain.bookings.partials._po-revise-scripts')
@endif
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const editor = document.getElementById('bookingEmailBodyEditor');
        const input = document.getElementById('bookingEmailBodyInput');

        if (editor && input) {
            const sync = function () { input.value = editor.innerHTML.trim(); };
            editor.addEventListener('input', sync);
            sync();

            document.querySelectorAll('[data-rt-cmd]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    editor.focus();
                    document.execCommand(btn.dataset.rtCmd, false, null);
                    sync();
                });
            });

            const form = input.closest('form');
            if (form) {
                form.addEventListener('submit', sync);
                form.querySelectorAll('input[type="email"], input[type="text"]').forEach(function (field) {
                    field.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                        }
                    });
                });
            }
        }

        @if($errors->any() && old('to') !== null)
            const modalEl = document.getElementById('bookingEmailModal');
            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        @endif
    });
</script>
@endsection
