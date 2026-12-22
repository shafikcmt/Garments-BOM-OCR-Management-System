<?php

return [
    /*
     * The program that reads the text of an uploaded PO PDF (package
     * poppler-utils). Without it everything works, but the search finds a PDF
     * by its file name only. After installing it run: php artisan po-tracking:read-text
     */
    'pdftotext' => env('PO_TRACKING_PDFTOTEXT', 'pdftotext'),
];
