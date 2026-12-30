# Handoff: Production Reports module (and project state)

Written 20 Dec 2026 so a new Claude account or session can continue without the old chat history.
Read `CLAUDE.md` first (project rules). This file only adds what the old sessions decided.

## How the owner works
- Writes in Bangla-English. Reply in simple Bangla-English; application UI text stays professional English.
- "push same" / "merge and push same" = explicit go-ahead to push to `master`. Pushing to `master` deploys live (runs `migrate --force`). Never push without it.
- Every user-visible change must also update `docs/17_USER_MANUAL.md` (simple English, step by step).
- No icon-only buttons. Use `whereLike()` for text search and no MySQL-only SQL (live is PostgreSQL, tests are SQLite, local is MySQL).
- Never read or print `.env` or any secret.

## What the Production Reports module is
Replaces 4 Excel reports with screens, plus an automatic management mail modelled on `Daily_Production_Summary_13.pdf`.
Sources: Line Plan, DPR (daily production report workbook), DHU (daily sewing quality), Style Wise Shipment Plan.
Code: `routes/production-reports.php`, `app/Http/Controllers/Production/*`, `app/Services/Production*`, `app/Models/Production*`, `resources/views/production-reports/*`, tests in `tests/Feature/ProductionReportsTest.php`.

Screens (sidebar group "Production Reports"): Overview, Sewing, DHU Quality, Shipment Plan, Day Details, Line Plan, Daily Entry (DPR), Upload Excel, Report Settings.
- Overview (`production_reports.index`): PDF-style summary cards (Cutting, Sewing, Finishing, Shipped, efficiency, zero-output days, style changes, DHU, three floors, shipment vs production, charts, needs-attention list). Service: `ProductionOverviewService`.
- Sewing (`production_reports.production`): detailed sewing dashboard, view `production-reports/index.blade.php`.
- Day Details (`production_reports.days`): every day of the month; `?date=` opens floor and line tables for that day.
- Common filter (`_filters.blade.php`): Month, Up to date, Floor. Used on Overview, Sewing, DHU and Day Details. Shipment has Month only (shipment data has no floor).
- Status colours (same as the PDF): On track 95% or more, Watch 85 to 95%, Behind under 85%. DHU target 5%.
- Floors (`app/Support/ProductionFloors.php`): 8th = lines 1 to 6, 9th = 7 to 17, 6th = 18 to 24. This was an assumption; confirm with the owner.
- Upload: Excel preview then import. The DPR workbook also holds the "Build up plan Vs. actual" sheets (Cutting, Sewing, Finishing) and a "Total" row per day sheet; these fill `production_buildup_days` and `production_dpr_day_totals`. Cutting and Finishing stay empty until the DPR file is uploaded again after the 20 Dec 2026 deploy.
- Definitions verified against the PDF: planned-zero = output 0 while the Line Plan had pieces for that line and day; plan efficiency = weighted by allocated hours of each sheet's Total row; to sew / to pack = per style max(0, order minus output or packed).

## Per-user entry points (added 20 Dec 2026)
- Admin > Users form has a "Production Data Entry" box (switches in `App\Support\PortalAccess`, group key): Line Plan, DPR, DHU, Shipment entry, and View Production Dashboards. Entry people do not get the Overview unless that last switch is on.
- Upload is per file type: `ProductionReportUpload::allowedTypes()` = all types for `production_reports.upload.create`, else one type per `*.create` entry permission. Route gate `production_reports.upload.any` (defined in AppServiceProvider, not a stored permission).
- No approval step needed: submitted DPR/DHU rows count at once (scope `counted()` in `Models\Concerns\CountsInProductionReports`). Approve stays as an optional admin lock.
- Missing data alert: `App\Services\ProductionDataGaps` + `production-reports/_gaps.blade.php` (included from `_nav`). Working day = Line Plan day with pieces; last 30 days up to yesterday.

## Machine Efficiency (added 27 Dec 2026)
- Fifth Excel type `machine` (Machine shift Efficiency report, month sheet like "Dec-26"), table `production_machine_entries`, permissions `production_reports.machine.view` / `.create`, user switch `production_machine`. A new upload replaces every date in the file.
- `ProductionMachineService` holds the numbers. The figure leaves out zero-output lines. Target 35% is `ProductionMachineService::TARGET`. The Remarks cell is the zero-output reason, whatever text the factory uses.
- `ProductionHeadlines` writes the at-a-glance boxes and the sentence above each chart. `App\Support\ProductionCharts` draws every chart as SVG for the pages and the PDF. The mail body uses table-cell charts, because mail programs block pictures.
- Since 30 Dec 2026 the owner wants one efficiency only, from this Excel, in every card and table. The DPR efficiency is still imported (`production_dpr_day_totals`) but not shown. The report starts with whole-factory month figures, not the single day.
- The PDF has its own view `emails/production-report-pdf.blade.php` (A4 landscape, 4 pages, tables only because DomPDF has no flex).

## Mail
- Report Settings screen: To / Cc / Bcc, bulk add, active toggle, send time. Permission `production_reports.mail.manage`. Table `production_mail_recipients`. The same screen holds the PM / Head of each line range (table `production_responsibles`), shown in the Overview, mail, PDF and Excel.
- Scheduler: `production:send-daily-summary --scheduled` runs every minute from `routes/console.php`; the server must run `php artisan schedule:run` every minute.
- Admin, Settings, Mail (SMTP) screen (`/admin/mail-settings`): host, port, security, username, password (encrypted in `app_settings`), from address, test mail. Saved settings override the server mail driver at boot (`App\Support\MailSettings`).
- If the server mail driver is `log` or `array`, sending no longer reports success; it shows an error and a warning banner. Live was found to be on `log` on 20 Dec 2026; the owner must enter the real SMTP details on the Mail (SMTP) screen and send a test mail. This was not yet confirmed working.

## Git state at handoff
`master` = `cb1525f` (all pushed). Other sessions in this repo also work on Requisition, PO and Supply Chain (for example "Internal PO edit after approval"); those are separate from Production Reports.

## Open items
1. Owner to enter SMTP details and confirm the summary mail arrives.
2. Re-upload the DPR workbook on live to load Cutting, Finishing and day efficiency totals.
3. Confirm the floor line ranges.
4. Shipment page could get the same Up-to-date filter and compare numbers.
5. Local checking recipe: temp SQLite DB, an app key given as an environment variable (not `.env`), `php artisan serve`, then a headless browser. Tests: `vendor/bin/pest --filter=ProductionReportsTest` (16 tests; each shows a harmless warning that existed before).
