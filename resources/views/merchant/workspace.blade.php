@extends('layouts.app')

@section('title', 'Merchant Workspace')

@section('content')
@php
    $uploadHasErrors = $errors->has('file') || $errors->has('buyer_id');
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

    @include('partials.excel-files-table', ['files' => $files])
</div>

@if($canUpload)
<div class="modal fade" id="uploadExcelModal" tabindex="-1" aria-labelledby="uploadExcelModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="uploadExcelModalTitle">Upload Excel File</h5>
                    <div class="text-muted small">Works with any buyer's Excel. Formula fields are calculated automatically.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                @error('file')
                    <div class="alert alert-danger py-2 small">{{ $message }}</div>
                @enderror
                @error('buyer_id')
                    <div class="alert alert-danger py-2 small">{{ $message }}</div>
                @enderror

                {{-- The one way to upload: Import Buyer Excel (choose file, match
                     columns, preview). The older sample-format upload is kept,
                     folded away, until the new path has been used for a while. --}}
                <div class="rounded-3 border p-3 p-md-4 mb-3" style="background: var(--bs-primary-bg-subtle, #eef4ff);">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <div class="fw-semibold fs-6"><i class="bi bi-magic me-1" aria-hidden="true"></i>Import Buyer Excel <span class="badge text-bg-primary ms-1">Recommended</span></div>
                            <div class="text-muted small mt-1">Any layout. The system remembers how you matched the columns for the next file of the same buyer.</div>
                        </div>
                        <a href="{{ route('merchant.import.index') }}" class="btn btn-primary">
                            <i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Start Import
                        </a>
                    </div>
                    <ol class="d-flex flex-wrap gap-2 list-unstyled small mb-0 mt-3">
                        <li class="badge text-bg-light border fw-normal">1. Choose buyer, season and file</li>
                        <li class="badge text-bg-light border fw-normal">2. Match columns</li>
                        <li class="badge text-bg-light border fw-normal">3. Check preview and import</li>
                    </ol>
                </div>

                <details class="gx-quick-upload rounded-3 border p-3" {{ $uploadHasErrors ? 'open' : '' }}>
                    <summary class="fw-semibold" style="cursor:pointer;">
                        Quick upload <span class="text-muted fw-normal small">(only for files in the sample format)</span>
                    </summary>
                    <div class="mt-3">
                    {{-- The limit shown is the real PHP ceiling, so the number
                         cannot drift away from what the server will accept. --}}
                    <x-file-upload
                        :action="route('merchant.excel.store')"
                        name="file"
                        accept=".xlsx,.xls,.csv"
                        :max-mb="(int) min(
                            (int) filter_var(ini_get('upload_max_filesize'), FILTER_SANITIZE_NUMBER_INT),
                            (int) filter_var(ini_get('post_max_size'), FILTER_SANITIZE_NUMBER_INT)
                        )"
                        hint="Excel or CSV — merchant input headers only">
                        <div class="gx-upload-fields">
                            {{-- Tags the file with a buyer from the master list. The
                                 free-text "Buyer Name" column inside the sheet is
                                 untouched; this is the file-level assignment the
                                 workspace list and its buyer filter read. --}}
                            @if($scopedBuyer)
                                {{-- Scoped to one buyer, so there is nothing to choose:
                                     ExcelUploadRequest fills the field in from this
                                     user's own assignment. --}}
                                <div>
                                    <label class="form-label d-block mb-1">Buyer</label>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                        <i class="bi bi-tag-fill me-1" aria-hidden="true"></i>{{ $scopedBuyer->buyer_name }}
                                    </span>
                                    <div class="form-text">Tagged to your assigned buyer automatically.</div>
                                </div>
                            @elseif($scopedBuyers->isNotEmpty())
                                {{-- Several buyers, so the file has to say which one.
                                     No pre-selection: picking one for them is how a
                                     file ends up tagged to a buyer nobody chose.
                                     The request refuses any buyer outside this same
                                     set, so the narrowed list is a convenience only. --}}
                                <div>
                                    <label class="form-label" for="merchantUploadBuyer">Buyer <span class="text-danger">*</span></label>
                                    <select name="buyer_id" id="merchantUploadBuyer"
                                            class="form-select @error('buyer_id') is-invalid @enderror" required>
                                        <option value="">Select buyer</option>
                                        @foreach($scopedBuyers as $buyer)
                                            <option value="{{ $buyer->id }}" {{ (int) old('buyer_id') === (int) $buyer->id ? 'selected' : '' }}>
                                                {{ $buyer->buyer_name }}{{ $buyer->buyer_code ? ' (' . $buyer->buyer_code . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('buyer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">You are assigned to {{ $scopedBuyers->count() }} buyers. Choose the one this file is for.</div>
                                </div>
                            @else
                                <div>
                                    <label class="form-label" for="merchantUploadBuyer">Buyer <span class="text-danger">*</span></label>
                                    <select name="buyer_id" id="merchantUploadBuyer"
                                            class="form-select @error('buyer_id') is-invalid @enderror" required>
                                        <option value="">Select buyer</option>
                                        @foreach($buyers as $buyer)
                                            <option value="{{ $buyer->id }}" {{ (int) old('buyer_id') === (int) $buyer->id ? 'selected' : '' }}>
                                                {{ $buyer->buyer_name }}{{ $buyer->buyer_code ? ' (' . $buyer->buyer_code . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if($buyers->isEmpty())
                                        <div class="form-text text-danger">No active buyer found. Please ask admin to add a buyer first.</div>
                                    @endif
                                </div>
                            @endif

                            <div>
                                <label class="form-label" for="merchantUploadRemarks">Remarks <span class="text-muted small fw-normal">(optional)</span></label>
                                <input type="text" name="remarks" id="merchantUploadRemarks" class="form-control"
                                       placeholder="Anything worth noting about this file" value="{{ old('remarks') }}">
                                <div class="form-text">Formula fields are calculated automatically after upload.</div>
                            </div>
                        </div>
                    </x-file-upload>
                    </div>
                </details>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

@if($uploadHasErrors)
    <script>
        // A failed quick upload comes back to this page: reopen the modal so the message is seen.
        document.addEventListener('DOMContentLoaded', function () {
            var el = document.getElementById('uploadExcelModal');
            if (el && window.bootstrap) { window.bootstrap.Modal.getOrCreateInstance(el).show(); }
        });
    </script>
@endif
@endif

@include('merchant.partials.upload-loading')
@endsection
