{{-- What a PDF says beside what the PO says. $differences: list of field, po, pdf. --}}
@foreach($differences as $d)<div class="small">{{ $d['field'] }}: PO <b>{{ $d['po'] }}</b>, PDF <b>{{ $d['pdf'] }}</b></div>@endforeach
