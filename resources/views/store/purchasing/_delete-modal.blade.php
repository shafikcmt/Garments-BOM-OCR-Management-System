{{--
    Admin-only "Delete" with a confirm dialog, for a Comparative Statement or an
    Internal PO made while testing. Delete is permanent, unlike Cancel, which
    keeps the document on record.

    Expects: $id (modal id), $action (DELETE route), $title, $what (one line saying
    what goes), and an optional $button ('row' = small button in a list row).
--}}
<button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#{{ $id }}">
    <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
</button>
<div class="modal fade text-start" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Label" aria-hidden="true" data-body-modal>
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ $action }}" class="modal-content">
            @csrf
            @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $id }}Label">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">{{ $what }}</p>
                <p class="mb-0 text-danger small fw-semibold">This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
            </div>
        </form>
    </div>
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-body-modal]').forEach(function (modal) {
                document.body.appendChild(modal);
            });
        });
    </script>
@endonce
