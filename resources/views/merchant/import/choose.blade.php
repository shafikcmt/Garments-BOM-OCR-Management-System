@extends('layouts.app')

@section('title', 'Import Buyer Excel')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Merchandising', 'url' => route('merchant.dashboard')],
        ['label' => 'Workspace', 'url' => route('merchant.workspace')],
        ['label' => 'Import Buyer Excel'],
    ]" />

    <x-page-header data-aos="fade-down" icon="magic" eyebrow="Merchandising"
                   title="Import Buyer Excel"
                   copy="Any layout. Match the columns once and the system remembers them for this buyer.">
        <x-slot:actions>
            <a href="{{ route('merchant.excel.sample') }}" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
                <i class="bi bi-download" aria-hidden="true"></i>Download Sample
            </a>
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('merchant.import._steps', ['current' => 1])

    <x-card title="Choose buyer, season and file">
        @if($buyers->isEmpty())
            <p class="text-muted mb-0">No buyer is available to you. Ask admin to assign a buyer.</p>
        @else
            <div class="mx-auto" style="max-width: 640px;">
                @include('merchant.import._choose-form', ['compact' => true, 'cancelUrl' => route('merchant.workspace')])
            </div>
        @endif
    </x-card>
</div>
@endsection
