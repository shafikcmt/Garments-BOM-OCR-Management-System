# ERP Implementation Guide — How to Grow This System into the Full Garments ERP

> Working guide for Claude and the owner. `09_FUTURE_ERP_ROADMAP.md` is the
> target (what a full garments ERP holds). This file is the route: where the
> system stands today, what must be built first, the agreed order, and the
> decisions still open. Read both before starting any new module, and use
> this file to guide the owner — suggest the next step, ask the open
> questions, and push back when a request would build on the wrong base.
>
> Written 2026-10-07 from a gap analysis of the codebase against the spec;
> §10 (Merchandising & OCR plan) added 2026-10-25; §2 refreshed and §11
> (department-wise Order / OCR plan) added 2026-10-26.
> Update it when a phase ships or a decision is taken.
> The 19-module spec comparison (2026-11-09) is in `19_FULL_ERP_SPEC_GAP_ANALYSIS.md`.

## 1. Owner's intent

The owner wants this software to become the full garments ERP in
`09_FUTURE_ERP_ROADMAP.md`, module by module, without breaking the live
workflow. Small controlled releases; every push to `master` is a live deploy
(see CLAUDE.md › Deployment).

## 2. Where the system stands (gap analysis 2026-10-07, refreshed 2026-10-26)

| # | Spec module | Status | What exists today |
|---|---|---|---|
| 1 | Merchandising | Good part | Buyer → Season → Mother/Child Style library; Import Buyer Excel wizard with per-buyer profiles; Create BOM on screen, copy BOM, material library; BOM approval; Style Status (buyer / season / style); Merchandising dashboard. `order_lines` / `bom_items` exist but are **filled from the workspace** (one-way sync); the workspace is still the source of truth. No size breakdown |
| 2 | Sample | None | — |
| 3 | Costing | Partial | Style Budget; Pre-costing (cost heads, Buyer / In-house, revisions, margin). No costing approval, no BOM-vs-costing, no post-costing |
| 4 | TnA | Minimal | Follow-up tasks, to-do list, daily reminders, late / due-soon material lights. No templates or automatic tasks |
| 5 | Procurement | Good part | Booking PO, PO generate control, Payment Request (PRA) multi-approval, General Stock Purchase Requisition (stage engine + month-wise merge) |
| 6 | Store & Inventory | Strongest | General Stock (Item Master, SKU, Receiving, Issue, Ledger, reports) and Buyer/Style stock (Receiving, Bulk Issue, Closing, Liability/Dead). Missing: lot/shade/roll, rack/bin, QC gate, FIFO/avg costing |
| 7–10 | Planning, IE, QA/QC, Subcontract | None | — |
| 11 | Commercial (L/C) | Minimal | Commercial workspace and reports; no structured Master/BTB L/C |
| 12 | Shipping | None | — |
| 13 | Accounting | Minimal | Accounts workspace, payment approvals; no GL/AP/AR |
| 14 | HR & Payroll | None | Thin `employees` table (Employee ID login) — seed of PIMS, extend it, never duplicate it |
| 15–16 | Fixed Assets, Maintenance | None | — |
| 17 | CRM / Buyer | Partial | Buyer master, buyer assignment |
| 18 | Reporting / BI | Partial | Role-wise dashboards, Merchandising dashboard (Chart.js), Style Status, store/merchant/commercial reports. OCR summary sheets (Contract / Material / Payment / Clearance) not generated yet |
| 19 | System Admin | Strong | Users, roles, permissions, departments, approval settings, email templates, alerts, activity log |

## 3. The foundation problem — read this first

The system's core is an **Excel workspace**: a BOM is uploaded as Excel and
lives as `excel_files` / `excel_rows` / `excel_cells`. Almost every spec
module (Auto BOM, BOM-based PO, BOM-based issue, costing, planning,
shipping) assumes structured **Buyer → Style → Order/PO → Color/Size →
BOM line** tables.

Therefore the first ERP build is an **Order & BOM Core**, with the Excel
upload kept as an import path into it (merchandisers keep their habit).
Do not build Costing, Planning, TnA or Shipping on top of Excel rows — steer
the owner back to the core if a request would do that.

A **Material Item Master** (fabric, trims) is needed alongside it; Buyer/Style
stock currently has no item master at all.

## 4. Build vs integrate

- **Build here** (garments-specific, poorly served by off-the-shelf tools):
  Merchandising, BOM, Procurement, Store, Commercial, Shipping, TnA,
  Production tracking, QC, Maintenance.
- **Prefer integrating a ready product**: HR & Payroll (Bangladesh labour
  law, tax, attendance devices) and full Financial Accounting (GL, VAT,
  audit). This system feeds them (export / auto journal), it does not
  re-implement them. Confirm with the owner before starting either.

## 5. Agreed phase order

**Phase 1 — Foundation**
1. Order & BOM Core: Style / Order / PO master, color-size breakdown,
   structured BOM; Excel upload imports into it. Detailed as steps O1–O6
   in §10 (Merchandising & OCR plan).
2. Material Item Master + codification (see §6).
3. Procurement link: BOM line → material requisition → Booking PO.
4. Store upgrade: BOM-based receive/issue for Buyer stock, lot/shade/roll,
   rack/bin; General Stock attribute-based SKU (Needle / Spare Part pilot).

**Phase 2 — Control & visibility**
5. TnA (task templates, traffic light, overdue email — reuse notifications).
6. Costing: pre-costing → BOM costing → post-shipment actual (extends Style Budget).
7. Commercial: Master L/C, BTB L/C, limit monitoring, export docs, realization.
8. Shipping: packing list, commercial invoice, color/size export invoice.

**Phase 3 — Production**
9. Production tracking (cutting / sewing / finishing / packing output, WIP).
10. QC: incoming material QC (store QC gate), inline / end-line / final AQL.
11. Planning board and IE (SAM, line balancing) — largest, last in phase.
12. Subcontract (wash / print / embroidery job out-in).

**Phase 4 — Support**
13. Maintenance + Fixed Assets, linked to General Stock spare parts.
14. Sample Management.
15. HR/Payroll and Accounting integrations.

**Phase 5 — Intelligence**
16. Management BI: OTD %, order profitability, stock aging, L/C exposure.

## 6. Item codification (DATATEX reference, received 2026-10-07)

The owner shared five DATATEX "Finalized Confirmation Item Codification"
workbooks (from another group's ERP — Indonesian descriptions, "Eratex"/"UGG"
sheets). Structure: 3-letter Item Type + sub-code segments (each a coded
master list, ~5 chars) + auto sequence + technical specs + Basic/Purchase UOM.

| File | Item Type | Belongs to |
|---|---|---|
| Spare Part | `SPR` — Part, Brand, Machine Category, Machine Type, Grade, Seq | General Stock |
| Needle | `NDL` — Type, Brand, Specialization, Seq, Point, Size | General Stock |
| Asset | `NFA` / `AST` / `NCM` — Group, Area, Product Group, Brand, Type, Seq | General Stock / asset register |
| Chemical & Dyes | `CHE` / `PCM` — Group, Function, Product, Type, Seq | General Stock |
| Production Material | `FAB`, `INS`, `TRM` — fabric/trim attributes, Buyer ID# | Buyer/Style material stock |

Decision so far: do **not** copy DATATEX wholesale (codes too long, huge
masters). Adopt the idea: 3-letter item type, attribute masters per category,
dependent dropdowns, duplicate-item warning, short SKU plus structured
attributes. Existing SKUs (`StockItemSku`, default `{CAT:2}-{NAME:3}-{SEQ:4}`)
never change; a new format applies to new items only. Pilot on Needle, then
Spare Part. Production Material waits for the Phase 1 Material Item Master.

## 7. Business rules already settled (do not re-litigate)

- **Purchase Requisition (General Stock):** department sheet = Prepared →
  Section/Department Head → Received by Store (any Store user). The Store
  merges ONE month's received sheets into a final sheet; the merging Store
  user is "Prepared by"; final = Store Head → Finance & Commercial
  → Operation Head (final approval). HR Audit is in no chain (owner,
  2026-11-02). Approvers are maintained in Admin > Requisition Signatures.
  **Two kinds** (`requisition_type`): *monthly* (merged as above) and
  *individual* (a one-off: head → Received by Store → Finance & Commercial →
  Operation Head, never merged; its own "Individual Requisition" boxes; stock
  figures visible to all who open it). The same items repeat monthly, so reports are
  month-based and merged demand counts once in its own month.
- Stock figures (in hand, safety, consumption, last purchase) are visible to
  Store, Admin and Management only — except on an Individual requisition,
  where everyone who can open it sees them.
- Store users do not raise department sheets on a section's behalf (owner
  declined this, 2026-10-07).
- Reusable primitives to build on: Department / Section / Head hierarchy,
  `RequisitionReviewChain`, the stage engine (`RequisitionWorkflow`),
  `AppNotification`, activity log, PDF/Excel export pattern.

## 8. Open questions to ask the owner before Phase 1

1. Is the factory cut-and-sew only, or also knitting / dyeing / washing?
   (Decides Production, Subcontract, Chemical scope.)
2. Does the BOM always arrive in the buyer's Excel format, and does the
   format differ by buyer? (Decides the import design.)
3. Which software runs HR/Payroll and Accounting today (Tally or other)?
4. Will the system ever exchange codes with a DATATEX ERP? (If yes, item
   codes must match exactly.)
5. Is the full OCR uploaded today, or only the merchant's columns (the code
   uploads a "Merchant Input" template)? Which file is uploaded in practice?
6. Is a size breakdown (XS–XXL) present on every buyer's PO (HB's "PO
   Summary" has it)?
7. Does management read the OCR summary sheets (Contract / Payment /
   Material Summary, Style Status) regularly? If yes, O5 can move earlier.
8. Is the HB-style "OCR" order-closing cost sheet made for every buyer, or
   only HB?

## 9. How Claude should guide the owner

- At the start of ERP work, state which phase/step the request belongs to
  and whether its prerequisites exist; if not, say what must come first.
- Propose the smallest shippable slice of a step, with screens, tables
  (additive, nullable migrations) and approval/audit points.
- Keep MySQL/PostgreSQL compatibility, role safety and export rules from
  CLAUDE.md for every module.
- After a phase step ships, update §2 and §5 of this file.

## 10. Merchandising & OCR plan (analysed 2026-10-25)

### What the OCR is

The factory calls its order-wise material control workbook the **OCR**.
Samples analysed: `03. OCR - ANNTAYLOR SU-26`, `04. OCR - MACYS SP26`,
`OCR -HB-FA-26`.

- The main **"Database"** sheet is the same company format for every buyer,
  not a different format per buyer: ANN TAYLOR and MACY'S have the identical
  74 columns; HB has the same 74 plus Label, INV No, Value, Dead Stock
  Qty/Value. The header sits on row 3 (row 4 in HB).
- One row = one material of one style-color-contract, carrying its whole
  life: order → BOM → booking → PI → payment → inbound shipment → receipt →
  issue → liability. Five or six departments fill the same row.
- What changes between buyers/seasons/years is small: column names
  ("Style Name" ↔ "Style", "For Formula" ↔ "For Formulea"), header row
  position, a few added columns.
- Extra sheets (Contract Summary, Payment Summary, Material Summary, Style
  Status, Clearance Summary, PO Summary) are hand-made pivots the system can
  generate. HB's PO Summary holds the color × size (XS–XXL) PO quantities.
- HB's **"OCR" sheet** is a different report: Order → Cut → Sew → Finish →
  Ship quantities and budget vs actual cost, CM and efficiency — an order
  closing / post-costing report (spec Module 3, post-costing).
- HB's Database sheet reports ~1,048,000 rows because formatting runs to the
  end of the sheet; an import must stop at the last row with data.

Today the system stores this as the Excel workspace (`excel_files` /
`excel_rows` / `excel_cells`, role-owned `excel_headers`). The merchant
downloads a "Merchant Input" template of their own columns and uploads it
(header on row 1, matched by name); other departments fill their columns
on screen. `BookingPo` and the material stock ledger read from those rows.

### Where the 74 columns belong

| OCR columns | Structured record | Entered by | Exists today |
|---|---|---|---|
| Style, GMTS Color, Contract No, Contract Shipment Date, Contract Qty, PCD, Order-by date, GMTS PO No/Qty, size breakdown | **Order** (Style → Contract/PO → Color × Size) | Merchandiser | No |
| Material Type, Description, SAP Code, Material Color, BOM Qty, Costing YY, Initial Consumption, Wastage %, Consumption incl. YY, Materials to be Ordered | **BOM line** — "to be ordered" calculated by the system | Merchandiser | No (row text only) |
| Vendor, Vendor Type, Consolidator, Materials Ordered, (Short)/Excess, Order Status, PO No/Date, PI No/Status, HS Code, PI Rate/Amount, Committed Ex-Mill | **Booking PO / PI** | Supply Chain | `BookingPo` |
| Delivery Term, Payment Term, Pmt Doc No, Payment Status | **Payment** | Accounts / SC | PRA |
| Ship Mode, Container, Forwarder, BL/AWB, BL Status, COO, Port, Vessel, Container No, ETD/ATD/ETA/ATA, Arrival Status, Committed/Actual In-house | **Inbound Shipment** | Commercial | No (columns only) |
| Invoiced Qty/Rate/Amount, Receipt Qty, Garment Cut Qty, Issued, Return to Store, Production Consumption/Wastage, Requirement, Excess/Shortage, Liability, Dead Stock | **Store receive/issue + calculated liability** | Store | Material stock |

### How format changes are absorbed

1. A fixed internal field list (canonical fields) — buyer files never rename
   what the system stores.
2. **Import mapping profiles** per buyer/season (Admin screen): on first
   upload the file's headers are shown and matched to canonical fields;
   the mapping is saved and reused.
3. Synonyms per field, so known variants match automatically.
4. Header row detected automatically (row 1, 3, 4…); import stops at the
   last row holding data.
5. An unknown column never blocks the upload: it is reported ("3 new
   columns not mapped") and either mapped or kept as an extra field.
6. Columns the system calculates (to be ordered, short/excess, requirement)
   are compared with the file's values and mismatches flagged.

### Steps (replace the generic phases in `08_MERCHANDISING_MODULE_IMPLEMENTATION.md`)

| Step | Work | Why | Status (2026-10-26) |
|---|---|---|---|
| **O1** | Season + Style + Order masters, created from existing workspace data; **Style 360° page** (rows, Booking POs, budget, receipt/issue status) | Low risk, new tables only; immediate management value | **Done** (Style Library, `order_lines`, Style Status, dashboard) |
| **O2** | **Smart OCR import**: mapping profiles, synonyms, header detection, preview + validation before saving | Ends the format-change confusion | **Done** (3-step wizard, `BuyerImportProfile`, header detection) |
| **O3** | **Structured BOM line**, system-calculated to-be-ordered, short/excess, requirement; workspace rows link to BOM lines (nullable) | Formula errors stop | **Partly**: `bom_items` linked by `excel_row_id`, but filled one-way from the workspace |
| **O4** | Department screens (Merchandiser / Supply Chain / Commercial / Store) over the same line | Replaces one giant sheet | **Partly**: Booking PO, PRA, Payments, Receiving exist; Commercial has none. See §11 |
| **O5** | **Auto reports**: Contract, Material, Payment, Style Status, Clearance Summary | No hand-made pivots | **Done** (OCR Summary screen, 2026-10-26) |
| **O6** | **OCR export** per buyer/season in the familiar layout | Excel stays available; the system is the source | **Done**: Database sheet in the buyer's import-profile layout + 4 summary sheets |
| Later | Inbound Shipment module; Order Closing / post-costing (HB "OCR" sheet); pre-costing with revisions | Towards the full ERP | Pre-costing done; rest in §11 |

Principle: data is entered in the system; Excel is for import (at first)
and export (reports). Each step ships, is tested and goes live before the
next; O3 and O4 must keep the existing BookingPo, PRA and material stock
flows working unchanged.

Recommended start: **O1 then O2** — O1 touches no existing flow, O2 solves
the most painful problem. Ask the §8 questions 5–8 before designing O2/O3.

## 11. Department-wise Order / OCR plan (2026-10-26)

The owner's goal (2026-10-26): after Merchandising brings in the order and
BOM, **each department updates its own part of the OCR in the software** —
Merchandising, Supply Chain, Commercial, Store, Accounts — and management
reads one picture. Today departments still type into workspace columns; the
target is one screen per department, each writing to its own record, with the
OCR row (and the OCR Excel) produced from those records.

### 11.1 The spine every department hangs on

```
Buyer -> Season -> Mother / Child Style -> Order line (colour x contract / PO [x size])
   -> BOM line (material, consumption, to be ordered)
        -> Booking PO line -> PI -> Payment (PRA)        Supply Chain / Accounts
        -> Inbound shipment (BL / AWB, ETA, in-house)    Commercial
        -> Receive (GRN, lot, QC) -> Issue -> Liability  Store
```

Rules for every step below:

- **One owner per field.** A field is entered on one department's screen and
  only shown on the others (same as the OCR column ownership today).
- **Keep the workspace working.** Every new screen also writes the matching
  workspace cells, the way Booking PO and PRA already do
  (`SUPPLY_CHAIN_SYNC_WORKSPACE`). The workspace stops being typed into only
  when every department has its screen; it is never dropped in one release.
- Records link to `bom_items` / `excel_row_id` with **nullable** columns, so
  older files keep working.
- Status words come from one list (`docs/16_STANDARD_DYNAMIC_ORDER_FORMAT.md`).
- Each slice ships alone, with tests, a manual section and no change to the
  existing BookingPo / PRA / material stock flows.

### 11.2 What each department gets

**Merchandising** (most built; see §10 and `docs/18`)

| # | Slice | Notes |
|---|---|---|
| M1 | Order / buyer PO screen with **colour x size** breakdown — **size breakdown done 2026-10-26; Buyer Orders register + approval done 2026-11-09** (`size_sets`, `order_size_quantities`) | Needed before size-wise BOM, size-wise booking and the export packing list. Ask §8 Q6 |
| M2 | **Order change log**: quantity / ship-date changes with who and when, pushed to Supply Chain and Store — **log done 2026-10-26** (style page "Order Changes", columns chosen by `excel_headers.track_order_changes`); Store notification **done 2026-11-09** | "Source changed" on Booking PO already exists; extend to the order line |
| M3 | **TnA templates**: tasks created from ship date / PCD by lead time (booking, PI, in-house, PP, cut) with traffic light — **Done 2026-10-26** (Admin > TnA Templates, style page TnA Plan, daily `tna:apply`) | Reuse `FollowUpTask` and reminders |
| M4 | Costing approval and **pre-costing vs BOM** comparison — **Done 2026-10-26** (approve / return on the costing page; comparison by material name with BOM consumption and PI rate) | After M1 |
| M5 | Sample tracking — **Done 2026-10-26** (Samples page + style page box; sample types kept on screen) | Only if the merchandiser interview says it matters |

**Supply Chain**

| # | Slice | Notes |
|---|---|---|
| S1 | **Booking from BOM lines**: list of "to be ordered" lines (not booked, short), grouped by supplier, pick lines → Booking PO; booked vs required and short / excess shown by the system | Replaces typing "Materials Ordered" in the workspace |
| S2 | **PI register**: PI no / date / rate / amount / HS code per Booking PO, PI vs PO mismatch flag, "PI pending" list | Today PI Status is a workspace column |
| S3 | (**read-only slice done 2026-11-10**: Supply Chain > Supplier Delivery, `SupplierDelivery`, promised date vs receipts per PO and per supplier; entering the committed date on a screen is still open) Supplier **delivery commitment** (committed ex-mill) and a late-supplier list | Feeds the dashboard and TnA |
| S4a | (**done 2026-11-18**) Vendor pick lists are data, not code: `supplier_options` (type `item_type` / `incoterm` / `ship_mode`), managed at Admin > Booking Setup > Vendor Options. A vendor can hold several Item Types, stored as one text value (`Fabric, Accessories`) in `suppliers.item_type`; incoterm / ship_mode stay text, so PO/PI/payment printing is unchanged. Deleting an option never alters vendors. | Used by the vendor form and the booking PO preview |
| S4 | One supplier master (`Supplier` and `GeneralStockSupplier` are separate today) | Decide with the owner; additive, no merge of old rows by force |

**Commercial** (nothing structured yet; biggest gap)

| # | Slice | Notes |
|---|---|---|
| C1 | **Inbound shipment** (slice 1 done 2026-11-10: `inbound_shipments`, Commercial > Inbound Shipments; shipment <-> Booking PO links; status from dates; BL / AWB and dates written to the workspace) record per Booking PO / PI: ship mode, forwarder, BL / AWB, container, COO, port, ETD / ATD / ETA / ATA, arrival status, committed / actual in-house | Fills the ~15 OCR shipment columns from one screen; adds "In transit" to the material stage |
| C2 | **Clearance summary** (done 2026-11-10: Clearance Summary page) (by ETA week, port, status) | The OCR "Clearance Summary" sheet |
| C3 | **Master L/C** (export, per buyer contract) and **BTB L/C** (against PIs), limit used % | Ask: which L/C data is tracked today and in which file |
| C4 | Export documents: commercial invoice, packing list (colour x size) | After M1 |

**Store** (General Stock strong; buyer material needs the order link)

| # | Slice | Notes |
|---|---|---|
| St1 | **Receive against Booking PO / PI** (GRN): pick the booking, receive qty, invoice no, lot / shade / roll | Today receiving picks the workspace row; keep that path |
| St2 | **QC gate** on receive: accepted / rejected qty, reason | Rejected qty never enters stock |
| St3 | Issue against order line / cut qty, **return to store** | Bulk issue exists; add the order link and returns |
| St4 | **Liability and dead stock** calculated from requirement vs received vs issued, by style and season | Part exists (`MaterialLiabilityMovement`); make it automatic |
| St5 | Rack / bin location | Later |

**Accounts**

| # | Slice | Notes |
|---|---|---|
| A1 | **Payment due calendar** from PRA "payment required date", overdue list | Payments screen exists |
| A2 | **Supplier ledger (AP lite)**: PI amount, paid, outstanding per supplier and per style | Read from PI register (S2) and payments |
| A3 | Export realization against Master L/C | After C3 |
| A4 | Export to the accounting software in use | Ask §8 Q3; integrate, do not build a GL |

**Management**

| # | Slice | Notes |
|---|---|---|
| R1 | **OCR summaries** generated: Contract, Material, Payment, Clearance (O5) | Read-only; no flow touched |
| R2 | **OCR export** per buyer / season in the familiar layout, with the summary sheets (O6) | People keep their Excel, the system is the source |
| R3 | Order 360 page and management dashboard: on-time booking %, in-house %, liability exposure, payment due | Grows as the slices above ship |

### 11.2a Owner decisions (2026-10-26)

1. **Everything dynamic, nothing hard-coded.** Who edits a field, which
   columns a buyer uses, which department a person heads, who approves: all
   set on Admin screens and stored as data. Code never names a role, buyer
   or person for a business rule.
2. **Who may edit a column is set by Admin.** Excel Header Control keeps one
   **owner role** per column (it counts for that department's progress and
   reports) and now has **Also Editable By**: extra roles that may edit it
   too (table `excel_header_editor_roles`). Example: shipment columns are
   kept by both Merchandising and Commercial today; Admin ticks Commercial
   on those columns instead of a code change. Every edit check goes through
   `ExcelHeader::isEditableByRoleIds()`. The new department screens in
   §11.2 must use the same rule, so a field shared on the workspace is
   shared on the screen too.
3. **One common format inside, buyer formats outside.** Buyers send
   different layouts and the workspace has one common set of columns. That
   is intended (`docs/16`): the system stores one standard format so every
   department, report and dashboard reads the same fields. Buyer
   differences are handled at the edges, by data:
   - **In:** the per-buyer import profile maps the buyer's columns to the
     common columns (built, Import Buyer Excel).
   - **On screen (next):** a **per-buyer column view**: the workspace shows
     a buyer only the common columns its import profile uses, plus the
     department columns, so a buyer with 40 columns is not shown 133.
     Derived from the saved profile, editable by Admin; nothing deleted.
   - **Out:** the OCR export (R2) writes each buyer's file back in its own
     layout from its profile.
   A truly new field becomes a new common column on Excel Header Control,
   never a buyer-only table.
4. **Management sees everything; department heads see their part first.**
   - Top management (Admin / Management roles): one **overall summary**
     across Merchandising, Supply Chain, Commercial, Store and Accounts.
   - A department head (set on Admin > Settings > Departments, not by role
     name): the same dashboard with **their department's block first and
     expanded** (Accounts head: payments due, PI vs paid, supplier
     outstanding; Commercial head: shipments, clearance, L/C; and so on),
     the other departments below.
   - Blocks are defined once per department and ordered from the viewer's
     department, so adding a department adds a block, not a new dashboard.
   This is R3; it ships with R1 because R1's summaries are its data.

### 11.3 Recommended release order

| Release | Slices | Why this order |
|---|---|---|
| 1 | **R1 + R2** done 2026-10-26 (OCR Summary screen + OCR Excel); **R3** management dashboard (overall for top management, own department first for heads) still to do | Read-only, zero risk; management stops making pivots by hand at once |
| 2 | **C1 + C2** Inbound shipment and clearance | Commercial has no screen at all; new tables only |
| 2a | **Per-buyer column view** on the workspace (from the import profile) — **Done 2026-10-26** (Admin > Buyers > Workspace Columns, table `buyer_hidden_headers`) | Fixes "133 columns for a 40-column buyer"; no data change |
| 3 | **S1 + S2** Booking from BOM lines, PI register | Removes the most typing from the workspace; builds on Booking PO |
| 4 | **St1 + St2** GRN against booking, QC gate | Needs S1 / S2 |
| 5 | **A1 + A2** Payment calendar, supplier ledger | Needs S2 |
| 6 | **M1 + M2** Colour x size order screen, change log | Opens size-wise BOM, packing list |
| 7 | **M3** TnA templates | Uses dates from all the slices above |
| 8 | **C3 + A3**, **C4**, **St3–St4**, **M4**, **S3–S4** | Deeper control |
| Then | Material Item Master (§6), automatic BOM, post-costing (HB "OCR" sheet), production | Phase 1 item 2 and Phase 2–3 |

After release 5, every OCR column group has a department screen; then the
workspace can become read-only for those columns (owner's decision, one
group at a time).

### 11.4 Questions to ask before each release

- **Release 1:** Which summary sheets does management actually read, and is
  the layout of the ANN TAYLOR file the one to copy for the export? (§8 Q7)
- **Release 2:** Who fills shipment columns today — Commercial or Supply
  Chain? Is one shipment per PI, or can one BL carry several PIs?
- **Release 3:** Does Supply Chain book per style or club several styles
  into one PO per supplier? Can one PI cover several POs?
- **Release 4:** Is lot / shade / roll recorded for fabric today? Who does
  incoming QC, and is a rejection returned to the supplier or kept?
- **Release 5:** Which accounting software is used (§8 Q3)? Does Accounts
  need supplier-wise or style-wise outstanding, or both?
- **Release 6:** Does every buyer's PO carry a size breakdown (§8 Q6)?

---

## 12. HAPL Threadloop development plan v1.0 (29 Oct 2026) and easy management

Source: "HAPL Threadloop — Full Garments ERP, Module-wise Development Plan &
Deadlines", Nov 2026 – Dec 2027 (19 modules). The Word file is kept by the
owner; this section is the working summary, so a session can tell which month
a request belongs to. Where this guide and the plan differ, ask the owner.

### 12.1 Month map (from the plan)

| Month | Module | Notes for the build |
|---|---|---|
| Nov 2026 | Order Management (final) + management dashboard | Phase 2 of the dynamic order format belongs here (see 12.3) |
| Dec 2026 | Procurement / PO & Booking | Booking from BOM "to be ordered" lines, PI register, MOQ, budget control |
| Jan 2027 | Store & Inventory upgrade | GRN against PO / PI, lot / shade / roll, QC gate, FIFO / weighted average |
| Feb–Mar 2027 | Commercial (L/C, inbound, export documents) | |
| Apr 2027 | Shipping & Logistics + CRM | |
| May 2027 | Financial Accounting A (AP / AR, auto journal) | SAP FICO-style, see §4 build vs integrate |
| Jun 2027 | Production Planning | |
| Jul–Aug 2027 | QR production tracking, IE, QA / QC | |
| Sep 2027 | Subcontract, post-costing, Accounting B | |
| Oct 2027 | Maintenance, Fixed Assets | |
| Nov 2027 | HR & Payroll (build or integrate) | |
| Dec 2027 | BI, mobile, hardening, final manual | |

### 12.2 "Easy to manage" rules (from the plan's principle "everything set on screen")

These apply to every module in the table above. A feature is not finished until
a non-developer can run it from a screen.

1. **No buyer-specific or person-specific code.** Buyers, seasons, product
   groups, sample types, TnA templates, approvers, column rights and column
   names are data on Admin or Merchant screens.
2. **A new buyer takes minutes:** add buyer, upload a file, confirm the
   matching once, set the style rule once, save as a profile.
3. **One common format, many buyer layouts.** Columns carry the standard name;
   a buyer's own wording lives in the header's **Other Names** and in the
   buyer's profile. Per-buyer visibility is done with Workspace Columns, never
   with a second format.
4. **Each department updates only its part.** The merchant uploads the
   merchandising input columns; formula columns are calculated by the system;
   every other column appears empty for its department to fill.
5. **Preview before save, plain-English warnings, nothing half-saved.**
6. **Every setting is visible and reversible:** list, rename, copy, delete.
   Deleting a profile never changes data already imported.
7. **A pre-built "standard template"** per module (Excel) so a department that
   has no layout of its own starts from the common format.
8. **Each month ends with a user-manual section and a department sign-off.**

### 12.3 Phase 2 of the dynamic order format: shipped 2026-11-03

Mother Style column and header; buyer-wise style rule and fit words on the
import profile (also kept on the imported file); `ALL` rows kept as common
items; sheet reading stops at the end of the data; Division feeds the mother
style's product group; Order Qty as the merchant's quantity column; Other Names
on headers; Admin > Buyers > Import Profiles; import preview with mother /
child / colour counts. Buyer files studied (MOP SS27, HB FA27 outerwear,
Style-814144, OCR-607294, Macy's SP27, Ann Taylor SU27) share one Database
sheet of about 81 columns; their differences are column names, a few extra
columns, and how style codes are written.

The merchant sample download (rule 7) already existed on the Upload Excel page
and is built from the live Merchandising columns, so it carries the new headers
automatically; the Import Buyer Excel page links to it.

The list of file columns the system has no header for is built (2026-11-10: Admin > Unmapped Columns,
`import_unmapped_columns`, filled when a file is imported). Still open: master-data import (vendors from a "Dropdown" sheet).

### 12.4 Reference products

- **Kandaree Apparel ERP**: order / BOM / procurement flow (owner's reference).
- **SAP FICO**: Accounts side, later.
- **FastReact (FastReactPlan / FastReactFabric)**: seen only through
  third-party listings (order management, TnA calendar, purchasing,
  inventory, supplier management). No official feature sheet was found, so
  treat every FastReact point as unconfirmed until the owner has seen a demo
  or the vendor's documentation.


## 13. General Stock purchasing: CS, Internal PO, receive against PO (built 2026-11-05)

Closes the gap between an approved General Stock requisition and the Store's receiving. The **Supply Chain General** desk (consumables) works it; the buyer-order Supply Chain (BOM, booking, PI, PRA) is untouched.

```text
Approved Final / Individual requisition (to_be_procured_qty > 0)
  -> To Purchase queue            PurchaseQueueService
  -> Comparative Statement        ComparativeStatementService   draft -> submitted -> checked -> approved
  -> Internal PO per supplier     PurchaseOrderService          draft -> checked -> issued -> partially_received -> received
  -> Record Receiving "Against PO" StockPurchaseController      stock_purchases.gs_purchase_order_id / _item_id
```

**Decisions taken (owner can change):**
- **Own tables** (`gs_comparative_statements`, `gs_cs_items`, `gs_cs_suppliers`, `gs_cs_quotes`, `gs_purchase_orders`, `gs_purchase_order_items`, `gs_purchase_sequences`), not `booking_pos`: that one is buyer / BOM / buyer-scope. Consumables belong to no buyer.
- **Role** `supply_chain_general`: view + create only, found by normalised name so a role already made on live ("Supply chain general") is reused, never duplicated. Check, approve and authorise are permissions Admin gives per person (Portal Access), so nobody approves their own work. Permissions: `store.purchase_cs.{view,create,review,approve}`, `store.purchase_po.{view,create,review,approve}`. The `store` role is deliberately NOT admitted to these screens.
- **Maker / checker:** the preparer of a CS cannot check or approve it; the maker of a PO cannot check or authorise it, and the checker cannot authorise it (PO = 2 approval points: Checked By, Authorised Signatory; CS = 3 sign-off boxes: Jr. Executive - SCM prepares, Manager - SCM checks, Approved By). The same person may hold check and approve.
- **Numbers:** `CS-26-27/0001`, `PO-26-27/T-081` (the real POs are `PO-26-27/T-068`, `T-080`; `T` is also the PO's Reference No.; set `PURCHASING_PO_FIRST_NO` to carry on after the last hand-booked PO); counter per financial year starting July (`config/purchasing.php`).
- **Quantity to buy** is the requisition line's `To Be Procured` (the approver's figure). A line already on a live CS is taken; cancelling the CS returns it. One line may be split over several CS, never above its quantity.
- **PO rate and quantity are copied from the approved CS and locked.** The PO edit screen changes only header text and each line's due-on / remark.
- **Receiving against a PO is strict:** same supplier, only PO lines, never more than still expected. Receiving without a PO still works as before.
- **Requisition status:** when every purchasable line is on an issued PO the requisition becomes `purchase_action_taken` (the status already existed); cancelling a PO puts it back to `approved`.
- Printed forms follow the factory's paper forms: CS `HAPL-03-0345` (A4 landscape), PO (A4 portrait, amount in words).

**Open questions for the owner:**
1. PO number: the October 2026 POs are `PO-26-27/T-068` and `T-080`, so the build uses code `T` and 3 digits. What does `T` stand for, does it change per unit, and what is the number to continue from (`PURCHASING_PO_FIRST_NO`)? Set `PURCHASING_FY_START_MONTH` if the financial year is not July to June.
2. Is the CS chain Jr. Executive, Manager - SCM, Approved By the full chain? Does a small amount skip a step?
3. The handwritten note on the sample CS ("take approval / advance from internal audit before purchasing"): is there a rule (an amount above X) that should become a gate?
4. Is one supplier ever acceptable? Today a CS needs 2 (`PURCHASING_MIN_SUPPLIERS`).
5. Should Management / Admin see the purchasing screens in their own menu (Admin does; Management has the URLs but no menu entry yet)?
6. Receiving tolerance: any allowance above the PO quantity (for example 2%)?

**Added 2026-11-16:** the CS signature boxes are editable per sheet (up to 5; title + automatic name from preparer/checker/approver or blank line; `gs_comparative_statements.signatories`, default = the standard three). A **Price comparison** box on the CS page (screen only, not on the printed form): supplier totals, lowest full quote, chosen total against the lowest price on every line, and the lines where the chosen supplier is not the lowest; and **Make PO for one supplier** from an approved CS (`PurchaseOrderService::plan` and `createFromStatement(..., $supplierId)`), besides making them all. Still open: splitting one item's quantity between two suppliers; requiring a reason when a dearer supplier is chosen (owner to decide).

**Not built yet:** Excel export of a CS, e-mailing the PO to the supplier (booking e-mail), supplier invoice / payment from the PO, PO amendments after issue, tolerance on receiving, a purchasing report (requisition line -> CS -> PO -> received -> issued).

**Added 2026-11-17:** Import Buyer Excel can add its rows to the END of an existing file of the same buyer and season (`ExcelFileAppend`, `excel_file_imports`, `excel_rows.excel_file_import_id`), with duplicate-row skipping and an Undo of the latest import while its rows are untouched. Open: merging two existing files; updating existing rows from a new Excel.

**PO-wise receiving (2026-12-30).** Against PO is required by default; an item with no PO keeps a reason in
`stock_purchases.no_po_reason`. The rules for the form, the Edit box and the Excel import live in one place,
`App\Services\ReceivingPoLinker`; Admin's settings are in `App\Support\ReceivingPoSettings`
(Admin > Requisition Setup > Receiving PO Rules). Lines with neither a PO nor a reason predate the rule.

## 14. PO Tracking: buyer POs and their PDFs (Phase 1, built 2026-12-22)

Replaces Supply Chain's manual export tracking Excel. Phase 1 has **no AI**: people check the PO beside its PDF, and type or paste it when the PDF cannot be read (owner's decision, 2026-12-22).

- **Own tables:** `export_pos`, `export_po_lines` (sizes as JSON), `export_po_files` (SHA-256 unique, text for search), `export_po_file` (a PDF can hold several POs, a PO several PDFs), `export_po_logs` (old and new values). Not linked to the order / BOM tables yet.
- **Access:** permissions `po_tracking.{view,create,edit,delete,export}`; role `po_tracking` (shown as Export/Import Tracking) in the Supply Chain department, but a separate system, not connected to BOM / OCR (owner's decisions, 2026-12-22). The `supply_chain` and `management` roles have no PO Tracking permission (owner's decision, 2026-12-24). `KeepToPoTracking` middleware closes every other screen to that role. Shared with the rest: users and the buyer name list.
- **PDF text** comes from `pdftotext` (`poppler-utils`), which is optional: `config/po_tracking.php`, `php artisan po-tracking:read-text`. `deploy.sh` installs it and reads unread PDFs.
- **Form filled from the PDF, no AI** (built 2026-12-22): `App\Services\PoPdf\PoPdfReader` reads the `pdftotext -layout` text with fixed rules and opens the form filled; a person checks and saves. Three layouts are known (`MasterContractLayout`, `ConsolidatorPoLayout`, `DeliveryAddressPoLayout`). A layout is recognised by the words printed on the document, never by the buyer record. **A new layout** = a class extending `PoLayout`, listed in `PoPdfReader::LAYOUTS`, with a test on invented text (never real buyer data). Leave a value null when unsure, and take `stated_qty` from the printed total, so that a wrong reading is caught on save. A season that is not printed is taken from the newest PO of the same buyer and style, and the form names that PO.
- **Old tracking Excel** (built 2026-12-22): `App\Services\ExportPoImport`, screen `po_tracking.import.*`. Columns are found by their titles, and the user matches each Excel buyer name to a system buyer. What was read waits in a private file per user until it is confirmed. A PO already entered is never touched; a PO with an unreadable row is left out whole. `export_pos.import_batch` lets an upload be taken back.
- **PDFs of POs entered without one** (built 2026-12-22): `App\Services\PoPdfMatcher` proposes PDF and PO pairs of the same buyer by whole-word PO number in the PDF text or file name, and compares quantity, IHOD, value and season when the layout is known. A person confirms; linking never changes the PO.
- **Not built yet:** other PDF layouts and scans (AI could read these later), booking / shipment / document dates per PO, link to order lines and Inbound Shipments, reminders.
