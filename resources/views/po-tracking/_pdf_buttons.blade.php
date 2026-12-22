{{-- Open, download and print one PO PDF. $file; $find (optional): the PO number to open it at. --}}
<div class="btn-group" role="group" aria-label="PDF of this PO">
<a href="{{ route('po_tracking.files.open', ['file' => $file] + (($find ?? '') !== '' ? ['find' => $find] : [])) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>
<a href="{{ route('po_tracking.files.open', ['file' => $file, 'download' => 1]) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1" aria-hidden="true"></i>Download</a>
<button type="button" data-print-pdf="{{ route('po_tracking.files.open', $file) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</button>
</div>
@once
    <script>
        // Print the PDF itself, not the page: load it in a hidden frame and open the print window.
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-print-pdf]');
            if (!button) return;
            document.getElementById('pdfPrintFrame')?.remove();
            const frame = document.createElement('iframe');
            frame.id = 'pdfPrintFrame';
            frame.title = 'PDF to print';
            frame.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
            button.disabled = true;
            frame.addEventListener('load', () => {
                button.disabled = false;
                try {
                    frame.contentWindow.focus();
                    frame.contentWindow.print();
                } catch (error) {
                    // A browser that shows PDFs in its own viewer may refuse: print from the opened file instead.
                    window.open(button.dataset.printPdf, '_blank', 'noopener');
                }
            });
            frame.src = button.dataset.printPdf;
            document.body.append(frame);
        });
    </script>
@endonce
