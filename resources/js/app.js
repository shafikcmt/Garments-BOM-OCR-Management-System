import './bootstrap';

import { initCountUp } from './modules/count-up';
import { initFileUpload } from './modules/file-upload';
import { initFileTable } from './modules/file-table';
import { initUserTable } from './modules/user-table';
import { initSubmitButtons } from './modules/submit-button';
import { initBulkIssueTable } from './modules/bulk-issue-table';
import { initStockLedgerTable } from './modules/stock-ledger-table';
import { initStockListTable } from './modules/stock-list-table';
import { initSheetRangeSelect } from './modules/sheet-range-select';
import { initBackButton } from './modules/back-button';
import { initFitFields } from './modules/fit-fields';
import { initDateFormat } from './date-format';

import Alpine from 'alpinejs';
import AOS from 'aos';
import 'aos/dist/aos.css';
import { registerBulkIssueWizard } from './modules/bulk-issue-wizard';

window.Alpine = Alpine;

// Components must be registered before start() or their x-data never resolves.
registerBulkIssueWizard(Alpine);

Alpine.start();

// Scroll-reveal animations for elements carrying data-aos attributes (skipped
// when the user prefers reduced motion).
AOS.init({
    disable: () => window.matchMedia('(prefers-reduced-motion: reduce)').matches,
});


// Dashboard figures count up when scrolled into view (no-op when the user
// prefers reduced motion).
document.addEventListener('DOMContentLoaded', initDateFormat);
document.addEventListener('DOMContentLoaded', initCountUp);

// Form rows fill their width: one line when the fields fit, balanced lines when not.
document.addEventListener('DOMContentLoaded', initFitFields);

// Back button in the top bar, the same on every page.
initBackButton();

// Upgrades the plain upload form to drag-and-drop with real byte progress.
document.addEventListener('DOMContentLoaded', initFileUpload);

// Workspace file list: search, filter, sort, select, export.
document.addEventListener('DOMContentLoaded', initFileTable);
document.addEventListener('DOMContentLoaded', initUserTable);
document.addEventListener('DOMContentLoaded', initSubmitButtons);

// Bulk Issue history: server-driven tabs/search/sort, bulk actions, slide-in.
document.addEventListener('DOMContentLoaded', initBulkIssueTable);

// Stock Report: live search, filters and paging without a page reload.
document.addEventListener('DOMContentLoaded', initStockLedgerTable);

// General Store list screens: live search and filtering, no page reload.
document.addEventListener('DOMContentLoaded', initStockListTable);

// Workspace sheet: drag or shift-click a rectangle of cells and copy it out.
// Selection and copy only — it never writes a cell.
document.addEventListener('DOMContentLoaded', initSheetRangeSelect);
