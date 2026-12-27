{{-- Buttons that show only the table rows of one status. $groups: tone => label, $counts: tone => rows, $total, $all: label of the first button. Put it inside a [data-dy-panel]. --}}
<div class="dy-seg" role="group" aria-label="Show rows by status">
    <button type="button" data-dy-show="" aria-pressed="true">{{ $all }} <b>{{ $total }}</b></button>
    @foreach($groups as $k => $label)<button type="button" data-dy-show="{{ $k }}" aria-pressed="false" class="mx-tone {{ $k }}"><i></i>{{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></button>@endforeach
</div>
