@extends('layouts.app')

@section('title', 'Commercial Workspace')

@section('content')
<div class="container-fluid">
    @if(session('success'))
        <div class="alert alert-success rounded-4 border-0 shadow-sm">{{ session('success') }}</div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning rounded-4 border-0 shadow-sm">{{ session('warning') }}</div>
    @endif

    <x-breadcrumb :items="[
        ['label' => 'Commercial', 'url' => route('commercial.dashboard')],
        ['label' => 'Workspace'],
    ]" />

    @include('partials.workspace-list-head', ['icon' => 'briefcase', 'title' => 'Commercial Workspace', 'note' => 'Open uploaded files and update commercial related fields.'])

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            @include('partials.excel-files-table', ['files' => $files])
        </div>
    </div>
</div>
@endsection
