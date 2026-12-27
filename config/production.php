<?php

return [
    /*
     * Typing production data in by hand: Daily Entry (DPR), Daily DHU Entry, and
     * the add-a-row forms on Line Plan and Shipment. Off since December 2026: the
     * data comes only from Excel uploads. Set PRODUCTION_MANUAL_ENTRY=true to bring
     * the screens back. Rows typed in before are kept and still count.
     */
    'manual_entry' => (bool) env('PRODUCTION_MANUAL_ENTRY', false),
];
