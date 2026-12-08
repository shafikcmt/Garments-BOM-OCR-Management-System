@if($errors->any())
    <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert" id="formErrors" tabindex="-1">
        <i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i>
        <div>
            <strong>The user was not saved. Please fix the following:</strong>
            <ul class="mb-0 mt-1">
                @foreach($errors->unique() as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        </div>
    </div>
    <script>document.addEventListener('DOMContentLoaded', function () { var e = document.getElementById('formErrors'); if (e) { e.scrollIntoView({ block: 'center' }); e.focus({ preventScroll: true }); } });</script>
@endif
