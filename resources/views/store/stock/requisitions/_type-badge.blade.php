{{-- Monthly / Individual badge, on a department's sheet and on one the Store raised directly. A merged Final sheet is neither. --}}
@php($kind = $r->kind())
@if($kind !== null)
    <span class="badge ms-1 {{ $kind === \App\Models\PurchaseRequisition::TYPE_INDIVIDUAL ? 'bg-primary-subtle text-primary' : 'bg-secondary-subtle text-secondary-emphasis' }}">{{ \App\Models\PurchaseRequisition::typeLabels()[$kind] }}</span>
@endif
