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
<div class="modal fade" id="uploadExcelModal" tabindex="-1" aria-labelledby="uploadExcelModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-1" id="uploadExcelModalTitle">Upload buyer Excel</h5>
                    <div class="text-muted small">Any layout works. You match the columns once and the system remembers them for this buyer.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <ol class="list-unstyled d-flex flex-wrap gap-3 small text-muted mb-3">
                    <li><span class="badge rounded-pill text-bg-primary me-1">1</span><strong class="text-body">Choose file</strong></li>
                    <li><span class="badge rounded-pill text-bg-secondary me-1">2</span>Match columns</li>
                    <li><span class="badge rounded-pill text-bg-secondary me-1">3</span>Preview and import</li>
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
