@extends('layouts.app')

@section('title', 'Merchant Workspace')

@section('content')
@php
    $uploadHasErrors = $errors->hasAny(['file', 'buyer_id', 'season_code', 'target_file_id']);
@endphp

<div class="container-fluid merchant-workspace-page">
    <x-breadcrumb :items="[
        ['label' => 'Merchandising', 'url' => route('merchant.dashboard')],
        ['label' => 'Workspace'],
    ]" />

    <x-page-header data-aos="fade-down" icon="layout-text-window-reverse" eyebrow="Merchandising"
                   title="Merchant Workspace"
                   copy="Open and edit the buyer files already in the workspace, or upload a new one.">
        <x-slot:actions>
            <a href="{{ route('merchant.excel.sample') }}" class="btn btn-outline-secondary">
                <i class="bi bi-download me-1" aria-hidden="true"></i>Download Sample
            </a>
            @if($canUpload)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadExcelModal">
                    <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Upload Excel
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @unless($canUpload)
        {{-- Buyer-scoped user without the upload override. The upload form is
             not rendered at all; ExcelUploadRequest::authorize() is what
             actually refuses a hand-made POST. --}}
        <div class="alert alert-info py-2">
            <div class="fw-semibold"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Upload is not enabled for your account.</div>
            <div class="small">Your department admin can turn on BOM upload for you. You can still open and edit your buyer's files below.</div>
        </div>
    @endunless

    @include('partials.excel-files-table', ['files' => $files, 'uploadModalId' => $canUpload ? 'uploadExcelModal' : null])
</div>

@if($canUpload)
<style>
    #uploadExcelModal { font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
    #uploadExcelModal .modal-dialog { max-width: 520px; }
    #uploadExcelModal .modal-content { border-radius: 20px; }
    #uploadExcelModal .modal-header { padding: 24px 28px 8px; align-items: flex-start; }
    #uploadExcelModal .modal-body { padding: 8px 28px 24px; }
    #uploadExcelModal .modal-title { font-family: inherit; font-size: 20px; font-weight: 700; letter-spacing: -.01em; color: #0f172a; }
    #uploadExcelModal .gx-modal-sub { font-size: 13px; color: #64748b; line-height: 1.5; max-width: 380px; }
    #uploadExcelModal .gx-modal-steps { display: flex; flex-wrap: wrap; gap: 6px 18px; padding: 0; margin: 0 0 20px; list-style: none; font-size: 13px; color: #94a3b8; font-weight: 500; }
    #uploadExcelModal .gx-modal-steps li { display: inline-flex; align-items: center; gap: 8px; }
    #uploadExcelModal .gx-modal-steps .n { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 50%; background: #e2e8f0; color: #64748b; font-size: 12px; font-weight: 700; }
    #uploadExcelModal .gx-modal-steps .on { color: #0f172a; font-weight: 600; }
    #uploadExcelModal .gx-modal-steps .on .n { background: #2563eb; color: #fff; }
</style>
<div class="modal fade" id="uploadExcelModal" tabindex="-1" aria-labelledby="uploadExcelModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0">
                <div>
                    <h5 class="modal-title mb-1" id="uploadExcelModalTitle">Upload buyer Excel</h5>
                    <div class="gx-modal-sub">Any layout works. You match the columns once and the system remembers them for this buyer.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <ol class="gx-modal-steps">
                    <li class="on"><span class="n">1</span>Choose file</li>
                    <li><span class="n">2</span>Match columns</li>
                    <li><span class="n">3</span>Preview and import</li>
                </ol>

                @if($importBuyers->isEmpty())
                    <p class="text-muted mb-0">No buyer is available to you. Ask admin to assign a buyer.</p>
                @else
                    @include('merchant.import._choose-form', [
                        'buyers' => $importBuyers,
                        'seasons' => $importSeasons,
                        'existingFiles' => $existingFiles,
                        'preselect' => null,
                        'compact' => true,
                    ])
                @endif
            </div>
        </div>
    </div>
</div>

@if($uploadHasErrors)
    <script>
        // A refused upload comes back to this page: reopen the window so the message is seen.
        document.addEventListener('DOMContentLoaded', function () {
            var el = document.getElementById('uploadExcelModal');
            if (el && window.bootstrap) { window.bootstrap.Modal.getOrCreateInstance(el).show(); }
        });
    </script>
@endif
@endif
@endsection
