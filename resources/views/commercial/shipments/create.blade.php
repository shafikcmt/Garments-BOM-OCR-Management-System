@extends('layouts.app')

@section('title', 'New Inbound Shipment')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'Commercial', 'url' => route('commercial.shipments.index')], ['label' => 'Inbound Shipments', 'url' => route('commercial.shipments.index')], ['label' => 'New']]" />
    <x-page-header icon="truck" eyebrow="Commercial" title="New Inbound Shipment" copy="One BL / AWB of imported material. Add the POs it carries on the next page." />
    <x-flash />
    @if($errors->any())<div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ route('commercial.shipments.store') }}">
        @csrf
        <x-card class="mb-3" body-class="p-3">
            @include('commercial.shipments._fields', ['shipment' => $shipment, 'canEdit' => true, 'chooseBuyer' => true])
        </x-card>
        <button class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Shipment</button>
        <a href="{{ route('commercial.shipments.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
</div>
@endsection
