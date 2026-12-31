# User Manual — Garments BOM Management System

> **Status: living draft.** Updated up to 2026-12-28. Every new screen or change that users can see adds or edits a section here in the same change. When all modules are finished this file is turned into the final manual (Word / PDF). Sections marked **Not built yet** are listed at the end.
>
> Written in simple English for factory and office staff. No technical words.

---

## 1. What this system does

Before this system, each department kept its own Excel files. The same data was typed again and again, and nobody was sure which file was the latest. Now **everyone works from one place**. Data entered once is shown to every department that needs it.

The order moves through the company like this:

```
Order and BOM (Merchandising)
   -> Purchase Order and PI (Supply Chain)
   -> Payment request and payment (Supply Chain, Accounts)
   -> Material receiving (Store)
   -> Material issue to production (Store)
   -> Reports (Management)
```

Who does what:

| Department | Main job in the system |
|---|---|
| Merchandising | Brings in the buyer's order and BOM, keeps styles in order |
| Supply Chain | Raises POs, collects PIs, raises payment requests (PRA) |
| Commercial | Records imported shipments (BL / AWB, dates, ports) and follows clearance |
| Accounts | Pays approved requests and records the payment reference |
| Store | Receives and issues material |
| Management / Admin | Watches progress (Style Status), gives follow-ups, controls who can do what |

You only see the screens your role needs.

---

### 1.1 Management: dashboard and menu

**Menu.** The Management menu is grouped by what you do:
- **Overview & Approvals:** Dashboard, Requisition Approvals (requisitions), BOM Approvals, Follow-ups. A red number means items are waiting for you.
- **Reports:** Merchandising, Supply Chain, Commercial and Store Reports.
- **Monitor:** one folder, *Order & Delivery Status* (Style Status, OCR Summary, Analytics, Supplier Delivery, Inbound Shipments, Stock Report). It opens by itself when you are inside it.
- **Waiting for Approval:** appears only when a Comparative Statement or Internal PO is waiting for you. Management never raises requisitions, purchases or POs, so To Purchase, Purchase Requisition, Receiving, Issuing and similar screens are not in your menu.

**Dashboard.** Read it from top to bottom:
1. **Needs your decision:** payment requests (PRA), purchase requisitions, BOM approvals and follow-ups waiting for you. Press a box to open the list.
2. **Company position:** open orders, order quantity, shipments due in 14 days, late bookings, PI and payment pending, goods in transit, late arrivals and overdue payments for all buyers. Press a box to open the related report.
3. **Payment requests:** how many are pending, approved and rejected, with the last 6 months.
4. **Reports:** one press to each department report and the approval history.

### The Merchant menu (left side)

Everyday items stay on top: Dashboard, Requisition Approvals, Follow-ups, BOM Approvals, Style Library and Workspace. The rest sit in three folders you open with a click: **Buyer Desk** (Inquiries, Samples, Meetings), **Costing & Materials** (Consumption Master, Costing Templates, Vendors) and **Reports & Status** (Style Status, Reports, Analytics, OCR Summary, Store Reports). The folder holding the page you are on opens by itself. Nothing was removed; the less-used screens are just tucked into folders.

### Confirmation windows and messages

Every question and message now looks the same on every screen. The browser's own plain box ("192.168... says") is no longer used.

**When the system asks you first.** Actions such as Delete, Remove, Send mail, Finalize or Change PO number open a window in the middle of the screen.

1. Read the question in bold and the note under it.
2. Press the coloured button to go on. Its text says what will happen, for example **Delete**, **Send** or **Finalize**. A red button means something is removed or stopped; blue is any other step. An amber sign beside the question means read it carefully.
3. Press **Cancel**, press Esc, or click outside the window to stop. Nothing changes.

On a red window the Enter key does not delete anything by accident, because **Cancel** is the selected button.

**Unsaved changes in the Workspace.** If you start another action before saving, you get three choices: **Save first**, **Go on without saving**, or **Stay here**.

**Messages at the top right.** After an action a small note appears.

- Green (Success) and blue (Note) close by themselves. Keep the mouse on the note to hold it open.
- Amber (Please check) and red (Error) messages that come after a page loads stay until you close them, or are shown in the page itself.

### How forms use the screen

Fields on a form share the full width of the screen. If they all fit, they sit in one row. If there are more, they go into two or more rows of about the same length, so no field is left alone beside an empty space. The order of the fields does not change.

- On a smaller window or a phone, the same fields move into more rows by themselves.
- When a field appears because of something you chose (for example **Independent Reason** on Receiving), the row makes room for it.
- Long boxes such as Remarks may keep a row of their own. A short filter bar with one or two lists stays short.

### The Admin menu (left side)

The Admin menu is grouped so every entry stays reachable:

- **Main menu**: Dashboard, Requisition Approvals, Follow-ups, BOM Approvals.
- **Departments**: Merchandising, Supply Chain (including To Purchase, Comparative Statement, Internal PO and CS Signatures), Commercial and Store, each a folder of that department's screens.
- **Administration**: Workspace, Users & Roles, Booking Setup, **Requisition Setup** (Departments, Requisition Signatures, Monthly Requisition Window, Item SKU) and **Settings** (Alert Settings, Mail, Email Templates), and **Payment Requests**, which holds every PRA screen and setting as tabs.
- Press a folder to open it. Only one folder is open at a time, and the folder holding the page you are on opens by itself and scrolls into view.

## 2. Merchandising

### 2.0 Merchandising dashboard

**Open it:** left menu, **Dashboard** (the first screen after a merchant logs in).

It answers "what needs my attention today" for the buyers you look after. A merchant who is given only some buyers sees only those buyers.

**Top cards** (click a card to open the list behind it)

| Card | What it counts |
|---|---|
| Total Orders | Order lines, with the number of customer POs and styles under it |
| Order Quantity | Garment pieces of all those orders |
| Booking Pending | Materials with no PO yet; the small text says how many are already late |
| PI Pending | Materials with a PO but no PI from the supplier yet |
| Payment Pending | Materials whose PI has come but is not paid yet |
| PRA Pending | Payment requests still waiting for a check or an approval |

**Action chips** under the cards: late bookings, bookings due in the next 14 days, BOMs waiting for approval, your follow-ups due today, and orders shipping in the next 30 days. Click a chip to go straight to that list.

**Charts**
- **Material Pipeline**: how many material lines are at each step: Not ordered, Ordered, PI received, Paid, Received, Issued.
- **Order Quantity by Buyer**: each buyer's share of the pieces.
- **Order Quantity by Ship Month**: pieces shipping this month and in the next five months.

**Upcoming Shipments** lists the orders shipping in the next 30 days, with days left and how much of their material has been received. **Needs Attention** lists the styles with late bookings; press **View** to open the style.

The numbers come from the same place as **Style Status** (section 2.4), so both screens always agree. If the dashboard says "No orders are linked yet", import the buyer's Excel or create a BOM first (sections 2.2 and 2.2a).

### 2.0a Your menu at a glance

What each item on the left menu is for, in the order you use them. Some items appear only if your role or permissions allow them.

**Start of the day**

| Menu | What it is for |
|---|---|
| **Dashboard** | What needs your attention today: late bookings, PI and payment pending, shipments due, follow-ups (section 2.0). |
| **Requisition Approvals** | Purchase requisitions waiting for **your** approval, with a red count. Press Approve, or Return with a note. Shown only if you are an approver or may see requisitions. |
| **Follow-ups** | Your to-do list: tasks given to you (by a TnA plan, a meeting or another person) with red / amber / green dates; press **Mark Done** (section 6). |
| **BOM Approvals** | BOMs waiting to be checked and approved. A merchant sends a BOM from the style page; a Merchandising Head or Management approves here (section 2.6). |

**Order and BOM (the work itself)**

| Menu | What it is for |
|---|---|
| **Style Library** | Buyer, season, mother and child styles. Open a style to reach everything about it: orders, size breakdown, BOM, costing, samples, documents (sections 2.1, 2.3a, 2.3b, 2.4c). |
| **Workspace** | The shared BOM sheet all departments work in. Import the buyer's Excel here (**Import Buyer Excel**, section 2.2) or open a file to edit the Merchandising columns. |
| **Consumption Master** | Standard materials and consumption per product group, to fill a new BOM quickly (section 2.2b). |
| **Costing Templates** | Ready cost sheets per product group, to start a pre-costing quickly (section 2.7a). |
| **Vendors** | Vendor Master: approval workflow, contacts, addresses, bank accounts (approval needed), import and export (section 2.2b Vendors). |

**Before and around the order**

| Menu | What it is for |
|---|---|
| **Inquiries** | A buyer asks for a price: cost it, record the quotation, mark won or lost, print the Quotation PDF (section 2.1a). |
| **Samples** | Every sample with its Tag ID, due date, buyer comments and history; **Buyer Comments (Lessons)** lists what buyers said (section 2.4b). |
| **Meetings** | Minutes of order meetings; every agreed action becomes a follow-up task (section 2.4e). |

**Follow the order and report**

| Menu | What it is for |
|---|---|
| **Style Status** | How far each style has come, by buyer and season: material ordered, PI, paid, received, issued (sections 2.3 and 2.4). |
| **OCR Summary** | The Contract, Material, Payment and Clearance summaries made for you, and the OCR Excel download (section 2.4a). |
| **Analytics** | Order value, margin by buyer or season, lowest-margin styles, and how many quotations were won (section 2.4d). |
| **Reports** | Merchandising Reports: a filtered, line-by-line view of the Merchandising columns, to preview, open as a PDF or download as Excel. |
| **Store Reports** | Store's stock, receiving and issue reports, to read what has arrived and been issued. |
| **Purchase Requisition** | Store requisitions for consumables. Shown only if you have been given the permission. |

**A new order, step by step**
1. **Inquiries**: record the buyer's request and quote it (if the order starts with an inquiry).
2. **Style Library**: make sure the style exists (Start Costing on the inquiry makes it for you).
3. **Workspace > Import Buyer Excel**, or **Create BOM** on the style page. Use **Consumption Master** to fill materials.
4. On the style page: **Size Breakdown**, **Buyer Orders** (send each customer PO for approval), **Pre-costing**.
5. **Samples** and **Meetings** while the order runs; **Follow-ups** shows your tasks.
6. Submit the BOM for approval (**BOM Approvals**); then Supply Chain books the materials.
7. Watch it in **Style Status**, **OCR Summary** and **Analytics**; use the style's **Post-costing** to see what the materials really cost.

### 2.1 Style Library

**What it is.** Your **style master**: one standard list of styles for every buyer, whatever layout the buyer's own files have. Each style sits under its buyer and season:

```
Buyer  ->  Season  ->  Mother style  ->  Child style
Ann Taylor   SP27       748268            866317 (linked style no.)
                        720193            PETITE (fit variant)
```

- **Mother style** is the main style number.
- **Child style** is a style linked to it, for example another style number shown in brackets, or a fit such as PETITE or CURVY.

**What the style list shows.** Choose a buyer and a season; each style has one line with:
- **Group:** the product group (for example DENIM). Costing templates and the Consumption Master use it.
- **Colours** and **POs:** how many colours and customer POs the style has.
- **Order qty:** pieces ordered (a colour and PO repeated in two files counts once).
- **Ship date:** the nearest date still ahead; "passed" if every date is behind you.
- **BOM lines:** how many material lines the style has.
- **Costing:** the margin of its latest final buyer costing, if there is one.
- **Samples:** how many are still open, and how many of those are late.
Press **View Status** to open the style, or **Add Child Style** to link a child style. A dash means nothing is entered yet.

**Open it:** left menu, **Style Library**.

**Add a season:** choose the buyer, press **Add Season**, type a code such as `SP27`, press **Save Season**.

**Add styles:** choose the season. In the box write one or many styles separated by commas, for example `882635, 720193(PETITE), 748268 (866317)`. Text in brackets becomes a child style. Press **Add Styles**.

You rarely need to type styles by hand: when you import the buyer's Excel (next section) the styles are added for you.

**How the mother style is found when you import.** The system uses the first one that applies:
1. **The Mother Style column** of the buyer's file, if it has one and the cell is filled. The whole style code becomes the child, for example `788457(PETITE)` under mother `813132`.
2. **The style code.** The number before the bracket is the mother: `720193(PETITE)` goes under `720193`.
3. **The style itself.** A plain style such as `882635` is its own mother and has no child.

So a buyer whose file has no Mother Style column still imports normally. If your buyer's file has the column, keep it: no manual linking is needed afterwards.

### 2.1a Inquiries and quotations (before the order)

Use this when a buyer asks for a price on a style and there is no order yet.

**Open it:** left menu, **Inquiries**. The tiles show open inquiries, those whose **Quote by** date has passed, quotations waiting for the buyer, and the percentage won.

**Add an inquiry:** fill **Buyer**, **Style / design no.**, the **Received** date, and if you know them the description, product group, estimated quantity, the buyer's **Target price** and the **Quote by** date. Press **Add Inquiry**. The system gives it a reference such as INQ-26-0001.

**Work it** (press **Open** on the list):
1. **Start Costing:** choose the season (or type a new season code) and press the button. The style is made in the Style Library and the buyer pre-costing is started, ready to fill (section 2.7). If the style already has a pre-costing, it is reused and nothing is duplicated.
2. **Record Quotation:** type the price you quote and press the button. The price of the style's latest buyer costing is filled in for you; change it if the quotation differs. You can update it if the price is revised.
3. **Mark Won** when the buyer accepts. **Mark Lost** needs a reason, which stays on the inquiry. When the order comes, use **Import Buyer Excel** with the same season and style so it lands on the style made here.
4. **Cancel Inquiry** closes one the buyer withdrew. **Reopen** brings a lost or cancelled inquiry back.

**Print the quotation:** after the price is recorded, press **Open Quotation PDF** on the inquiry. It is an A4 page with the company heading, quotation number, date, **Valid until**, the buyer, the style, description, estimated quantity, **unit price and estimated value**, the **terms** and three signature lines (Prepared by, Authorised by, Accepted by buyer). Before you press it:
- Choose **Price per** piece or dozen when you record the quotation. A dozen price is also shown per piece on the page.
- Under **Details**, in **Printed on the quotation**, type the **Payment terms**, **Delivery terms**, **Valid for (days)** and **Remarks on the quotation**. Anything left empty prints the standard text (payment and delivery "To be agreed", valid for 30 days).
- The company name, address and logo come from the system settings, not from this screen; ask the person who looks after the server to change them.

This is the standard layout. Check it once with your own quotation before sending to a buyer, and tell the project owner what to change.

Merchandising and Admin work inquiries for the buyers they hold. Management can read them. The system never creates an order from an inquiry.

### 2.2 Import Buyer Excel (any buyer, any layout)

**Adding more orders to an existing file.** When a buyer sends more order lines for a season that already has a file, you do not need to add the rows one by one.
1. Open **Workspace**, press **More** on the file, then **Add rows from Excel**. (Or start **Import Buyer Excel** yourself and choose the same buyer and season.)
2. In step 1, under **Where should the rows go?**, keep **Add to the end of an existing file** and pick the file. Only files of the same buyer and season are offered. Choose **Create a new file** if you want a separate file instead.
3. Match the columns and check the preview as usual. The preview says how many rows will be added after the last row, and warns when some rows are **already in the file** (same values in every matched column). They are skipped unless you untick **Skip the N rows already in the file**.
4. Press **Add N Rows to File**. The new rows appear at the end of the file; formula columns are calculated, the BOM is updated, and an approved BOM that gained lines goes back for approval.
**Same value on many rows (PI Number, Delivery Term, Payment Term, Ship Mode, Incoterm, Committed Ex Mill):** open the file in **Workspace** (use the search first to show only the rows you want, for example one PO). Under the column heading press **Fill** (arrow icon). A small box opens: pick or type the value (a date picker shows for dates) and press **Apply to N rows**. By default only the **empty** rows are filled; untick **Only rows that are empty** to overwrite every row. Then press **Save Changes** to keep it. Only the rows on the page you are looking at are changed. You can also drag over cells and paste (Ctrl+V) one value.

**Totals (always shown):** whether or not you filter the Workspace, the column headings of **PI Amount**, **Budget Amount** and every quantity column (for example **Materials Ordered**, **(Short)/Excess Ordered**, **Receipt Qty**) show a **Total** of all matching rows, on every page. With no filter, the **Total** is for the whole sheet, so it is always visible.

**The value list follows your other filters.** When you click a column's search box in the Workspace, the list under it shows only the values that still exist in the rows your other filters leave. For example, after you filter Vendor and Style, the SAP Code list shows only the SAP codes of those rows, not every code in the file. Typing in other boxes or ticking values in other columns narrows it at once, before you press Search. The column you are in does not hide its own values, so you can still tick more of them.

**Find empty cells with (Blank).** In every Workspace column's list, **(Blank)** appears at the top when some of the rows in view have nothing in that column. Tick it and press **Apply** to see only the rows where that column is empty (for example, PI numbers not yet filled). You can tick **(Blank)** together with other values to see both. A cell with only spaces counts as blank. **(Blank)** is not shown while you type in the box to narrow the list.

**Book a PO from your Workspace filter.** Filter the Workspace (search, vendor, style, colour ticks and so on) until only the rows you want are left. A green **Book PO for these N row(s)** button then appears next to **Clear filters** (Supply Chain and Admin, up to 300 rows). Press it: PO Generate opens with only those rows, a blue note says so, and the booking preview and the generated PO use only those rows. If some of those rows already have a **Material PO Number** or **PO Date**, they are left out, and a yellow table lists each one with its item, its PO number (press it to open the PO) and whether the item is really on that PO. **On this PO** means it is already ordered. **Not on this PO**, **No such PO in the system** and **PO Date only** mean the number or date is only in the Workspace, for example because the row was duplicated from an ordered row: press **Move to Pending** and confirm. That clears the row's Material PO Number and PO Date (kept in the file's History) and the row can be booked. If the PO was made outside this system, do not press it. Press **Show all orders** in the note to go back to the normal list.

**Messages on PO Generate.** Messages such as *Nothing to book: Materials to be Ordered is 0...* now pop up in the top-right corner of the screen, above everything, wherever you have scrolled. Good news closes by itself after a few seconds; problems stay about nine seconds. Press the **x** to close one early, or point at it to keep it open.

**Booking preview is a web page, not paper.** While you prepare a PO, the preview now shows the order details as a clear two-column list (To, Attn, E-mail, Buyer, Season, Style and so on), the Consignee / Bill To box, and the PO lines as an easy table with a header that stays on top while you scroll, plus a bar with the number of lines and the total quantity. A long vendor address is shown in full; its row grows to fit. The zoom buttons are hidden because the page already fits your screen. Edit the vendor details with **Edit Preview**; fix a line with **Edit in Workspace**, **Remove** or **Undo** in the PO lines list above. When the PO is created, the **Generated PO** page, the print and the PDF show the usual A4 paper format.

**Clear filters, and totals before saving:** the **Clear filters** button next to **Search** removes every search and filter at once (it is greyed out when nothing is applied). When you press **Save Changes**, your search and filters stay as they were, so you can carry on with the same rows. The **Total** under a column heading (PI Amount, quantity columns) changes **as you type**, before you save, and turns amber until the change is saved.

**Filtered list, filtered preview:** when you filter the PO Generate list (for example by Style and GMTS Color) and press **Preview**, the preview and the PO contain only the rows you filtered. A saved draft made under a different filter is not laid over it; open it again with the same filter, or from **Saved Drafts**.

**PO lines list = your Work Sheet lines:** in the booking preview, the **PO lines** list shows the lines exactly as they are in the Work Sheet (one line per sheet row), even when the PO sheet below merges lines of the same material into one. **Remove** a line (or **Remove selected**, **Keep only selected**): the list changes at once, and a moment after your last click the PO sheet below redraws (one redraw for many clicks, with "Updating the PO..." shown meanwhile): the merged PO line, its total and the grand total go down by that line's quantity. A removed line stays in the list with **Undo**; **Restore all removed** puts everything back.

**Added the wrong file?** On **Workspace**, **More**, **Undo last import**. It removes that block of rows again, but only while nobody has edited those rows or used them (for example a PO was raised), and only for the latest import of that file. A locked file, or another buyer's file, cannot take new rows.

**Copy and paste in the sheet.** Drag over cells to select a block (the note beside Search says how many). Then:
- **Ctrl+C** copies the block (also Auto and calculated columns); paste it into Excel or into another place in the sheet. **Ctrl+X** copies it and clears the cells that can be edited. A message under the toolbar confirms "Copied N rows x N columns".
- **Ctrl+V** pastes into the selected block. One copied value fills **every** selected cell. A copied block fills the selection and repeats to cover it when the selection is a whole multiple of it. Otherwise it lands from the top-left selected cell.
- **Delete** (or **Backspace**) empties every selected cell. **Ctrl+X** copies the block and then empties it. Press **Save Changes** to keep it; leave the page without saving and nothing is lost from the file.
- The text can come from outside too (Excel, Word, an e-mail). Cells you cannot edit, and calculated cells, are left unchanged and counted in the message.
- Pasted cells turn green. Press **Save Changes** to keep them. With no block selected, click a cell and paste as before (several rows or columns from Excel spread to the cells below and to the right).

**More room for the sheet.** An open file shows one slim **Order Information** bar at the top, with the status, your department's progress and the **Original**, **Export** and **History** buttons. The sheet starts right under it and fills the rest of the screen. The Buyer / Season / Style / Contract / Shipment boxes were removed from above the sheet. To see or narrow by any of those, use the column itself: press **Column Filters**, type in the box under the column and press Enter.

**More rows on one screen.** The sheet rows are now short, like Excel rows, so a normal office monitor shows about 25 to 30 rows before you need to scroll (about 15 to 20 on a small laptop screen). A locked row shows only a small red lock icon next to its row number. Click the lock to see why the row is locked, for example which Payment Request (PR number) or PO uses it. Click anywhere else, or press Esc, to close it. Long text in a cell stays on one line and ends with "..."; click the cell to read all of it.

**Narrow columns, small marks.** Column headings no longer carry words like Freeze, Store, Auto or Total, so each column is only as wide as its title and data, and more columns fit on the screen. Under each title you see small marks instead. Point at any mark to see what it means:

- **Pin**: freeze this column (blue when frozen).
- **Letter in a coloured circle**: the department that fills the column, for example **M** Merchant, **S** Store, **C** Commercial, **A** Accounts, **P** Production.
- **fx**: the column is calculated automatically.
- **Σ 1,250.50** (green): the total of the column for all rows that match your search or filter. It turns yellow while you have unsaved changes.
- **Fill** and **.00**: fill one value into many rows, and set PI Amount decimals (only on the columns that have them).

**Full-screen sheet.** The sheet now fills the whole screen with no empty border around it, and it fits the screen height exactly, so only the sheet itself scrolls. The **Row** column always stays on the left while you scroll sideways; row numbers line up, with the lock icon (if any) just after the number. Long column titles show on at most two lines and end with "..."; point at a title to read it in full.

**Change a column's width.** Point at the right edge of a column heading; the pointer changes to a double arrow. Drag left to make the column narrower or right to make it wider. Double-click the edge to put it back to the normal width. Your widths are remembered on your computer for each column, in every file.

**Search bars.** The search box on the left (magnifier icon) searches all rows of the file: type and press **Enter** (or **Search**). The **Find a column** box on the right jumps to a column: type part of its name, and the list shows matching columns with their department tag (for example **Store** or **Merchant**); pick one and the sheet scrolls to it.

**Column filters.** The filter boxes under the column headers are hidden so more rows fit on the screen. To filter one column, press **Column Filters** (top right of the sheet, next to **My Columns**), type in the box under that column and press Enter. Press **Hide Filters** to hide the boxes again. When a column filter is in use, the boxes stay open so you can see and clear it. The browser remembers your choice. On a small laptop, zoom the browser to 90% (Ctrl and minus) to see even more rows.

**Editing a file across several pages.** A file shows 20, 50 or 100 rows at a time. You can filter by style, edit on one page, move to the next page, edit there too, and press **Save Changes** once. An orange note beside the button, for example "3 unsaved edits on other pages", tells you what is waiting; Save Changes saves them all together with this page's edits. The edits are kept in your browser until you save, so a page change or refresh does not lose them. Only your own browser holds them: if you switch computer before saving, they are gone.

**This is the one way to upload.** **Workspace** opens straight on the list of your files (search and filters on top). To add a file, press **Upload Excel** at the top right (or **Upload your first BOM** when the list is empty). A window opens. Drag your Excel or CSV file into the box (or click the box and choose it), choose the **Buyer**, type the **Season** (for example SP27) and press **Continue**. The file name and size show in the box; press **Remove** to pick another file. You go straight to **Match columns**, then **Preview and import**. **Download Sample** (next to **Upload Excel**) gives a sample file. If you do not see **Upload Excel**, upload is not enabled for your account; ask your department admin.

**Skipping the matching step.** When there is nothing to decide, the system goes straight from the file to the preview: when the buyer's saved matching was applied, or when every column of your file has the same name as a system column (a file made from **Download Sample**). Press **Back to matching** on the preview if you want to look at the matching.


Use this when the buyer's Excel does not look like the standard sample. It does not matter which sheet the data is on, which row the titles are on, or what the columns are called.

**Open it:** **Workspace**, then **Import Buyer Excel**. There are three steps.

**No Excel from the buyer?** Press **Download Sample** (top right of this page, or on the Upload Excel page). It is an empty Excel with the Merchandising columns, in the order Admin set. Fill one row per material line, save it, and upload it like any other file. When Admin adds a column on Excel Headers, it appears in the next sample you download.

**Step 1: Choose file.**
1. Choose the **buyer**.
2. Type the **season**, for example `SP27`.
3. Choose the Excel or CSV file. Press **Continue**.

**Step 2: Match columns.**
- The system finds the sheet with the data and the row with the column titles by itself. If it picks wrongly, change **Sheet** or **Title row** and press **Reload**.
- Each column of the buyer's file is shown with an example value and the system column it will go into. Match the buyer's mother style column (if any) to **Mother Style**, and the season column to **Season Name**.
- Columns the system recognised are filled in. **Yellow rows are not matched.** Choose the right system column from the list, or leave **Skip this column** (for example vendor or payment columns, which belong to other departments).
- A system column can be used only once.
- A buyer calls a column by a new name every time? Ask Admin to open **Admin, Excel Headers**, edit that header and type the name under **Other Names**. From then on that name is matched automatically in every buyer's file.
- **Style Name column.** The system looks for the style column under names such as Style, Style No, Style Number, Style #, Style Ref or Article. If it finds one by guessing, the row shows **Guessed, please check**. If no column is saved into **Style Name**, a yellow message tells you to choose it yourself. The import needs it.
- Under the columns, **How are the styles grouped?** tells the system how to find the mother style. A mother is the main style (720193); a child is a version of it (720193 PETITE). Choose once; it is saved with the matching. A short hint under the box explains the choice you picked:
  - **Let the system decide (recommended)**: uses the Mother Style column if your file has one and the cell is filled, otherwise reads the style name. Choose this if you are not sure.
  - **The "Mother Style" column in my file**: use when every row has a Mother Style value. A blank cell is not guessed; it shows under **Rows to check**.
  - **The style name itself**: use when your file has no Mother Style column. The number before the bracket or fit word is the mother: `720193(PETITE)` goes under 720193.
  - **Nothing, every style stands alone**: styles are not related, no child styles are made.
  - **Fit words** (optional, shown only for the choices that read the style name): words your buyer adds to a style name, such as `PETITE, TALL, CURVY, CURVY PETITE`. With them, `608468 PETITE` becomes mother 608468 with child PETITE even without a bracket.
- Tick **Save this matching for [buyer]**. Next time this buyer sends a file with the same layout, the system matches it for you and tells you so.

**Step 3: Preview and import.**
- You see how many rows will come in, how many columns were matched or skipped, and which styles were found.
- Below that you see how many **mother styles**, **child styles** and **colors** the file contains, and a table showing each style, its mother, and where the mother came from (the Mother Style column, the style code, or the style itself). Check it against the buyer's file before importing: for example 14 mothers and 23 styles.
- **Rows to check** counts rows with no style (imported but not linked to the Style Library) and rows with an empty Mother Style (their mother is taken from the style code). A message above the table explains each case.
- A yellow message appears if no Style column is matched, or a required column is empty. You can still import; fill those later in the Workspace.
- Press **Import**. The file appears in the **Workspace** list. Formula columns are calculated by the system.
- Columns that belong to other departments (vendor, PO, PI, payment, shipment, receipt, issue) are not filled from your file. They appear in the workspace empty, so each department can update its own part after you upload. Formula columns are calculated by the system, not read from the file.
- A row whose style is `ALL` (for example poly bag or carton for every style) is imported as a **common item**. It stays in the BOM but is not added to the Style Library.
- **Order Qty** is a column you fill (the buyer's formula column "Customer Contract Quantity" is not read). If your file has the order quantity, match it to **Order Qty**. **Division** goes to the style's product group.
- Very long sheets are read until the data ends; a sheet that only looks long because of formatting is not a problem.

**Good to know**
- Only Merchandising columns can be filled here.
- Formulas in the buyer's file are not recalculated. The value saved in Excel is used.
- Large files take 10 to 20 seconds to import. Please wait for the page to finish.
- If you stop half way, press **Cancel Import**.


**Unmapped Columns (Admin).** Every time a file is imported, the system remembers the column titles of that file that it did **not** import and that match **no header** (by name, formula key or Other Name). Open them at **Admin > Excel Headers area > Unmapped Columns**. The list is grouped by title with the buyers that sent it, how many files carried it, and the last date.
- **Add as Other Name:** choose the header the title belongs to and press the button. The title becomes an Other Name of that header (the same as typing it under Other Names on Excel Headers), so the next file with this title is matched automatically. It applies to every buyer.
- **New Header:** opens the new-header form with the title already typed in, when the system truly needs a new column.
- **Ignore:** for columns nobody needs. They move to the **Ignored** tab and can be reopened.
A column that was skipped on purpose but matches another department's header (for example the buyer's Vendor column) is not listed.
### 2.2b Vendors (Vendor Master): add, approve, contacts, bank accounts, Excel import and export

The vendor list is the **Vendor Master**: one record per supplier, used by PO booking, PI booking and the material and accessories stores.

**Open it:** left menu, **Vendors** (Admin: **Admin, Vendors**). Press **Open** on a vendor to see its profile.

**Two statuses.** *Approval:* Draft, Submitted, Under Review, Approved or Rejected. *Status:* Active, Inactive or Blocked. A vendor can be chosen for a **new** PO or PI only when it is **Approved and Active**, is not past its **Expiry Date**, has reached its **Effective Date**, and is applicable to the business unit. Each profile says clearly whether the vendor is available and, if not, why.

**Add a vendor.**
1. Press **Add Vendor**. Type the vendor name (required) and what you know: type (Local or Foreign), category, country, TIN, VAT/BIN, defaults (currency, payment terms, Incoterm, Ship Mode, Tolerance %, lead time, MOQ), effective and expiry dates, ERP code, remarks.
2. **Item Type:** tick every type this vendor supplies (for example both **Fabric** and **Accessories**). **Incoterm** and **Ship Mode** are chosen from lists Admin manages (see Vendor Options below).
3. Press **Save Vendor**. The vendor is saved as a **Draft** and opens on its profile.
4. On the profile add **Contacts** (as many as you need, one marked Primary), **Addresses** (Registered, Office, Factory, Warehouse; one Primary), **Item categories** supplied (each may have its own lead time, MOQ and tolerance, which win over the vendor defaults), **Business units** (leave empty if every unit may use the vendor) and the **Items** the vendor supplies.
5. Press **Submit for Approval**. Name, type and country must be filled.

**Approve.** A person with the *vendors.approve* right opens the profile and presses **Start Review**, then **Approve** (the vendor becomes Active and gets a code like VND-00012 if it had none) or **Reject** (a reason is required; the maker can edit and submit again).

**Change an approved vendor.** Ordinary details (Incoterm, Ship Mode, Tolerance, lead time, MOQ, dates, remarks, category, country) save at once and are recorded in the **Audit trail**. Changing a controlled detail (name, legal name, code, type, TIN, VAT/BIN, registration number, currency, payment terms, ERP code) is **held for approval** and shown under *Changes waiting for approval*; the approver accepts or rejects it.

**Block, inactivate, reactivate.** A person with the *vendors.block* right can **Block**, **Inactivate** or **Reactivate** an approved vendor. A reason is always required and is kept in the audit trail. A vendor past its expiry date becomes Inactive automatically each night.

**Bank accounts.** Only people with bank rights see this section, and numbers are always shown masked (`****7890`).
- A person with *vendors.bank.manage* presses **Send for Approval** to add an account, or **Request Deactivation**. Nothing changes yet.
- A **different** person with *vendors.bank.approve* presses **Approve** or **Reject** (a reason is required to reject). You can never approve your own request.
- The full number is stored encrypted and is never written to the audit trail, messages or exports.

**On a PO.** When a PO is generated for a vendor from the Vendor Master, the vendor's Incoterm, Ship Mode, Tolerance, payment terms and currency are copied onto the PO. You may change them on that PO. Later changes to the vendor never change a PO already generated. A blocked, inactive, unapproved or expired vendor cannot get a new PO; the message says why. A vendor typed in the sheet that is not in the Vendor Master at all can still be used, as before.

**Vendor details are remembered.** Type a vendor's ATTN, e-mail, address, incoterm and ship mode once in the booking preview, then press **Save & Preview** or generate the PO. The next booking for the same vendor fills them in by itself, so you do not type them again. This works even if the vendor is still a Draft in the Vendor Master (a vendor learned from a PO starts as Draft). Drafts are still not allowed to get a *new PO* until approved.

**Export to Excel.** **Export Excel** gives one workbook with sheets *Vendors, Contacts, Addresses, Item Categories* (and *Bank Accounts*, masked, only if you have bank view rights). Only the vendors your search shows, if you typed one.

**Import from Excel.**
1. Press **Import Excel**, then **Download Template**. The workbook has a sheet for Vendors, Contacts, Addresses, Item Categories and Bank Accounts, with grey example rows and an Instructions sheet.
2. Put each vendor **once** on the Vendors sheet. On the other sheets start each row with the same Vendor Name; add as many rows as the vendor has contacts, addresses, categories or bank accounts.
3. Choose the file and press **Import**. The file is checked as a whole: if any row has a problem (missing name, duplicate vendor code, bad email, wrong date, Tolerance outside 0 to 100, a contact for a vendor not on the Vendors sheet) **nothing is imported** and every problem is listed.
4. A vendor already in the system is **skipped**, never overwritten or duplicated. The older single-sheet file still works.
5. You get a summary: vendors created, contacts, addresses, categories and bank requests. New vendors are **Drafts**; bank accounts become **requests** that another approver must accept. Without bank rights, bank rows are skipped with a note.

Only Admin can delete a vendor. The Store's own supplier list (**Store, Purchase Setup**) is separate and unchanged.

**Admin's Vendors screen has the same Export Excel and Import Excel.** Open **Admin, Booking Setup, Vendors**: press **Export Excel** to download every vendor, or **Import Excel** then **Download Template** to upload new vendors. The file format and rules are exactly the ones above. **Vendor Options** (below) is one button away on the same screen.

**Vendor Options (Admin).** Open **Booking Setup, Vendor Options**. Three lists are shown: **Item Types**, **Incoterms** and **Ship Modes**. To add a choice, type it in the box of that list and press **Add** (a name already in the list is refused). To remove one, press **Delete** beside it. Deleting a choice does **not** change vendors that already use it: they keep their value, it still prints on their PO, and it still shows on their own form. The new choices appear at once on the vendor form and on the booking PO preview (Incoterm, Ship Mode).

### 2.2a Create a BOM on screen (no Excel needed)

You can make a style's BOM directly in the system.

**Open it:** open the style (**Style Library** or **Style Status**, then **View Status**) and press **Create BOM**. Once the style has a BOM the button says **Add to BOM**.

**1. Order lines.** One line for each colour and customer PO of the style:
- **GMTS color**, **Customer PO**, **Ship date**
- **Garment qty** (required): the quantity of that order line. The material quantity is worked out from it.
- **Child style** (only if the style has child styles): choose which child this line is for.
- **Add Order Line** adds a row, **Remove** takes one away. If the style already has order lines they are filled in for you, so you can add more materials without typing them again.

**2. Materials.** One line for each material:
- **Type** (SHELL, TRIMS, LINING and so on), **Description** (required), **SAP code**, **Material color**, **Unit**
- **Consumption** (required) per garment, and **Wastage %** if there is any.
- **Add Material** adds a row.

**3. Create BOM.** Under the buttons the page says, for example, "3 order line(s) x 4 material(s) = 12 BOM line(s)": **every order line gets every material.** (The limit is 500 BOM lines at once; the number turns red above that.)

**What happens next**
- The lines go into the Workspace like any imported BOM, in one file per buyer and season called "BOM [buyer] [season] (created in the system)". Formula columns such as consumption with wastage and **Materials to be ordered** are calculated for you.
- The style then appears in **Style Status** with its orders and materials, and you can **Submit for Approval** (section 2.6).
- A material that is already on an order line is **never added twice**. If you press Create BOM again with the same lines and materials you are told "Nothing was added".
- To change a line that already exists, use the Workspace (the file named above), not this screen.
- If a Workspace column does not exist, or your role may not edit it, you are told which one at the top of the page and after saving. The rest is still saved.
- If a BOM was already approved and you add material, it shows **Changed after approval** and must be approved again.

**Save typing: copy an earlier BOM, and let the system suggest materials**

*Start from an earlier BOM.* At the top of **Create BOM**, the box **Start from an earlier BOM** lists this buyer's styles that already have a BOM (this style too, for example to copy one colour's materials to another colour).
1. Choose the style, and, if you want only one colour or PO, choose it in **From**. The default is all its order lines, with a material that appears on several lines counted once.
2. Press **Copy Materials**. The **Materials** table below is filled with the type, description, SAP code, material color, unit, consumption and wastage of that BOM. **It replaces anything you had typed in that table.**
3. Check the consumption and wastage (they may differ this season), add your own order lines, and press **Create BOM**. Nothing is saved until you press it.

You can only copy from a style of the **same buyer**.

*Suggestions while you type.* In the **Description** or **SAP code** of a material, type two or more letters. The system offers materials this buyer has used before (from every BOM made or imported so far; there is no list to maintain). Choose one and the empty boxes of that row are filled: type, SAP code, color, unit, consumption and wastage as they were last time. **Anything you already typed is left alone.** If the same material was used twice, the newest figures are offered.

Use the Excel import (section 2.2) when the buyer sends a ready file; use this screen when you build the BOM yourself.

### 2.2b Consumption Master (standard materials, fill the BOM faster)

The Consumption Master keeps the **standard materials, consumption and wastage of a product group** (for example Jacket), so you do not type the same materials for every style.

**Open it:** left menu, **Consumption Master**.

**Add a material:** choose the **Buyer** (Admin may choose **All buyers**), type the **Product group** (leave empty if it applies to every group), the **Description**, and the **Consumption**. Wastage % is optional. Press **Add Material**.

**Change or remove:** edit the figures on the line and press **Save**, or press **Delete**. Lines for **All buyers** can be changed by Admin only.

**Learn from an existing BOM:** under **Add a material**, choose a style that already has a BOM and press **Add Its Materials**. Its materials are copied for that buyer and the style's product group. Materials already there are not added twice. Set the style's product group first, otherwise they apply to every style of the buyer.

**Use it:** in **Create BOM** press **Fill from Consumption Master**. The Materials table is filled with the master's lines for the style's product group (the buyer's own line wins over an All-buyers line). **Nothing is saved yet.** Check every consumption and wastage, remove or add materials, then press **Create BOM** as usual.

The system **proposes, you decide**: it never makes a BOM without your pressing Create BOM. Management can read the master but not change it.

### 2.3 Style status (how far each style has come)

**Open it:** **Style Library**, choose the season, press **View Status** on a style. (Or from **Style Status**, section 2.4.)

**What you see** (from top to bottom)
- A red or yellow bar if materials are late or due to be ordered soon.
- Cards: order lines, order quantity, number of materials, and how many are **Ordered, PI received, Paid, Received, Issued**. The percentage is shown next to the name, for example "Ordered · 61%".
- **Pre-costing** and **BOM approval** side by side (sections 2.7 and 2.6), then **Follow-up** (section 6).
- **Child style** buttons narrow everything to one child style.
- **Orders:** one line per color and customer PO, with ship date, quantity and how many materials are ordered or received.
- **Materials:** every material of the style with its PO, vendor, PI and payment status, received quantity, and its **Stage**. Use the search box or the stage list to find a material.
- **Order Changes:** every change to the order columns (ship date, PO, colour, BOM quantity, consumption and the like) made in the Workspace: when, who, which colour / PO, the old and the new value. A change saved on several material lines at once shows once ("on 9 material lines"). Which columns count is set by Admin (**Show in Order Changes** on Excel Header Control). **The Store is told:** when a merchant saves a change in one of these columns, every Store user gets a notification "Order changed" naming the style and the columns, once per style per save, so receiving and issue are not done against an old figure. The Store roles are the ones Admin put under the Store department. Only Store users who can open the **Workspace** get it.

**Who is told about Workspace files.** The alerts "New file uploaded", "Rows added to a file" and "File updated by merchant" go only to people who can open the **Workspace**: Admin, Accounts, Commercial, Supply Chain, and Store or Management users who have Workspace access. A user who never works in the Workspace (for example a purchaser who only does Comparative Statements and POs) does not get them. To give someone these alerts, give them Workspace access (**Admin, Users**, open the person, **General Stock**, **Workspace, View**).

**Stage means the furthest step the material has reached:**

| Stage | Meaning |
|---|---|
| Not ordered | No PO yet |
| Ordered | A PO exists |
| PI received | The supplier's PI has arrived |
| Paid | The PI is paid |
| Received | Material has arrived in store |
| Issued | Material has been issued to production |

**Red "Late" and amber "Due soon"** appear only on material that is **not yet ordered**, using its "order to be placed by" date: Late if that date has passed, Due soon if it falls in the next 14 days.

These figures come from the same Workspace columns the other departments fill in. If a number looks wrong, check the Workspace row for that material.

### 2.3a Size breakdown (colour x size)

**Open it:** open the style, then **Size Breakdown** on the **Orders** box.

1. **Choose a size set** (the sizes this style comes in) and press **Use Size Set**. If the buyer's sizes are not there yet, type a **New size set name** and the **Sizes** separated by commas (for example `XS, S, M, L, XL` or `0, 2, 4, 6, 8`) and press **Add Size Set**. A size set belongs to the buyer and can be used for all its styles.
2. The table has one row for each colour and customer PO of the style and one column for each size. Type the pieces per size.
3. **Size Total** adds the row up; **Difference** compares it with the order quantity (green "Matches", red when it differs).
4. Press **Save Size Breakdown**. If a row's total differs from its order quantity you get a yellow message naming the row; the figures are still saved.

The figures are kept by style, colour and PO, so they stay even when the Workspace file is re-imported. Management can open this page but cannot change it.

### 2.3b Size-wise BOM (consumption per size)

Use this when a bigger size needs more of a material than a smaller one, so one consumption for the whole order is not right.

**Open it:** open the style, then **Size-wise BOM** on the **Orders** box. You need the **Size Breakdown** filled first (section 2.3a).

1. Each row is a material of the style. **BOM cons. (incl. waste)** is the figure from the BOM.
2. Under a size, type the consumption for that size only if it differs. **Leave it empty to use the BOM figure.** Type the figure before wastage; the wastage of the BOM line is added by the system.
3. Press **Save Size-wise Consumption**.
4. **Size-wise need** is worked out size by size (pieces of the size x its consumption x wastage). **Workspace need** is the old figure (order quantity x BOM consumption). **Difference** is red when the size-wise need is higher, green when lower.

**Cost by size:** once a material has a size-wise consumption, the style's **Pre-costing** page shows a **Cost by size** box (section 2.7). It recalculates the matching costing line for each size and shows the cost, the difference against the sheet and the margin, then the **average by pieces** weighted by the Size Breakdown. The costing line is matched to the BOM material by name, so name them alike; a material with no matching line is listed in yellow. The costing itself is not changed.

A colour or PO that has no size breakdown is counted the old way, and the row says how many lines were counted so. This page does **not** change the Workspace, the PO or the BOM approval; use the Difference to decide what to book. Management can read but not change.

### 2.4d Analytics (order value, margin, win rate)

**Open it:** left menu, **Analytics**. Read-only; you see your own buyers (Admin and Management see all).

- **Order value by buyer:** for each buyer and currency, the number of styles, pieces, **order value**, **cost**, **profit** and **margin**. Choose one buyer in the filter to see the same by **season**.
- **Styles, lowest margin first:** the first place to look when a margin is thin (red when negative, yellow under 10%). Press the style number to open it.
- **Quotations won:** per buyer, open, won and lost inquiries and the win rate (section 2.1a).

**How the money is worked out:** pieces are the style's order lines (a colour and PO repeated in two files counts once). Price and cost are **per piece from the style's latest final buyer pre-costing** (a dozen sheet is divided by 12). They are **estimates** until the order is closed. Styles with no final costing and quoted price are not in the money columns; the yellow message says how many pieces they hold. Different currencies are never added together.

Capacity (can the factory take the order) is not shown yet.

### 2.4 Style Status: a whole season at a glance

**Open it:** left menu, **Style Status**. Merchandising, Admin and Management can all open it. It is for watching progress; nothing can be edited here.

**Seasons list.** Choose a **buyer** (or leave "All buyers"). Each season shows how many styles, order lines and materials it has, bars for **Ordered** and **Received**, and the number that are **Late**. Press **View Season**.

**Season page.** Every style of the season in one table, with bars for **Ordered, PI received, Paid, Received, Issued**. Click the style number (or **View Status**) to open it. The product group is shown under the style number and the number of order lines under the order quantity. The styles that need attention (most **late**, then most **due soon**) are listed first. Press **View Status** on a style to see its materials one by one (section 2.3).

The cards at the top are the totals of the whole season. The red or yellow bar warns about materials that are not ordered yet and are late or due soon (same rule as in 2.3).

If a season shows "No orders linked", import the buyer's Excel with that season code first (section 2.2).

### 2.4e Meetings (order progress meetings and their actions)

Keep the minutes of buyer and internal order meetings in one place, and make every agreed action a task with an owner and a date.

**Open it:** left menu, **Meetings**. Filter by buyer.

**Record a meeting:** press **New Meeting**. Fill the **Title**, **Date**, **Buyer**, and if the meeting was about one style its **Style no.** (it must exist in the Style Library for that buyer). Write who **Attended**, the **Minutes**, and the **Next meeting** date. Under **Actions** type each action, choose **Given to** and the **Due** date, press **Add Action** for more rows, then **Save Meeting**. Rows with an empty action are ignored.

**What happens to an action:** it is a normal **follow-up task** for that person: it is in their **Follow-ups** list, they get a message, the 08:30 reminder counts it, and a long-overdue one goes to the supervisor (section 6.4). The person presses **Mark Done** on their list, and the meeting page shows "done / total". The person must be able to see the buyer.

**Later:** open the meeting to correct the minutes, or add more actions. **Delete Meeting** removes the minutes; the actions stay on people's lists.

Merchandising and Admin record meetings for their buyers; Management can read them.

### 2.4a OCR Summary (no more hand-made pivots)

**Open it:** left menu, **OCR Summary**. Merchandising, Admin and Management can open it; you see only your buyers.

1. Choose a **Buyer** (or All buyers) and, if you want, a **Season**.
2. Pick a tab:

| Tab | One row per | What it shows |
|---|---|---|
| Contract Summary | Order line (style, colour, contract / PO) | Ship date, order qty, materials, % ordered / PI received / paid / received, late materials |
| Material Summary | Material (name, colour, unit) | BOM qty, ordered qty, (short) / excess, received qty and %, lines not ordered yet, vendors |
| Payment Summary | Supplier | POs, PIs, lines without PI, PI amount, paid, pending, next payment due (red if past) |
| Clearance Summary | BL / AWB (ordered material not yet received) | Ship mode, forwarder, suppliers, ETA, committed in-house, arrival status |

3. Press **Download OCR Excel** for the workbook: a **Database** sheet (every material line, every column you may see) plus the four summary sheets. When one buyer is chosen and a column matching is saved for that buyer (Import Buyer Excel, Step 2), the Database sheet starts with the buyer's own columns in the buyer's order and titles.

Good to know: a PI repeated on several lines is counted once in the Payment Summary. (Short) / excess counts only lines that have an ordered quantity. Columns are found by their name, so if a buyer's sheet has no ETA column, the ETA shows "—".

### 2.4a1 Buyer Orders (customer PO register and approval)

One card for each customer PO of a style. Quantity, colours and ship date are shown from the workspace (change them there, as before). The card keeps what the workspace does not hold, and the approval.

**Open it:** open the style, then **Buyer Orders** on the **Orders** box.

**On each card:**
- **Colours, Order qty, Size total, Ship date** are read-only. **Differs** appears when the Size Breakdown total is not the order quantity.
- Fill **Destination**, **Contract / L/C ref.**, **Quotation** (choose one of the style's final costings) and **Remark**, then press **Save**.
- Press **Send for Approval** when the PO is ready. Admin, Management of the buyer and a Merchandising department head are told. The person who sent it does not approve it, unless nobody else could.
- An approver presses **Approve**, or writes a comment and presses **Return**. A returned order shows the reason; correct it and send again.
- If the quantity, a colour, a ship date or a size figure changes after approval, the card shows **Changed after approval**. Send it for approval again.

Management can read and approve but not edit.

**Stopping Supply Chain until the order is approved (Admin).** On **BOM Approvals**, the Settings box has a switch **Supply Chain cannot generate a PO until the buyer order (customer PO) is approved**. It is off by default. When it is on, Supply Chain cannot generate a PO for a customer PO that is not **Approved** on Buyer Orders, or that **changed after approval**, and sees the reason. This includes orders that were never sent for approval, so switch it on only after the open orders have been approved. Rows that are not linked to a style (older files) are never blocked. Buyer Orders shows a blue note while the switch is on.

### 2.4b Samples

**Add a sample:** open the style, in the **Samples** box choose the **Sample type**, and if you want the child style, **Colour**, **Size**, **Qty** and **Needed by** (the buyer's date). Press **Add Sample**.

**Update it:** press **Update** on the sample, change the **Status**, **Sent date**, **Courier / AWB** or **Buyer comment**, press **Save**.

| Status | Meaning |
|---|---|
| Requested | Asked for, not started |
| In progress | Being made |
| Sent to buyer | Sent (the sent date fills in by itself if left empty) |
| Approved / Approved with comments / Rejected | The buyer's verdict |

- A sample not yet sent whose **Needed by** date has passed shows **Late** in red.
- The buyer comment gets today's date when you type it.

**All samples:** left menu, **Samples**. Every sample of your buyers, late ones first; filter by buyer, status (default: open ones) and type. Press the style number to open the style.

**Sample types:** at the bottom of the Samples page. Press a type to switch it off (not offered for new samples) or on; type a **New sample type** and press **Add Type**. Proto, Fit, Size Set, PP, Photo, TOP and Shipment are there to start with.

Management can see samples but not change them.


**Tag ID.** Every sample gets a Tag ID when it is added, for example **SMP-26-0012**. Write it on the physical tag so the sample and the system can always be matched. It is shown under the sample type everywhere and never changes. Samples that already existed received one too.

**History and rework.** Press **History** on a sample to see every step: each change of status and each new buyer comment, with the date and who recorded it. A sample the buyer **rejected** or **approved with comments** counts as **sent back**; the list shows "Sent back 2x" under the status. When you press **Save** on an update, the system adds a history line only if the status or the buyer comment is new, so saving the same thing twice adds nothing.

**Buyer Comments (Lessons).** On the Samples page press **Buyer Comments (Lessons)**. It lists what buyers said when samples were sent back, newest first. Filter by buyer and search a word of the comment, a style number or a product group (capital letters do not matter). Look here before making the next sample for the same buyer. You see only your own buyers.

Not built yet for samples: ordering the sample materials, sample costing and SAM.
### 2.4c Documents (document bank)

Keep the style's papers with the style: tech pack, approved lab dip, PP comments, test report, buyer e-mail.

**Add a document:** open the style, go to the **Documents** box. Press **Choose file** (PDF, picture, Excel, Word, PowerPoint, text or zip; up to 15 MB). Type a **Title** if you want (otherwise the file name is used) and a **Category** (pick a suggestion or type your own). Press **Add Document**. For a PDF, press **View** to open it in a new tab, or **Download** to save it.

**Open a document:** press **Download** on its line. **Delete** removes it for good; ask before you delete a paper others may need.

Merchandising and Admin can add and delete. Management can download but not change. Only people who may see the buyer can open its documents.

### 2.5 When you change an order that already has a PO

If you change a field that a purchase order is built from (style, color, quantity, item and similar) and press Save in the Workspace, **Supply Chain is told at once**. They get a message such as "PO source changed: Qty on HB26FA0007. Regenerate before sending", and the PO shows **Source changed** until they regenerate it. If the PO is already in a payment request, the message says so. You do not need to phone them.

### 2.6 BOM approval

Before Supply Chain orders material, the BOM of a style is **checked and approved**.

```
Merchant submits  ->  Merchandising Head approves  ->  (Management approves)  ->  Approved
```

The Management step is optional; Admin switches it on (see below).

**Submit a BOM (Merchandising)**
1. Open the style (**Style Status**, then **View Status**).
2. In the **BOM approval** box press **Submit for Approval**. The style must already have its BOM (import the buyer's Excel first).
3. The Merchandising Head gets a message in the bell icon.

**Approve or return (Merchandising Head, then Management)**
1. Left menu, **BOM Approvals**. The red number is how many are waiting for **you**. Open **Waiting for me**.
2. Press **Open Style**, check the materials, then in the **BOM approval** box press **Approve**.
3. If something is wrong, write the reason in **Comment** and press **Return to Merchant**. A reason is required.
4. You cannot approve a BOM you submitted yourself, unless nobody else is able to.

**After it is returned.** The merchant fixes the BOM in the Workspace and presses **Submit Again**. Every step (who, when, comment) is kept in the history table of the same box.

**After it is approved.** The merchant and Supply Chain are told: "BOM approved and ready to order."

**If the BOM changes after approval.** Changing a material, quantity, consumption or order quantity after approval shows **Changed after approval** (red). It must be submitted and approved again. A BOM that was changed after it was submitted cannot be approved; return it instead.

**Status you will see**

| Status | Meaning |
|---|---|
| Not submitted | Nobody has asked for approval yet |
| Waiting for Merchandising Head / Management | Submitted, waiting for that person |
| Returned | Sent back with a reason |
| Approved | Approved and unchanged |
| Changed after approval | Approved before, edited since, needs approval again |

The **Season page** of Style Status shows this status for every style.

**Admin settings** (top of **BOM Approvals**, Admin only)
- **Second approval by Management**: adds the Management step.
- **Supply Chain cannot generate a PO until the BOM is approved**: when ticked, Supply Chain gets the message "The BOM of style 748268 is not approved…" if they try to generate a PO for an unapproved style. Both boxes are **off** until Admin ticks them, so nothing changes by itself. Styles that are not linked to an imported BOM (older files) are never blocked.

### 2.7 Pre-costing

Pre-costing is the **cost sheet of a style, before the order is booked**: what each part of the garment costs, and what is left of the price. It is an *estimate*. The BOM (sections 2.2 and 2.6) is the *actual* material list after the order.

**Open it:** open the style (**Style Status**, then **View Status**) and press **Open Pre-costing**.

**Two costings per style**

| Costing | What it is |
|---|---|
| **Buyer** | The price build-up you quote to the buyer |
| **In-house** | What the factory expects to spend |

Use the two buttons at the top to switch. When both exist, the page shows both margins side by side.

**Make a costing**
1. Press **Start Buyer Costing** (or In-house). The sheet starts with five rows: Fabric, Trims, CM, Overhead, Commission.
2. Choose the **Currency** and whether costs are **per piece or per dozen**. Type the **Quoted price**.
3. Under each **cost head** (Fabric, Trims and accessories, Embroidery / print, Washing, Testing / other, CM, Overhead, Commission) fill the lines: **Description, Qty, Unit, Wastage %, Rate**. The **Amount** is worked out for you: `Qty x (1 + Wastage %) x Rate`. For CM or Commission use Qty 1 and type the amount in Rate.
4. Press **Add Line** for more lines under a head, **Remove** to take one away. Empty rows are ignored.
5. The bar at the bottom of the page stays in view while you scroll. It shows the **Total cost** as you type, with **Save Costing** and **Finalize Revision** next to it. Press **Save Costing**. The cards at the top show **Total cost, Quoted price, Profit and Margin** (profit as a share of the quoted price).

**Finalize and revise**
- When the costing is agreed, press **Finalize Revision 1** (save first). A final revision **cannot be edited**.
- To change it, press **New Revision**. Revision 2 starts as a copy and is a draft until you finalize it. Old revisions stay as they were; the **Revision history** table at the bottom compares total cost and margin of every revision.
- Only one draft can exist at a time.

**Approval**
- Pressing **Finalize Revision** sends the costing for approval. The Merchandising Head (department admin), Management and Admin get a message.
- The approver opens the costing, writes a **Comment** if needed and presses **Approve Costing**, or **Return to Merchant** (a comment is required). The person who finalized cannot approve it themselves while someone else can.
- **Returned** puts the revision back to draft with the reason shown at the top; correct it and finalize again. The merchant is told either way.
- A revision finalized before approval existed shows **Not sent for approval** with a **Send for Approval** button.

**Pre-costing vs BOM**
Once the style has a BOM, the costing page shows each costed material next to the BOM material with the same name: the BOM consumption per garment (with wastage, times 12 for a dozen), the **PI rate** Supply Chain recorded, the BOM amount and the **Difference** (red = the BOM costs more than the costing). Costed lines with no BOM material say "Not in the BOM"; BOM materials nobody costed are listed as "Not costed".

**Who can do what.** Merchandising and Admin make and change costings. Management can open and read them. Other roles cannot.

The **Season page** of Style Status shows the **Margin** of each style's latest *final* buyer costing.

### 2.7a Costing templates (start a costing from a ready sheet)

A costing template is a **ready cost sheet** for a product group, with the usual lines, quantities, wastage and rates, so you do not type them for every style.

**Make one:** left menu, **Costing Templates**, **New Template**. Choose the **Buyer** (Admin may choose **All buyers**), type the **Product group** (empty = every group), the currency and whether costs are per piece or per dozen, then add the lines under their cost head and press **Save Template**. **Active** switches it on or off.

**Or save one from a costing:** open a style's Pre-costing, go to **Save as template** at the bottom, type a name and press **Save as Template**. It copies the lines, rates, currency and basis of the saved sheet (not the quoted price). Press Save on the costing first if you changed it.

**Use one:** on a style that has no costing yet, **Start a template** shows the templates that fit the style, best first (the buyer's own for the style's product group, then the group's for every buyer, then general ones). Choose one, or **No template (standard rows)**, and press **Start Buyer Costing**. The amounts and the total are worked out for you; change any line as usual.

The lines are **copied**: changing or deleting a template later never changes a costing already made. Lines for **All buyers** can be changed by Admin only. Management can read the templates.

Post-costing of materials is built (section 2.7b); full post-costing (CM, overhead, shipped quantity) is not.


### 2.7b Post-costing (what the materials really cost)

Pre-costing is the estimate. Post-costing looks at what actually happened. **Material post-costing** compares the material cost of the style's **final buyer costing** with what Store has received and issued.

**Open it:** on the style page press **Post-costing** (Orders box), or on the Pre-costing page.

**The four figures at the top:**
- **Material budget:** the material cost of the latest final buyer costing, per piece, times the order quantity (a dozen sheet is divided by 12).
- **Received:** every goods receipt (GRN) of the style's materials: received quantity times the unit price Store booked. Shown with the share of the budget.
- **Issued to production:** bulk issues, valued at the average price that material was received at.
- **Bought, not issued (in stock):** received minus issued. Money tied up in material that has not been used.

A green or red note says how far the material bought so far is below or above the budget. **Below is normal while the order is still being received.** Under it, **By material** lists each material with its received and issued quantity and value. Yellow badges warn about a material **received with no price** (its value counts as zero; add the price on Material Receiving) or **issued but never received** against this style.

**What this page does not know yet:** CM, overhead, commission, claims and the quantity actually shipped are not recorded in the system, so the real **profit** of an order cannot be worked out. Prices on receipts have no currency; they are taken to be in the costing's currency. Management can read the page; it changes nothing.

---

## 3. Supply Chain

### 3.0 Supply Chain dashboard

**Open it:** log in as Supply Chain; the dashboard is the first page.

It shows every material line of your buyers' orders, from booking to arrival. The numbers come from the BOM workspace columns Supply Chain fills in, and from the same reading as **Style Status**, so both pages agree.

**Tiles (top row)**
- **Booking Pending**: material with no PO yet. The red line says how many are past their *Order to be placed by* date.
- **PI Pending**: a PO is placed but the PI is not received.
- **Payment Pending**: the PI is received but the payment is not done. The red line counts those past *Payment Req'd Date*.
- **In Transit**: shipped (an *ATD* is filled) but not yet arrived (no *ATA*).
- **Arrival Overdue**: not arrived and *Committed ETA* has passed.
- **PRA Pending**: payment requests waiting for check or approval.

**Extra column on the PRA sheet (Admin).** Some buyers need one more column, for example **Consolidator PI**. Go to **Admin > Payment Requests > PRA Extra Columns**, type the column name, choose **All buyers** or one buyer, pick the **Workspace column** that holds the value, and press **Save column**. The column appears right after **PI No.** in the PRA preview, the PDF and the Excel download for that buyer's PRAs. The value is read from the Workspace row of each line (the same value is shown once if several lines merge). Untick **Active** or press **Delete** to stop showing it. **Who can do this:** Admin and Supply Chain users. Both find it as the **PRA Extra Columns** tab of **Payment Requests**, and on every PRA preview page there is a small **Add column** link above the totals. **To add Consolidator PI:** (1) open the page; (2) type *Consolidator PI* as the column name; (3) choose **All buyers**, or one buyer; (4) in **Workspace column**, pick the Workspace column that holds the consolidator's PI number (if that column does not exist yet, ask Admin to add it in the Workspace first); (5) press **Save column**; (6) open the PRA preview again. The new column shows right after **PI No.**

**Chips (second row)**: late bookings, bookings due in 14 days, arrivals due in 7 days, order lines, booking POs generated, emails sent.

**Charts**
- **Material Pipeline**: how many material lines are at each stage, with the share booked, PI received, paid and received.
- **Open Work by Buyer**: booking, PI and payment pending lines for each buyer.
- **Arrivals by Committed ETA**: lines still to arrive, by month. The red bar is overdue.
- **Waiting on Vendors**: the eight vendors with most lines ordered but not received.

**Lists**: **Late Bookings**, **PI Pending** (oldest PO first) and **Arrival Overdue** show the eight worst lines. Fill the missing columns in the **Workspace** and the line leaves the list.

**Good to know**
- A line counts as arrived when an *ATA* is filled or the store has received it.
- If a column is empty the line is simply not counted in that step: for example no *Committed ETA* means it never shows as overdue.
- If you are assigned to some buyers only, you see those buyers' orders and files with no buyer.
- "No order lines are linked yet" means Merchandising has not imported a BOM yet.


- **Merchant changed an order:** you get a message (bell icon) and the PO shows **Source changed**. Open the PO and use **Regenerate** before sending it to the supplier.
- **BOM not approved:** if Admin has switched the gate on, you cannot generate a PO for a style whose BOM is not approved. You are told which style. Ask Merchandising to get it approved (section 2.6). You are told when it is approved.
- **You raise a PO or a payment request (PRA):** the Workspace columns PI Status, PI Amount, Payment Required Date, Payment Status and order status update **by themselves**. Nobody has to press Save in the Workspace.

### 3.1 PO Generate: the pending list

**Open it:** left menu, **PO Generate**, tab **Pending Preview**.

**One row is one booking.** Source rows that will go on the same PO are shown as one row:
- Rows with a **SAP Code**: the same vendor and the same SAP Code (styles and buyers may differ).
- Rows without a SAP Code: the same buyer, season, IHOD (ship date) and vendor.

The row shows how many source rows it holds, up to three of their items, every style on the booking (up to five, then *+2 more*), and the total quantity (the stored **Materials to be Ordered** figures). A row that already has a PO is never merged.

**Same vendor, typed differently.** A vendor typed with an extra space, a line break, a full stop or in capitals (*Avery Dennison*, *AVERY  DENNISON.*) counts as one vendor. The filters, the list, the preview and the PO bring all its rows, for every buyer. A really different name (*Avery Dennison BD*) is still another vendor. The same goes for the other list filters.

**Two styles with different ship dates.** Without a SAP Code they are two bookings, so they show as two rows. To put them on one PO, tick both rows and press **Preview Selected**.

**Rows per page.** The list shows 25 bookings per page. Use **Rows** next to the search box to show 50 or 100. The total at the bottom counts bookings, not source rows, and a booking never appears on two pages.

**Why a page can have few rows.** If many rows have no vendor and no SAP Code, they merge into one booking per ship date. Fill in **Vendor Name** and **SAP Code** in the Workspace and they split into separate bookings.

**The Buyer filter** lists the buyers registered in the system that have files (for example ANNTAYLOR (WOVEN) and ANNTAYLOR (DENIM)), even when the sheets of both write the same name in the Buyer Name column. Files with no registered buyer are offered by the name typed in their Buyer Name column.

**Quick keyword search** looks only at what the list shows: buyer, season, vendor, SAP Code, style, PO number and the **item name** shown on the row. A word that appears only in another column (a long material description, a remark) does not bring that row in. Several words must all match. Only the rows that match are listed and added up, so a search for POCKETING shows POCKETING lines only. When you press **Preview** on a booking, the preview still holds every line of that booking, matching your search or not (the rules above decide which lines go on one PO). Fill in **Vendor Name** and **SAP Code** in the Workspace to keep different items on separate bookings.

**Who sees what.** The list and its filters (**Buyer**, **Season**, **SAP Code**, **Vendor**, **IHOD**) show only the buyers you are assigned to, plus files that have no buyer set. A booking never pulls in rows of a buyer you cannot see. If you still see a buyer you are not assigned to, that buyer's file has no buyer set: ask Admin to tag the file.

### 3.1a Materials Ordered, Booking Qty and PO status

- **Materials Ordered** (Workspace, Supply Chain column) fills itself with the **Materials To Be Ordered** figure. You can type a different quantity over it at any time. While you have not changed it, it follows Materials To Be Ordered if that figure changes.
- The **Booking Qty** on the PO (booking format) is taken from **Materials Ordered**.
- **Combine into one PO (toggle).** Above the list choose how lines are combined into one PO. It applies to the list, the preview and **Generate PO** together.
  - **Item-wise (vendor + SAP code)** is the default. Lines with the same vendor and SAP code become one PO, even for different styles, buyers or seasons. If a line has **no vendor yet**, lines of the **same item and description** are combined instead, so you can fill the vendor in once on the PO. Inside the PO, lines are listed item by item (for example all TC POCKETING 110X76 together, then TC POCKETING 96X72).
  - **Strict match (buyer, season, IHOD, vendor, SAP)** combines lines only when **all five** are the same. If any one differs, they stay in separate POs.
- **Material Order Status** shows **PO Pending** until a PO number exists. When you press **Generate PO**, the **Material PO Number** and **PO Date** (today) are written to every line of that PO in the Workspace, and the status changes to Short PO Qty, PO Raised or Excess Qty PO by comparing Materials Ordered with Materials To Be Ordered.
- **Size on the PO / WO / Booking format.** The **Size** column shows the line's **Material Size**. When the workspace has no Material Size for that line (a tape, an elastic or a fabric is often sized by its width), it shows the **Width** from the workspace instead (for example 2 1/4"). It reads N/A only when both are empty. This applies to the preview and the printed PDF; the Excel keeps its separate Size and Width columns.
- **Who may re-generate (revise) a PO.** Admin, always. A Supply Chain user only when Admin has allowed them on that PO. Admin opens **Admin, PO Generate Control, Generated**, presses **Control** on the PO, sets **Edit Permission** to **Only authorized Supply Chain users**, picks the users under **Authorize Supply Chain Users For This PO** and presses save. (**All users can edit** lets every Supply Chain user with access to the buyer do it; **Admin only** lets nobody else.) The picked user then sees a **Re-generate PO** button on that PO's page (**Supply Chain, PO Generate**, open the PO). It opens the PO ready to edit: change the attention, address, e-mail, incoterm, items, notes and the other fields if needed (the latest workspace data is loaded), then press **Re-generate PO** and confirm. That makes the next revision (R-1, R-2 and so on); the History shows who did it. **Cancel** leaves the PO as it was. A PO Admin has not set up this way, or one set up before this rule, can be re-generated by Admin only. A **lock** on the PO still stops the user it applies to. Editing the PO's fields, completing it and deleting it stay with Admin.

- **Save Draft.** Press **Save Draft** in the preview. A green message confirms it. All your drafts are listed in **Saved Drafts** at the top of the PO Generation page: press **Open** to continue the booking, or **Delete** to remove it. A draft disappears when its PO is generated.
- **Highlight a line.** In the **PO lines** panel, press **Highlight** on any line to mark it in yellow on the PO sheet, the print/PDF and the Excel. Press again to remove the highlight. Highlighting is optional and only for lines you choose.
- **Fix a quantity from the PO.** Above the PO sheet, a **PO lines** panel (web view, not printed) lists every line with an **Edit in Workspace** button (and **Remove**, in a preview). The PO sheet itself stays exactly as the final PO. It opens the Work Sheet in a new tab showing only the source rows of that line, so you can change **Materials Ordered** and press **Save Changes**. Use **Show all rows** to go back to the whole sheet. For a generated PO, the button shows the rows that carry that PO number. Re-open or re-generate the PO to see the new quantity. To fix several lines together, tick them (or **Select all lines**) and press **Edit selected in Workspace**: one Work Sheet tab opens with all those rows.
- **Excel-style filters on the pending list.** Season, SAP Code, Vendor, **Style**, **Material Color**, **GMTS Color** and **Size** each let you tick several values (for example two SAP codes and three colours at once). Click the box, tick the values you want (type to search), and the list reloads. Each choice shows as a small chip with an x to remove it; the clear button empties the box, and **Reset** clears every filter. Use these when on- **Freeze columns on the Work Sheet.** Every column heading on the Work Sheet has a small **pin** button (point at it to see "Freeze column"). Press it to keep that column on screen while you scroll sideways (for example freeze **GMTS Color Name** to match it with **Materials Ordered**). You can freeze several columns; press the blue pin again on that column, or **Unfreeze all** in the toolbar, to release them. The Row number column is not frozen. Your choice is remembered on your browser.
e vendor has many lines.
- **Same material = one line.** Rows with the same style, SAP code / article, item, description, colour, size, width, fabric CW and UOM are shown as a single PO line with the quantities added up (remarks are joined). A different colour, size or unit stays on its own line. This also applies when you open an older PO. **Remove** on a merged line takes off all the rows it holds.
- **Color on the PO is the Material Color.** The **Color** column of the PO takes the Work Sheet's **Material Color** (for example White elastic for a Gallant Green garment). **GMTS Color** is used only when Material Color is empty. A PO made before this rule still shows the garment color, and **Admin > PO Generate Control** marks it **Changed**. Open that PO and press **Re-generate PO**: every line gets its Material Color and the PO number stays the same. If one old line held two material colors, it becomes one line per color with its own quantity.
- **Lines with 0 are never booked.** If a line's **Materials to be Ordered** (Booking Qty) is 0, it is left off the PO. The preview says how many such lines were left out, and they stay in the pending list with no PO number, ready for a later booking. If every line of the group is 0, no PO is made and the screen says "Nothing to book".
- **Taking a line off a PO.** In the booking preview, each line has a **Remove** button (shown when the PO has more than one line). A removed line is struck through and the Grand Total updates; press **Undo** to put it back. When you press **Generate PO**, removed lines are not on the PO and are not given its number: they stay pending for another booking. At least one line must stay on the PO.
- **Bill To / Ship To by buyer.** In **Edit Preview**, **Consignee / Bill To** and **Delivery / Ship To** each list the saved places for this buyer (plus places open to all buyers). A new PO starts with the buyer's own Bill To already filled in (the first by Sort Order if there are several); if the buyer has none, the first Bill To saved for **All buyers** is used, and if there is none at all the box is empty. Ship To is filled in only when the buyer has exactly one saved Ship To; otherwise choose it. Choose another one to replace the box. POs already made keep their own addresses. To save a new place for this buyer, use **Save this as a new Bill To** (saves the address you typed) or **Add new Bill To / Ship To** (title and details), then it is selected for you. Admin can also add, edit, filter and delete them at **Admin > Booking Setup > Bill To / Ship To**. The Humana Apparels address that used to be fixed on every PO is now a normal Bill To for **All buyers** in that list, so it can be edited or deleted there.
- **Managing Bill To / Ship To (Supply Chain).** Open **PO Generate > Bill To / Ship To** in the side menu. Add a place with its buyer (or All buyers), type (Bill To or Ship To), title and address; use **Edit** or **Delete** on any row, and the filter to find a buyer's places. They appear in the booking preview for that buyer. If your account is limited to some buyers, you see and change only those buyers' places; places for **All buyers** are marked **View only**, because they are used on every buyer's PO. If the address starts with the same company name as the title, the PO (preview, print, PDF and Excel) shows the name once.
- **Save & Preview.** After you open **Edit Preview** and change vendor, booking details, units or instructions, press **Save & Preview**. Your changes are saved: vendor name, contact, e-mail, address, incoterm and ship mode update the vendor record, new units join the UOM list, and instructions ticked **Save as suggestion** join the suggestion list. The preview is redrawn so you can check it. No PO number is made yet; press **Generate PO** when you are happy.
- **Changing a line's UOM.** In **Edit Preview**, the **Line UOM** section starts with **Same unit for all lines**: pick or type a unit and press **Apply to all** to set every line at once, then change any single line if it differs. Pick a unit from the dropdown (Pcs, Mtr, Yds, Kg and so on) or type a new one. When you press **Generate PO**, a new unit is remembered and appears in the dropdown next time. Admin can tidy the list at **Admin > Vendor Options > Units (UOM)**.
- **Manual PO number (Admin switch).** Normally the PO number is made automatically. An Admin can allow your own number: **Admin > PO Generate Control > Manual PO number**, turn on **Allow manual PO number** and press **Save**. While it is ON, the booking preview shows **Manual PO No. (optional)** inside **Edit Preview** (Booking details). Type your number to use it, or leave it blank for the automatic number. A number that already exists is refused with a message. Turn the switch OFF to go back to automatic numbers only.
- **Select lines by style and colour.** When the PO has more than one style, pick a **Style** first in the PO lines bar: only that style's lines stay on the list, and the colour buttons count that style only. Then use the bar **Select by colour** shows one button per colour with its line count. Press a colour to tick all its lines (press again to untick), then use **Edit selected in Workspace**. **Clear** unticks everything.
- **Auto column width.** The PO sheet (preview and print) sizes every column by what it holds: short columns such as SL, Size or UOM stay narrow and a long Description or Style gets the room, so there are no big empty gaps. A heading is never cut shorter than its longest word.
- **Filtered list = filtered PO.** When you filter the pending list (Style, GMTS Color, Size and so on) and press **Preview**, the preview, the saved draft and the generated PO contain only the rows the filtered list shows, not the other lines of the same vendor / SAP code. Clear the filters first if you want the whole group in one PO.
- **Remove many lines at once / keep only some styles.** In **PO lines**, tick lines (use **Style** and **Select by colour** to pick them quickly; ticks stay when you change the Style). Then press **Remove selected** to take them off the PO, or **Keep only selected** to take off everything that is not ticked (for example: tick all lines of two styles, press Keep only selected). Removed lines stay pending, not booked. **Restore all removed** puts them all back; a single line can also be put back with **Undo**. The Sub Total rows in the preview refresh when the PO is generated.
- **PO Format by item (Drawcord, Zipper and similar), optionally by supplier.** Go to **Supply Chain > PO Generate > PO Format**. Add a format: type a name, then pick the **Item** (for example Drawcord) from the list. You may also pick a **Supplier** to make the format apply only to that supplier; a format with both beats a format with the item only, which beats a supplier-only format. A format needs at least an item or a supplier. The supplier list (it is fetched from the Work Sheet vendors and the Supplier master; you can also type one). It must appear in the TO name of the PO. Then you can: (1) tick **Separate Size and Length columns** - a description like "same as GN1681 102- 154cm" then prints Size 102, Length 154cm and the description keeps "same as GN1681"; (2) rename any table column or top-of-sheet label (for example Size to Waist); (3) add up to 4 extra columns (same text on every line) and up to 6 extra header rows (for example PI NO). The format is used in the preview, the print and the Excel download. Suppliers without a format keep the standard PO sheet. Changing a format also changes how older POs of that supplier print.
- **Line order in the PO.** Lines are grouped colour by colour (colours in the order of your Work Sheet). Inside a colour they follow the size in the description (44, 46, 48 ... or 44-133cm). Each colour with two or more lines ends with a **Sub Total** row (Booking, PP and Total Qty) in the preview, print and Excel; the Grand Total stays at the bottom.
- **Save Draft.** Press **Save Draft** in the preview. A green message confirms it. All your drafts are listed in **Saved Drafts** at the top of the PO Generation page: press **Open** to continue the booking, or **Delete** to remove it. A draft disappears when its PO is generated.
- **Change the number of a PO that is already made (Admin).** Go to **Admin > PO Generate Control** and press **Open** on the PO (or press **Control** in the list). On the PO page, type the new number in the **Change PO number** box and press **Change PO No.** Confirm the question. The new number replaces the old one in the PO, the PO list and the Work Sheet rows of that PO, and the change is written in the PO history. A number that already exists (any capital/small letters) is refused. A locked PO must be unlocked first.

### 3.x Attaching documents to a payment request (PRA)

When you press **Create PRA** on the preview screen, the box has a **Supporting documents (optional)** field.

1. Click **Choose files** and select the PI copy and any other related files. You can pick up to 10 files (PDF, image, Excel, CSV or Word), 10 MB each.
2. Press **Create PRA**. The files are saved with the request.
3. Everyone who reviews the request (Merchant, Accounts, Commercial, approvers) sees a **Supporting Documents** box on the request page. Press **View** to open a PDF or image in a new browser tab without saving it, or **Download** to save the file.

**Resubmitting a rejected PRA.** In **My PRA Status**, press **Resubmit**. The box lists the documents already attached: tick **Tick to remove** on any you want to drop, and use **Supporting documents** to add new or corrected files (for example an updated PI copy). Then press **Resubmit**.

### 3.x Supplier Delivery (who is late)

**Open it:** left menu, **Supplier Delivery**. It is read-only and changes nothing; use it each morning to decide whom to call.

**Where the dates come from.** For every generated PO the system takes the **promised date** from the PO's workspace row: **Committed In-house**, else **Committed ETA**, else **Committed Ex-mill** (the first one that is filled). A PO counts as **delivered** when **Actual In-house** is filled, or when Store has received **98% or more** of the PO quantity (the delivery date is Actual In-house, else the date of the last receipt).

**Each PO line is one of:**
- **Overdue:** not delivered and the promised date has passed. It shows how many days late.
- **No date given:** not delivered and nobody entered a promised date. Ask the supplier and fill it in.
- **Open, not due yet.** A line that has had part of the quantity shows "partial".
- **Delivered on time** or **Delivered late** (and how many days).

**The tiles** count overdue lines, lines with no date, open lines and the percentage delivered on time. **Suppliers** lists each supplier with PO lines, delivered, overdue, no date, open, the on-time percentage and the average days late; the ones with most overdue lines come first. Press a supplier to see its lines, or choose what to **Show** and search a supplier, PO number, style or item. **View PO** opens the booking PO.

You see only the POs of the buyers you hold. Management and Admin can read it too. To fix a date, change it in the workspace or on **Inbound Shipments** (the shipment writes Committed ETA and in-house dates to the PO).

## 3a. Commercial

### 3a.1 Inbound Shipments (imported material by BL / AWB)

Record each import shipment once, with its route and dates and the POs it carries, instead of typing the same shipment details in many workspace lines.

**Open it:** left menu, **Inbound Shipments**. The tiles show how many are planned, in transit, arrived, cleared and past their ETA (press a tile to filter). Filter by status, mode or search a shipment number, BL / AWB, container, forwarder, vessel or port.

**Add a shipment:** press **New Shipment**, choose the **Buyer**, then fill what you know: **Mode** (sea, air, road, courier), **BL / AWB no.**, BL status, **Forwarder**, vessel or flight, container numbers, **port of loading**, **port of discharge**, country of origin, and the dates. Press **Save Shipment**. It gets a number such as SHP-26-0012.

**The status is not typed; it follows the dates:**
- no departure date yet: **Planned**
- **ATD** (left) entered: **In transit**
- **ATA** (arrived) entered: **Arrived**
- **Customs cleared** date entered: **Customs cleared**
- **Actual in-house** date entered: **In-house**
A shipment whose **ETA** has passed and that has not arrived shows **Late**. A later date cannot be before an earlier one (for example, cleared before arrived).

**Add the POs it carries:** open the shipment, type part of a PO number, vendor, style or item of that buyer under **Find a PO to add** and press **Add** (the PO quantity is filled in; change it if only part of the PO is on this shipment). One shipment can carry many POs and a PO can come in several shipments. **Remove** takes a PO off the shipment; the PO itself is not changed.

**The workspace follows:** when you save, the **BL / AWB no**, **Committed ETD**, **Committed ETA**, **Committed in-house** and **Actual in-house** columns of the PO's workspace row are filled, for the columns the workspace has (Admin names them on Excel Headers). A value that is already there is left alone; every change is logged like a manual edit.

### 3a.2 Clearance Summary

On Inbound Shipments press **Clearance Summary**. It shows what is not yet in-house **by port**, what is **arriving by expected week (ETA)**, the count by status, and three lists to chase: shipments whose **ETA has passed**, shipments that **arrived 3 or more days ago and are not customs cleared**, and shipments **cleared but not yet in-house**.

Commercial and Admin record shipments for the buyers they hold; Management can read them.

### 3.x2 Qty on the Pending PO list and the booking preview

The **QTY** column of the pending list is the **Booking Qty** (the *Materials Ordered* column) of every order the row combines, the same figure the booking preview prints in **Booking Qty**. When the orders carry a **PP Qty**, a small line under the quantity shows it, for example *+ 40 PP = 3000*, which equals the **Total Qty** at the bottom of the preview.

### 3.x2a Payment Requests: one page with tabs

Everything about payment requests (PRA) is on one page. The left menu has **one** entry for it, and the sections are **tabs** at the top. You see only the tabs you are allowed to use.

| Tab | Who sees it | What it is for |
|---|---|---|
| **Pending PI Payment** | Supply Chain | POs with a PI that still need a PRA. Totals and filters are here |
| **Payment Request List** | Supply Chain | Every PRA already made: view, PDF, Excel, print several together |
| **My PRA Status** | Supply Chain | Where the PRAs you made are now, and **Resubmit** for a rejected one |
| **Waiting for You** | Approvers | PRAs you can check or approve now. The red number is how many |
| **Old Process Approvals** | Approvers of older PRAs | PRAs from the old check-and-approve process |
| **PRA History** | Approvers and Admin | PRAs that passed through your step (Admin sees all) |
| **PRA Extra Columns** | Supply Chain and Admin | Add a column to the PRA sheet |
| **Manage Requests**, **Approval Steps**, **Approval Routing**, **PRA Approvers**, **PI / PRA Settings** | Admin | Setup and clean-up |

- **Supply Chain and Admin:** left menu, **Payment Requests**.
- **Merchandising, Accounts, Commercial and Management approvers:** left menu, **Payment Approvals**. The pages that make a PRA are not shown to you.
- In the filters, press **Advanced** for more choices. It stays open while one of them is in use.

### 3.x2b One PRA for several rows (any vendors)

On the **Payment Requests** page, the **Pending PI Payment** tab has a tick box on every row. The **Preview** button on a row makes a PRA for that one PO.

1. To put several rows in one PRA, tick them (the box in the heading ticks every row on the page). Ticks are per page. The vendors can be different.
2. A bar appears at the bottom of the screen with the number of rows, the number of vendors and the total. Press **Clear** to untick everything.
3. Press **Preview PRA** (it turns on when two or more rows are ticked). The preview shows a **Multi Vendor PRA** badge when more than one vendor is included.
4. Check the preview and press **Create PRA** as usual.

The rest of the approval, payment and documents work the same however many vendors the PRA has.

### 3.x2c Printing several existing PRAs as one sheet

To print PRAs that were already created (for example for different vendors) together, in the **Payment Request List**:

1. Tick two or more PRAs.
2. Press **Preview / Print Selected**. The screen shows one **Combined View** sheet in the normal PRA format with all their lines and the grand total.
3. Press **Print**, **PDF Preview** or **Excel Download**.

This is only a view for printing. Nothing is created, changed or closed, the PRAs keep their own numbers and approval, and the Combined sheet is not an approval document of its own. To get one new approval for several vendors, create a **Multi Vendor PRA** from the Pending PI Payment list instead (section above).

### 3.x3a One line per item on the PRA

On the PRA table (screen, PDF and Excel) every **item** of a style is **one line**. Lines of the same style, vendor, item name, PO and PI that differ only by colour or size (for example five *Size Label* lines) are combined: the item shows once, and **PI Amt, Budget and Saving are the totals** of those lines. **Style** is shown once, as a merged cell, for all the items under it. Different items, POs, PIs, styles or vendors stay on separate lines. The Grand Total is the same as before.

### 3.x2d Taking lines off a PRA (for example one vendor's) or cancelling it

If an order is cancelled after its PRA was created (say all of one vendor's items), take those lines off the PRA so they can be raised again.

1. Open the PRA (**View** in the Payment Request List). Any Supply Chain user who has access to the PRA's buyer sees **Manage Lines** and **Cancel PRA** at the top.
2. Press **Manage Lines**. The lines are grouped by vendor. Tick a vendor to select all of its lines, or tick single lines. The window shows how many lines and how much will be removed, and the new total.
3. Type the **Reason** (required) and press **Remove selected lines**.

What happens:
- The lines come off the PRA, its total, vendors and budget figures update, and they go back to the **Pending PI Payment** list, where you can create a new PRA for them (single or multi vendor) as usual.
- If the PRA had **already been checked or approved** at some step, it **starts again at step 2** (create, check, approve all over again) because the document changed. The earlier approvals stay in its history.
- If you remove **every** line, or press **Cancel PRA**, the PRA is closed as **Cancelled** and keeps its number and history.
- A **Lines Removed** box on the PRA lists who removed what, when and why.

Not possible: a PRA that is already **Completed** (payment recorded), a line whose Workspace row already has a **Pmt Doc No** (paid), and the older PRAs that are not on the departmental flow.

### 3.x3 Sales Contract on the PRA

The PRA shows **Sales Contract** under **Season**, on the screen, the PDF and the Excel. It is read from the Workspace **Sales Contract** column when there is one, otherwise from **Initial Contract Number** or **Contract Number**. If a PRA covers several contracts they are listed together. A PRA created before this change shows **-** until it is created again.

### 3.x4 PI Amt, Budget and Saving on the PRA

The three money columns at the right of the PRA table are, in this order: **PI Amt (USD)**, **Budget** and **Saving**. **Saving = Budget - PI Amt**. A negative Saving (the PI is above the budget) is shown with a minus sign and in red. A line with no budget shows **-** in Budget and Saving. The **Grand Total** row shows the Budget and Saving totals only when every line has a budget; otherwise those two cells stay blank, so a partial sum is never mistaken for a real budget. The screen, PDF and Excel are the same.

### 3.x7 Exporting the Workspace with everyone's updated data

On a Workspace file the top buttons are **Original** and **Export**.

- **Original** gives back the file exactly as the merchant uploaded it.
- **Export** downloads an **Excel file of the whole sheet as it is now**: every row, with everything Supply Chain, Store, Accounts and the other departments have entered since the upload, including the calculated columns. The heading of each column shows its department in brackets. Dates and numbers come out as real Excel dates and numbers, the heading row is frozen and has filters.

Export contains the columns you are allowed to see on the screen (the columns your buyer hides stay out unless you switched on **Show all columns**), and it always exports **every row**, even if you have a search or filter on. A file locked by Admin, or belonging to another buyer, cannot be exported by users who cannot open it.

### 3.x8 The Payment Approvals badge

If you approve payment requests, the **Payment Approvals** item in the left menu (**Payment Requests** for Supply Chain) shows a red number, and so does the **Waiting for You** tab: the PRAs waiting for **you** at your step right now. It matches the list you see when you open it. The number refreshes within about half a minute, and straight away after you approve or reject one.

### 3.x6 Workspace dropdown columns and vendor defaults

**Dropdowns.** The **Delivery Term**, **Payment Term** and **Ship Mode** columns of the Workspace now show a dropdown list when you click in the cell: pick a value or type your own. The lists are the same ones the vendor form uses.

**Admin: managing the lists.** Open **Admin > Booking Setup > Vendor Options**. There are four lists: **Item Types**, **Incoterms** (used for Delivery Term), **Ship Modes** and **Payment Terms**. Type a new choice and press **Add**, or press **Delete** to remove one. Deleting a choice never changes vendors or Workspace rows that already use it.

**Admin: which column uses which list.** Open **Admin > Excel Header Control**, edit a column and set **Dropdown options** to one of the lists (or **None** for a plain text column). Any column can be given a list this way.

**Vendor defaults.** When you choose or type a **Vendor** on a Workspace row, its **Delivery Term**, **Payment Term** and **Ship Mode** are filled in from the vendor's record (Incoterm, Default Payment Terms and Ship Mode on the vendor form). Only cells that are still empty are filled, so nothing you typed is overwritten. Press **Save Changes** as usual.

### 3.x4b Admin: the steps and signature boxes of a PRA (PRA Approval Steps)

The steps a PRA goes through, and the signature boxes printed on it, are set by Admin in **Admin > Payment Requests > Approval Steps**. Nothing is fixed in the program: you can have, for example, seven steps and seven signature boxes.

- Each step is one card: its name, who does it (a department's **Team** or **Head**, or **Only the people you choose**), the kind (Check, Approve or Payment / completion), whether the person needs access to the PRA's buyer, and its **signature box title** (or "No signature box").
- **Add step** adds a step at the end. **Up** and **Down** change the order. **Edit** changes a step. **Switch off** takes a step out of the chain (it is never deleted, so old PRAs still show it); a step cannot be switched off while a PRA is waiting on it.
- A step with a **Signature box title** prints a signature box with that title, for the person who completes the step, in the order of the steps. In front of them the PRA prints a box for **the person who created it** (default title *Prepared By*). If one of your steps is already the first signature (for example *Supply Chain*), untick **Print a box for the person who created the PRA** at the top of the page and press **Save**, so the sheet has exactly the boxes you set. Up to eight boxes in all.
- One step can fill the printed **OCR Checked** box and one can print the **Paid / Completed by** line.
- To say **exactly who** acts at a step, for every buyer or one buyer, press **Who approves each step** (PRA Approval Routing). People chosen there do not need the department role or buyer access.

Changes apply to PRAs from now on, including ones already waiting. A PRA that is already at a step carries on from that step in the new order.

### 3.x4c Admin: PRA email switch and the old approver pool

The **Send approval emails** switch (approval requests and results are also emailed; in-app notifications are always on) is on **Admin > Payment Requests > PI / PRA Settings**, next to the choice of approval process.

**Admin > Payment Requests > PRA Approvers** (the approver pool) belongs to the **old** check-and-approve process. It appears in the menu only while it can matter: someone is in the pool, new PRAs are set to use the old process, or an old-process PRA is still open. Otherwise it is hidden (the page still opens from its address). The **Approval history** of all decisions is a button on **PRA Approval Steps**.

### 3.x5 Admin: who approves each PRA step (PRA Approval Routing)

A PRA moves through five steps: 2 Merchant Team Check, 3 Merchant Head Approval, 4 Accounts Team Check, 5 Accounts Head Approval and 6 Commercial Head Completion. By default each step goes to the right department **automatically** (Merchandising only to people who have access to the PRA's buyer). If nobody qualifies, the PRA shows *"This PRA cannot proceed..."*.

**To choose the approvers yourself:** open **Admin > Payment Requests > Approval Routing** (it can also be opened with the **Who approves each step** button on PRA Approval Steps). Each step is one card that shows who handles it now: the names of the people you chose (blue tags) or the automatic rule.

1. Press **Change approvers** on the step. A window opens with the people list (the ones already chosen are ticked and shown first).
2. Type in the search box to find a person by name or email. Switch on **Selected only** to see just the ticked ones. The counter shows how many are selected.
3. Choose **All buyers** or **Specific buyers** at the top of the window (for specific buyers, tick the buyers; use the search box to find them). A rule for specific buyers is used instead of the all-buyers rule for those buyers.
4. Press **Save** at the bottom of the window (it always stays visible; the middle part scrolls). Any one of the chosen people can complete the step.
5. **Add specific buyers** on a card opens the same window in **Specific buyers** mode: tick **one or more buyers** (but not all), tick the people, and press **Save**. The same people are saved for every ticked buyer. Buyers that share the same people appear together as one rule; **Edit** changes its buyers or people (untick a buyer to take it out of the rule) and **Remove** deletes it for all of its buyers.
6. To go back to the automatic routing, untick everyone and press **Save**.

People you choose are also given access to the PRA approval screens, and they do not need buyer access. Only active users count. A change applies to every PRA from now on, including ones already waiting. When the *cannot proceed* message shows, an Admin sees an **Open PRA Approval Routing** link next to it.

### 3.y PP Qty and PI Amount

**PI Amount = PI Rate x Materials Ordered.** It is the same in the Workspace (what you see while typing and the saved figure) and on the PRA. The **PP Qty** is **not added** by default, which is the same as setting **PP Qty Free** to **Yes**.

If a PP Qty is charged by the supplier, type **No** (or **Billed**) in the **PP Qty Free** column of that Workspace line. The PI Amount then becomes PI Rate x (Materials Ordered + PP Qty), and a small **+PP** tag shows next to it. Point at the PI Amount to see the working.

PP Qty can be typed with a unit (for example *25 yds*); only the number is used.

**More (or fewer) decimals for chosen rows.** PI Amount uses 2 decimals, cut not rounded. When a rate is so small that two decimals lose money, Admin and Supply Chain users press **.00** under the **PI Amount** column title (or double-click a PI Amount cell). Choose 0 to 6 decimals (or **Default**), then press **Apply to N ticked rows** (tick rows with the box next to the row number) or **Apply to all N matching rows** (after a search, for example one PI number). Only those rows change; every other row keeps its amount. Rows already on an approved PRA or locked by Admin are skipped. Admin can change the default for all rows under **PRA settings**.

**Two decimals, cut not rounded.** PI Amount is shown and saved with two decimals, and each line is **cut** to whole cents instead of rounded up (65.487 becomes 65.48), exactly as the supplier's proforma invoice prints it. So the Workspace total matches the invoice to the cent, and the PRA shows the same amounts.

**Preview everything from the approval page.** Anyone checking or approving a PRA (Merchant, Accounts, Commercial, Supply Chain) sees a **Documents to review** card on the approval page. Press **View** to read the PRA sheet or a Booking PO inside the system (with **Back to PRA** and **Print**), or **PDF** to open the PDF. The PI copy is under **Supporting Documents**. A PRA only appears for the people at its current step, so the next step's users see it only after the step before is approved. People who already acted on it can still look back at it.

**Admin: send PRAs back to an earlier step.** If a PRA skipped a step (for example it was created before a new step was added) or was signed at the wrong step, open **PRA Approval Steps** and press **Send PRAs back**. Tick the PRAs, choose the step to send them to, write the reason and press **Send back selected**. The people of that step are notified and must approve again. Approvals made before that step are kept; nothing is deleted, and the history shows who sent it back and why. A PRA can only go back, never forward.

**Search and tick-list in each Workspace column.** The small box under a column title is a plain search: type part of a value and press **Enter** (one term, no commas needed). Click the box and a list of the values in that column opens with tick boxes: tick as many as you want. Ticking does not write into the box; the ticked values are kept separately and **Apply** (or **Search**) filters to rows whose value is exactly one of them. Search text and ticks work together. Typing narrows the list, and values you have already ticked stay at the top of it. **Select shown** ticks every value in the list and **Clear** removes the ticks. A blue "N ticked" label under the box shows that a column has ticks; the toolbar **Clear** removes every search and tick.

**Totals under PI Amount and Budget Amount.** A green **Total** chip under the **PI Amount** and **Budget Amount** titles adds up that column for all matching rows (all pages) and says how many rows that is. With no filter it is the total of the whole sheet.

**Search several PIs at once, with a total.** In any Workspace column search box you can type several values separated by commas (for example the Material PI Number box: `PI-110647/26, EOC261116009`) and press **Enter**. Rows that match any of them are shown. The green **Total** chip under the **PI Amount** title adds up the PI Amount of all matching rows (all pages) and says how many rows that is. With no search active it is the whole sheet.

**Excel copy of a purchase order.** On a purchase order, **Excel Download** (next to **Print / PDF**) saves the PO as an Excel file with the same boxes and figures as the printed PO: company block, PO number, date, reference, BIN, consignee, supplier, terms, items with quantity, rate and amount, total, amount in words, remarks and the two signature boxes. It is A4 portrait and prints on one page width.

**When a manager prepares the statement.** A user who can check Comparative Statements (the Manager - SCM) has nobody to check their own sheet, so when they press **Submit** it skips the check and goes straight to **Waiting for Approval**. The manager's name is printed in the **Manager - SCM** box, and the **Prepared** box prints the default preparer chosen on **Purchase Setup** (see above), not the manager. This is also how older sheets print: if the person who submitted a sheet is a manager, the **Prepared** box shows the default preparer and the **Manager - SCM** box shows that manager. The manager can still not approve their own sheet: someone with the approve access does that. A sheet submitted by anyone else follows the normal path: Waiting for Check, then Waiting for Approval.

**Editing a Comparative Statement, and removing items.** A draft statement has **Edit**. A statement that is waiting for check, waiting for approval or already approved has **Edit statement**: it goes back to Draft (the checks and approval are cleared and the people who approve are told) and must be submitted, checked and approved again. It cannot be reopened while a purchase order made from it is still active: cancel that PO first. In the edit screen, each item has **Remove item** to take it off the statement (the last item cannot be removed); press **Save** to keep the changes. Quantities, rates, suppliers and remarks can all be changed there.

**Column widths fit the statement.** On the screen and in the PDF, the Item Name, UoM, Qty, Specification, Current Supplier and Remarks columns are sized from the longest text in that statement: short names give narrow columns, so the supplier price columns get more room; a very long name gets a wider column and wraps only beyond a limit. Nothing needs to be set.

**Purchase order screen.** A purchase order opens short: the status, Reference No., Cancel PO and the receiving progress are at the top. The printed form is hidden until you press **Preview PO** (press **Hide Preview** to close it). **Print / PDF** and **Excel Download** stay at the top.

**Make a purchase order without a Comparative Statement.** A Comparative Statement is optional. On **To Purchase**, tick the items you want, from one category or several. They collect in the green **Selected items** box. Press **Make PO** in that box or at the bottom. **Make PO** on a category header makes a PO from that category's items only. Choose the supplier: its contact person, phone and address appear and can be corrected for this PO (tick **Also save these details on the supplier** to keep the change). Check the quantity (it starts at what is left to buy; enter 0 to leave an item out), enter the rate (the last rate paid is filled in where there is one), and press **Create Purchase Order**. The PO is a Draft and then follows the usual road: Check, Authorise, Receive. Its items leave the To Purchase list; if the PO is cancelled or deleted they come back. Only people who can make purchase orders see these buttons.

**Comparative Statement screen.** A statement opens with a summary card: the suppliers compared, status, date, who made it, and the number of items, suppliers and the chosen total. Under it a four-step tracker shows **Prepared, Checked, Approved, Purchase order**: a green tick is done (with who and when), the orange step is the one waiting now. Below that is one action bar: the buttons waiting on you on the left (Send for Checking, Mark as Checked, Approve, Preview Purchase Order, Send Back), and **Preview Statement** and **Cancel Statement** on the right. **Send Back** and **Cancel Statement** open a small box for the reason, then press **Confirm**. Then the purchase orders and the price comparison. The printed sheet is hidden until you press **Preview Statement** (**Hide Preview** closes it).

**Comparative Statement and Internal PO lists.** Click a status (All, Draft, Waiting for Check and so on) above the list to show only those; type in the search box on the same line and press **Search**. **PO format & approvers** is at the top right of the Internal POs page.

**Print buttons follow you down the page.** On a long Comparative Statement, once you scroll down, a small bar stays at the bottom right with **Print / PDF**, **Excel** and **Top**, so you can print after checking the last rows without scrolling back up. In the printed PDF the sign-off boxes never print alone on a page: if they would not fit under the last item, the last few items move to the next page together with them, and the column headings repeat on every page.

**Who the purchase orders go to, and the check before generating.** On an approved Comparative Statement every item is ordered from the supplier **chosen on the statement** (the lowest price unless the committee picked another supplier by hand). A supplier who did not price an item (blank or 0) is ignored for it, so it never gets a purchase order for that item. If one supplier is the lowest on every item, there is just one purchase order. Items nobody priced are listed in yellow and cannot be ordered. Pressing **Preview Purchase Order** does NOT create anything: it opens a **Check before generating** page showing each purchase order exactly as it will print, with a short summary on top. If it is right, press **Generate Purchase Order**; if not, press **Back to change items** (your selected items and quantities are kept). The PO number is given only when you generate.

**A draft PO that is not on the lowest price.** If a draft or checked purchase order goes to a supplier who has a lower price on some of its items (for example it was made before the lowest-price rule), the **Purchase orders** table says which supplier is lower and shows **Cancel & remake**. Press it, confirm, and the PO is cancelled and its items return to the order list; then press **Preview Purchase Order** to order them from the lowest price. Only a draft or checked PO can be replaced this way, and only one nobody has received against.

**Make a purchase order for selected items only.** On an approved Comparative Statement:

1. In the **Items to order** list, tick the items for this purchase order. Nothing is ticked at the start. Choose a **Supplier** or type in **Find an item** to shorten the list; **Select All** and **Clear Selection** work on the items shown. With several suppliers, **Select items of [supplier]** in the **Purchase orders by supplier** box ticks all of that supplier's items.
2. Change the **Order qty** if you want less now. The screen shows how much stays to order. The rate stays as approved.
3. Press **Preview Purchase Order**, check the page, then press **Generate Purchase Order**. Items from different suppliers still make one PO per supplier.

Items you did not tick, and the balance of an item you ordered in part, stay in **Items to order**. Come back any time and make another PO for them. **Already ordered** shows the quantity and PO number so far. The balance cannot be exceeded.

**See how much of a statement is ordered.** The **Purchase order** step at the top shows, for example, **3 POs made · 20 of 39 items ordered**. An item counts when its full quantity is ordered. Open **Items ordered** to see each item with its ordered quantity, what is left and its PO number. When everything is ordered, **Preview Purchase Order** is no longer shown.

**Take an item off a draft PO.** The Comparative Statement stays approved and unchanged. Open the draft PO, press **Edit**, press **Remove Item** on the item, then **Save**. (**Undo** puts it back before you save.) The item returns to **Items to order** on its statement, or to **To Purchase** if the PO was made without a statement. If you lower a quantity on a PO, the difference also returns to the statement. A checked PO must be sent back to draft first. The last item cannot be removed: cancel the PO instead. An item cannot be added to a PO: make another PO for it from the statement. While editing, **Approved on CS** shows the approved quantity and rate of each item next to the PO's own, with how much is **pending**, or in red how much is **more than approved**.

**Why is my PO still Draft?** A new PO always starts as **Draft** and needs two approvals before Store can receive goods: (1) a checker, who is not the person who made it, presses **Check PO**; (2) the authorising person (Authorised Signatory) presses **Authorise PO**, and the PO becomes **Issued**. The Internal POs list shows what it is waiting for ("Waiting for check" or "Waiting for authorisation"). The maker cannot check their own PO. The exception: if the person who makes the PO is one of the designated **Internal PO: Check** people, making it counts as the check. The PO is created as **Checked** (Checked By shows their name) and goes straight to the Authorising person. This applies to a Direct PO (made from To Purchase without a Comparative Statement) in the same way. A designated checker's older Draft PO can also be checked by them (**Check PO** shows for them), and it then waits only for the Authorising person. An Admin gets the shortcut only if Admin has really been given the **Internal PO: Check** right on **PO format & approvers**; otherwise an Admin-made PO still needs a separate checker. **Signature boxes:** the printed PO, PDF and Excel always show the people defined for **Internal PO: Check** and **Internal PO: Authorise** under Checked By and Authorised Signatory, even if Admin pressed the button. A defined person who did it themselves shows as themselves. Who may check and authorise is set under **PO format & approvers**.

**Internal POs list and PO page buttons.** Each row of the **Internal POs** list has its own buttons, shown only when you may use them: **View**, **Edit** (a Draft), **Check PO** (the checker), **Authorise PO** (the Authorised Signatory) and **PDF**. After you press **Check PO** or **Authorise PO** you stay on the list. The PO page opens with a summary card: the supplier, status, date, where it came from (a Comparative Statement or **Direct PO**), the number of items, the amount and, once issued, the % received. Under it a four-step bar shows **Made, Checked, Authorised, Goods received**, with who did each step and when; the step that is waiting is highlighted. The **Check PO / Authorise PO / Send back** buttons sit on the left of the action bar below it; **Preview PO** and **Cancel PO** are on its right (Cancel PO opens a small box for the reason, then press **Confirm Cancel**). The Reference No. is under the bar. A **Back to Internal POs** button is at the top.

**Remarks column on the PO.** The **Remarks** column of a printed PO shows only what the person making the PO typed for that item. On a Direct PO, each item has an optional **Remarks** box on the form; leave it empty and the PO column stays empty. The requisition's Specification is shown on the form for your information but is not copied into Remarks. (An older PO that already shows text there keeps it, because that text was saved when the PO was made.)

**Editing a PO (quantity, rate, remarks, terms).** Press **Edit** on the PO page or on its row in the Internal POs list. The Edit page has an **Items** table (**Qty**, **Rate**, **Due on**, **Remarks**; the amount and total update as you type) above the header and terms. On a long PO, type part of a name in **Find an item** to show only those items (the others are still saved and still counted in the total); the table headings stay on top while you scroll. A **Draft** can be edited by anyone who makes POs. After a PO is **Checked**, **Issued** or **Partly Received**, it can be edited by anyone who makes, checks or authorises POs, and by anyone given **Internal PO: Edit after approval** (on **PO format & approvers** or Admin > Users > Portal Access). On the PO page they see **Edit PO** at the top right. The person who has to **Check** or **Authorise** a PO sees **Edit PO** right next to the **Check PO / Authorise PO** button (and **Edit** on the PO's row in the list), so a quantity or rate can be corrected before approving. The PO keeps its Checked / Authorised approvals, but you must type a **Reason for the change**, and the change is saved under **Changes after approval** on the PO page: who, when, why, and each old and new value. Rules: the quantity cannot go below what Store has already received; it cannot be more than the requisition still needs, unless you tick **Allow more than the requisition** above the items table (for example to order a full box); a quantity above the requisition shows the requisition figure under the box in orange; the rate must be above 0. A PO that is fully **Received** or **Cancelled** cannot be edited. If you lower a quantity to what is already received, the PO becomes **Received** by itself.

**Authorise asks first, and can be undone.** Pressing **Authorise PO** (on the list or the PO page) opens a box that asks you to confirm, so a PO is not authorised by a mis-click; after you confirm, a green message says it is authorised and Issued. If it was a mistake, only **Admin** can take it back: Admin presses **Undo Authorise** (on the list row or the PO page, and confirms). The PO goes back to **Checked** and waits for authorisation again. Undo is not possible once Store has received goods against the PO.

**Purchase Order setup (Admin and department heads).** Open **Internal POs** and press **PO format & approvers**.
- **PO format:** change the text every new PO starts with (bill-to block, consignee, destination, dispatched through, payment terms, terms of delivery, remarks, due on) and the titles of the two signature boxes. Press **Save PO format**. New POs use it; a PO already made keeps what it had, and a draft PO can still be edited on its own page. Only Admin can change the company BIN, and a new BIN prints on every PO, old ones included (it is the company's number, not a per-PO choice).
- **Comparative Statement: Default preparer:** choose the person whose name prints in the **Prepared** box (Jr. Executive - SCM) when a manager prepares a Comparative Statement. Press **Save approvers** to save it. Leave it on **None** to print the manager's own name.
- **Who gives each approval:** for Comparative Statement check, Comparative Statement approve, PO check and PO authorise, tick the people allowed to do it and press **Save approvers**. This is the same as the Portal Access switch on a user's profile. People who hold an approval through their role are marked "role" and are changed on the role. A department head can only change the approvals they hold themselves.

**Figures are locked once a PRA uses them.** After a PRA is **submitted**, Merchant and Supply Chain can no longer change **Materials Ordered** or **Materials to be Ordered** for the rows on it (the order quantity, consumption and wastage that calculate them are locked too). After the PRA is **approved**, **PI Rate** and **PI Amount** are locked as well. The row shows a lock label such as "In PRA-0012", and those cells become read-only. If a save still includes such a change, it is refused and a message names the PRA. To change a row, Supply Chain first removes that line from the PRA (or the PRA is rejected and corrected). A rejected or cancelled PRA does not lock anything, and Admin users are never blocked.

*Admin:* open **PRA Approval Steps** and use **Protect Workspace data once a PRA is created** to switch the two rules (after submit, after approval) on or off.

**On the PRA preview:** if a line has a PP Qty, a **PP Qty billing** box appears above the sheet. Each line starts with what the Workspace says (**Free** unless **PP Qty Free** is No). Choose **Billed** for a line and press **Update amount** to see the new amount. When you press **Create PRA**, your choice is also saved in the **PP Qty Free** column of the Workspace (**Billed** = No, **Free** = Yes), so the Workspace **PI Amount** and its total become the same as the PRA. A preview alone does not change the Workspace. While a row is on a PRA, its Workspace **PI Amount** always follows that PRA, even if the PP Qty columns are hidden for the buyer or **PP Qty Free** is changed afterwards. If the PRA is rejected or cancelled, the **PP Qty Free** column decides again. Every time a PRA is previewed or created, the Workspace amounts are recalculated first, so the PRA always shows the current figure.

**PRA screen look.** The PRA preview and the PRA page show the sheet with square, aligned boxes: buyer, season and the note in one box, the OCR box beside it at the same height, the Total PI Amount in a full-width bar that lines up with the table, and rows that light up when you point at them. This is only how it looks on screen; the printed PRA and the PDF keep their fixed format.

### Opening, saving and printing PDFs (all departments)

Every **PDF**, **Open PDF** or **PDF Preview** button opens the PDF in a new browser tab. This is the same for requisitions, reports, stock reports, bookings, purchase orders, Comparative Statements and PRAs. Your page stays open in its own tab.

1. Press the PDF button. Read the PDF in the new tab.
2. **To save it,** press the download icon at the top right of that tab.
3. **To print it,** press the printer icon beside it.
4. Close the tab to go back to your page.

**Excel** buttons still download the file. **Print** on a requisition still opens the print window directly. An uploaded file has its own **Download** button beside **View** or **Open PDF**.

**Long PDFs.** A long requisition or report takes a little time to open: about 5 to 10 seconds for a Final Requisition of 280 items, and up to about half a minute for a report of 3,000 lines. Wait on the new tab; do not press the button again. In a very long report some pages end before the bottom and the table goes on with its heading on the next page. Nothing is missing. To get a shorter PDF, choose a month or a filter first.

**Requisition PDF columns.** On the requisition PDF and the Monthly Requisition Report PDF, each column is as wide as its data needs: the last purchase date, the rates and amounts up to 9,999,999.00 print on one line. Long item names, specifications and remarks go to a second line inside their own box.

## 3b. PO Tracking (buyer POs and their PDFs)

Keeps every buyer PO with its PDF in one place, instead of a separate Excel sheet and a folder of PDFs. It is a separate tracking system: nothing entered here changes a BOM, a Workspace file or an order, and nothing there changes a PO here. Only the buyer names come from the same list (**Admin > Buyers**). **Open it:** left menu, **PO Tracking**, then **Buyer POs** or **PO PDFs**.

### 3b.1 Upload the PO PDFs

1. Open **PO PDFs**.
2. Choose the **Buyer**.
3. Drag the PDFs from your folder and drop them on the box, or click the box and choose them. Take as many as you need (30 MB each at most).
4. Press **Upload** and keep the page open until it says how many were uploaded.

A PDF that is already in the system is not added twice, even if its file name is different. New PDFs wait under **To enter**. When nothing is waiting, the page shows **All PDFs**. The number beside each button is how many there are.

**Uploaded a wrong or test PDF?** Press **Delete** on it in **PO PDFs** and confirm. You can delete a PDF that you uploaded yourself while no PO is entered from it. A person with the delete right (Admin) can delete anyone's. If a PO was already entered from it, that PO must be deleted first: the Admin opens the PO and presses **Delete**. The PDF then comes back under **To enter** and can be deleted.

### 3b.2 Enter a PO

1. On **PO PDFs** press **Enter PO** on the file. The PDF opens on the left, the form on the right.
2. If the system knows the layout of the PDF, the form is **already filled**: PO no, contract, dates, styles, colours, sizes, quantities and prices. A blue message says "Filled from the PDF".
3. **Check every field against the PDF** and correct what is wrong. Fill what is empty: some buyers do not print everything.
   - **Season:** when the PDF does not print it, the system takes it from the newest PO of the same buyer and style, and a note under the field names that PO. Check it, because a style can come back in a later season. For a new style the field is empty: click it and pick from the list of this buyer's seasons, or type a new one.
4. Press **Save PO**. Nothing is saved before that.
5. If the PDF has more than one PO, they are shown as buttons under **POs on this PDF**, with their quantity. Press **Save and add another PO from this PDF** to save and open the next one filled, or press a button to choose one yourself. A green button is a PO already entered; press it to open that PO.

**The form stays empty?** The message "The system could not read the PO details from this PDF" means the layout is new to the system, or the PDF is a scan. Enter the PO by hand:

1. Fill **PO no**, **Season**, **PO date** and the other details you have.
2. Type the total printed on the PDF in **Total qty on the PDF**. The system then checks your entry against it.
3. Fill the **Lines**: one line per style, colour and destination. Press **Add size** for each size and type its name at the top. If you only have the total, leave the sizes empty and fill **Qty**.
4. Press **Save PO**.

Tell the Admin which buyer's PDF was not read, so that its layout can be added.

The bar at the bottom stays on the screen and compares the lines with the total on the PDF while you type: green when they match, red when they do not.

**Copy** repeats a line, **Remove** takes it away. You can also copy cells from Excel and paste them into the table: click the first cell, then paste. Dates such as 03-Nov-2026 or 03.11.2026 are read. A date such as 03/11/2026 can mean two days, so it is left empty for you to pick.

The PO is not saved when the sizes do not add up to the line's Qty, the lines do not add up to the total on the PDF, an IHOD is before the PO date (check the year), or the same PO number already exists for that buyer. The message says what to correct.

For a PO without a PDF, press **New PO without PDF** on **Buyer POs**.

### 3b.3 When the buyer sends a revised PO

1. Upload the new PDF on **PO PDFs** and press **Enter PO** on it. If the PO is already entered, a yellow message says so.
2. Click **Revised PDF? Link to a PO already entered**, check the PO number and press **Link PDF**.
3. The PO opens with your earlier entry. Press **Fill from PDF** to bring in the details and lines of the new PDF, or change only what is different yourself. **Fill from PDF** replaces the lines on the screen, so press it before you type. Check the values, write the **Reason for the change**, and press **Save PO**.

Open the PO with **View** to see its **Change history**: who changed what, when, the old value and the new value. All its PDFs are kept, the newest first.

If the buyer changes something by email only, open the PO, press **Edit** and do step 3.

### 3b.4 Find a PO

On **Buyer POs** type a PO number, contract, style, colour, destination or a word of the remarks in **Search**. It also looks inside the PDFs, so a PO that nobody has entered yet is found too. **Open PDF** opens the file at the page of that PO. A scanned PDF has no text inside, so it is found by its file name only.

**Download or print a PDF.** Beside **Open PDF**, in **Buyer POs**, **PO PDFs**, on the PO itself and on the entry form:

- **Download** saves the PDF on your computer under its own name.
- **Print** opens the print window for the whole PDF. Choose the printer and press Print. To print only some pages, type them under **Pages** in that window.

A PO can have more than one PDF. In **Buyer POs** the buttons are for the newest one; open the PO with **View** for the older ones.

Press a status (Placed, Booked, Shipped...) to see only those POs; the number beside it is how many there are. Choosing a Buyer or Season changes the list at once; for the IHOD month press **Search**. Under the IHOD you see how many days are left, or in red how many days late it is. Click a PO number or **View** to open the PO: its totals, the status steps, the lines, the PDFs and the change history. The tiles show POs **not shipped**, POs whose **IHOD has passed**, and **PDFs to enter**. **Download Excel** gives the list you see, one row per line.

**Status** is chosen on the PO: Placed, Booked, Shipped, Documents sent, Delivered or Cancelled. Only a person with the delete right can cancel or delete a PO.

### 3b.4a Upload the old tracking Excel

Brings the POs of your earlier tracking Excel (for example the Export Summary) into **Buyer POs**, so you do not type them again.

1. On **Buyer POs** press **Upload old Excel**.
2. Drop the Excel file on the box, or click it and choose the file (.xlsx, 20 MB at most). Press **Read and check**. Nothing is added yet.
3. **Choose the buyers.** The Excel often has a short name. Choose the buyer it means in **Buyer in the system**; some are chosen for you, so check them too. A buyer you leave out is not added. If the buyer is not in the list, ask the Admin to add it in **Admin > Buyers**. Check the **currency** as well, because the Excel does not say it.
4. Look at **Not added: correct these in Excel**. It gives the PO, the Excel row and the problem, such as no PO number or no quantity. If one row of a PO has a problem, the whole PO waits.
5. Look at **Added, but look at these**. These POs are added, but something is unusual: the sizes do not add up to the total (only the total is added), or the PO is not shipped although its IHOD has passed (often a wrong year).
6. Compare the number of POs and pieces with your Excel, then press **Add ... POs**.

**A PO that is already entered is never changed.** It is counted under **Already entered** and skipped. So you can correct the Excel and upload it again: only the missing POs are added.

**What the sheet needs:** a heading row with **Buyer, Style, PO Number** and **Total Qty** (or Total PO Received Qty). These are read too when they are there: Season, Color, Item Number, the size columns left of the total, IHOD, Ship Mode, Destination, Price and Status. Rows with the same buyer and PO number become one PO. A row without a status becomes **Placed**. **Invoice No., Type** and **Previous IHOD** are kept in the PO's **Remarks**, and **Search** finds an invoice number there.

**Uploaded wrongly?** Press **Upload old Excel** again. Under **Earlier uploads** press **Delete these POs**. POs that were changed or got a PDF after the upload are kept. You can take back your own uploads; a person with the delete right can take back anyone's.

### 3b.4b Add the PDFs later to POs from the old Excel

POs from the old Excel have no PDF. You can upload their PDFs at any time.

**Many PDFs at once**

1. Open **PO PDFs**, choose the buyer, drop the PDFs and press **Upload** (section 3b.1).
2. When the PDFs show the number of a PO that is already entered, **Match PDFs to POs** opens by itself. You can also open it with the button on **PO PDFs**, for example when the PDFs were uploaded before the Excel.
3. Each line shows the PDF, the PO found in it, and the page. **Same** means that quantity, IHOD, value and season agree. Otherwise you see what the PO says and what the PDF says. **Not read** means the system cannot compare this PDF, so open it and check.
4. Remove the tick of a wrong one and press **Link ... ticked**.

A PO that already has another PDF is marked **Has another PDF. Revised?** and is not ticked. Tick it if the new PDF belongs to it as well.

**One PO:** on **Buyer POs** press **Without PDF** to see the POs that still miss one, press **Add PDF** on the PO, choose the file and press **Add PDF**. If the PO number is not found in the PDF, a yellow message asks you to check it.

**Linking never changes the PO.** If the newest PDF says something else, the PO shows it under **PDFs**. Press **Fill from PDF and check** to bring the PDF's details into the form, check them, and press **Save PO**; or press **Edit** and correct only what is wrong.

**Wrong PDF on a PO?** Open the PO and press **Take off PO**. The file is kept under **PO PDFs**, and the change history shows it.

### 3b.5 Admin: create a user who only does PO Tracking

1. Open **Admin > Users** and press **Create User**.
2. Fill the name, email and password.
3. **Department:** Supply Chain. **Role:** Export/Import Tracking.
4. **Buyer Access:** leave **All buyers** for a person who works with every buyer. Choose **Specific buyers** only to limit them to the ones you tick.
5. Set the user **Active** and press **Save User**.

**What Specific buyers means.** A person limited to some buyers sees only those buyers' data on every department screen that works by buyer: workspace files, POs, payment requests, Bill To / Ship To, PO instructions, PRA extra columns, style budgets, the SC/LC list and the back-to-back limit, store material stock and reports. A link to another buyer's file does not open. Settings marked **All buyers** can be read but not changed (**View only**), because they reach every buyer. Files that have no buyer set stay visible to everyone. Production Reports always show every buyer.

After signing in, this person lands on **Buyer POs** and has only **PO Tracking** in the menu. They can upload, enter, edit and download, and delete a PDF they uploaded while no PO uses it, but not delete or cancel a PO. Every BOM / OCR screen and file stays closed to them, even with its address. This is also true if you switch on another module for them in Portal Access: see the next lines for a person who needs both.

**Who sees PO Tracking:** only users with the role **Export/Import Tracking**, and Admin. Management and other Supply Chain users do not see it in their menu and cannot open it. If one Supply Chain user needs both, keep their **Supply Chain** role and tick **PO Tracking** for that person in Portal Access.

---

## 4. Accounts

### 4.0a Payment Tracker, B2B Limit and the SC/LC list (replaces the manual tracker Excel)

**Payment Tracker.** Left menu, **Payment Tracker**. Every PI line of every payment request that has been **prepared** (submitted) appears here at once, whatever step of approval it has reached. Drafts, previews, rejected and cancelled requests are not shown. The columns follow the old Payment Summary Tracker: PI Summary Serial No (the PRA number), Buyer, Season, Supplier, Style, PO, PI No., Item, Qty, PI Value, Delivery and Payment terms, SC/LC No., Payment Type, LC Open Date, Payment Ref No., Submitted to AC, Payment Summary Approved Date, the four LC charges, Total Cost, Remarks and Payment Status. Everything the PRA and the Workspace already hold is filled in automatically; nothing is typed twice. A line is **Payment Done** once its payment reference is recorded (Payments screen, or Pmt Doc No in the Workspace).
- **Filter** by search text, Buyer, Season, SC/LC No. or Payment (Pending / Done). The four boxes on top add up the PI lines shown.
- **Copy into your Excel:** press **Copy with headings** or **Copy rows only** (to add under an existing sheet), open Excel and press Ctrl+V. Only the lines shown (after your filter) are copied, with plain numbers. You can also drag over the table and press Ctrl+C. **Download Excel** saves the same table as a file.
- **Payment details Accounts type:** Payment Type (LC, TT, RTGS, BFTN, Cash, CAD), LC Open Date, LC Opening Commission, Swift Charge, Stamp Duty, Acceptance Commission and Remarks are kept once per payment request, on its first line. Type them, or **paste from Excel**: click the first box and press Ctrl+V; a block of cells fills the boxes below and to the right (dates like 06-Apr-2026 and 2026-04-06 are understood). Changed boxes turn yellow. Press **Save payment details** to keep them; leaving the page first asks if you have unsaved changes.
- Accounts and Admin can type; Management can look and copy.

**Back-to-Back Limit.** Left menu, **B2B Limit**. One line per export SC/LC, like the Dashboard sheet of the old tracker: SC/LC amount, BTB % (55 unless set), **Eligible B2B** (amount x BTB %), **Approved for Payment** (PI value of every prepared payment request of that SC/LC), **LC/TT Done** (the part whose payment reference is recorded), **LC/TT Pending**, **Opened %**, **Remaining**, **Remain %**, **Status** (Available, Full Utilized, Exceeded), Total B2B Approved %, lien bank, season status, shipped quantity and value. A total line is at the bottom. Filter **All / Running / Closed**; **Copy with headings**, **Copy rows only** and **Download Excel** work as above. PI lines whose SC/LC number is not in the list (or has none) are listed below the table so nothing is left out silently.

**SC/LC list.** From **B2B Limit**, press **Edit SC/LC list**. Add or edit one SC/LC (number, amount, BTB %, LC date, last shipment date, importer, buyer, season, lien bank, Running/Closed, shipped quantity and value), or **paste many from Excel**: copy the rows from the Dashboard sheet (SC/LC No, LC Date, Last Shipment Date, SC/LC Amount, Importer, Buyer, Season, BTB %, and optionally Lien Bank, Season Status, Total Shipped Qty, Total Shipped Value) and press **Import pasted rows**. A heading row is skipped; an SC/LC already in the list is updated. Numbers such as 0.55 or =55/100 are read as 55%. SC/LC numbers are matched ignoring capital letters and extra spaces. Deleting an SC/LC only removes it from the list; payment requests are not changed.

### 4.0 Accounts dashboard

**Open it:** left menu, **Dashboard**. It answers three questions: what must be paid, what is late, and where every payment request stands. It reads the same requests, and counts "paid" the same way, as the **Payments** screen (4.1), so the two always agree. Amounts are the PI amounts as entered; the system does not hold a currency on them.

**Top row (money):**
- **Awaiting payment:** the amount of approved requests not yet paid, and how many requests.
- **Overdue:** the part of that whose required date has passed.
- **Due in 7 days:** the part needed in the next week.
- **Paid:** requests whose payment reference is saved or whose lines all have a Pmt Doc No.
Press a tile to open Payments.

**Second row (requests):** payment requests raised, pending approval, approved, and the workspace columns you own.

**Charts and lists:**
- **Amount to pay, by when it is needed:** bars for Overdue, This week, Next week, In 2 weeks, In 3 weeks, Later and No date. A request with no required date goes under **No date**; fill the required date on its lines so it is planned.
- **Where the requests stand:** a ring of pending approval, awaiting payment, part paid and paid.
- **Owed to suppliers:** the five suppliers with the most unpaid amount, with a red bar and an "overdue" tag when some of it is late.
- **Pay these first:** the five oldest overdue requests, with how many days late. **Open Payments** goes to the screen where you record the payment.
- **Payment requests raised, last 6 months** and **Your share of the BOM**, as before.

You see only the requests of the buyers you hold.

### 4.1 Payments screen

**Open it:** left menu, **Payments**.

- **Awaiting payment** lists approved payment requests that are not yet paid, with supplier, amount and required date. **Paid** lists the paid ones.
- To record a payment: type the **Payment reference no.** in the row and press **Record Payment**. The number is written to **Pmt Doc No** on every line of that request, and Payment Status becomes **Pmt Done** everywhere.
- A request that is **still at its payment step in the approval flow** shows **Open PRA** instead. Complete it there (see below); this screen never skips an approval step.
- A request also counts as paid if someone already typed the Pmt Doc No in the Workspace.

### 4.2 Payment step of a payment request

At the last step of a payment request there is a box **Payment reference no. (optional)**. If you fill it in, it is written to every line of the request. If you leave it empty the request still completes, but Payment Status stays Pmt Pending until a reference is recorded.

## 5. Store

What you receive and issue also shows in the **Style status** screen (Received, Issued).

Left menu order for Store: **Purchase Requisition, Receiving, Issues, Stock Report, Items, Setup**.

### 5.0 Giving a Store user the Workspace (view and edit)

Store users on **Buyer / Style Stock** or **General Stock** do not get the Workspace by role. An admin (or the Store Admin) gives it per person:

1. Open **Users & Roles**, then **Edit** on the user.
2. In **Additional Permissions**, find **General Stock > Workspace**.
3. Tick **View** to let them open the Workspace files. Tick **Edit** as well to let them type in the Store columns. With **View** only, every cell is read-only.
4. Press **Save Changes**.

In a Workspace file, **My Columns** (top right of the sheet) jumps to the first column you can edit. For Store users that is the first Store column.

### 5.1 Purchase requisition: from a section's sheet to the final approval

A department or section raises one of two kinds of requisition. On the Purchase Requisition page press **New Monthly Requisition** or **New Individual Requisition**.

**Everyone uses the same two buttons**, the Store, Admin and Management included. There is no button to raise a Final Requisition: it is made only by **merging** the received Monthly requisitions. For the Store's own needs (for example stationery or cleaning items) a Store user presses **New Monthly Requisition**; for an urgent one-off, **New Individual Requisition**. The sheet goes to the Store Head first, then a Store colleague presses **Received** (not the person who raised it, and not the person who approved it as Store Head). A Monthly sheet then joins the month's merge; an Individual sheet goes on to Finance & Commercial Head and Operation Head. The Store follows the same monthly window as other departments (from the 20th); an Individual can be raised on any day.

| | Monthly | Individual |
|---|---|---|
| Use it for | The regular monthly needs | A one-off, urgent or special purchase |
| After the head checks it | The Store receives it and **merges** it with the month's other sheets | The Store receives it. It is **not merged** |
| Then | Final Requisition: Store Head, Finance & Commercial Head, Operation Head | Finance & Commercial Head, then Operation Head approve this same sheet |

On a **Monthly** and on an **Individual** sheet alike, the stock figures (**Stock in Hand**, **Safety Stock**) are for the Store only; **Cons. (Last Month)** stays visible to everyone. Everyone else, such as the section staff and the head, sees **Qty Requested**, and **To Be Procured**, **Amount** and the **Total Amount** are worked out from that quantity (round quantity x approximate rate), in the screen, the lists, the PDF and the Excel. Only for the Store is **To Be Procured** worked out against the stock (quantity requested minus stock in hand, plus safety stock) and used for purchasing. The Store can still correct quantities as before. Every requisition except a merged Final Requisition shows a **Monthly** or **Individual** badge in the lists. Above the list on **Purchase Requisition** and, for the Store, **Requisition Approvals**, three tabs - **All**, **Monthly** and **Individual** - show each kind on its own, with the number of requisitions in each. The kind is saved with the requisition, so the Category Summary shows Monthly and Individual sheets separately.

**Requisition Approvals (Store).** The Store has one tab for its requisition work. The old **Requested** tab showed the same requisitions, so it is now part of **Requisition Approvals**; a saved link to the old page still opens it.

1. Open **Purchase Requisition > Requisition Approvals**. The red number is how many wait for you to act.
2. **Needs action** lists the work in two groups, for all months:
   - **Waiting for Received**: check the requisition, then press **Received** or **Return**.
   - **Received, waiting to be merged**: already received, but not yet in a Final Requisition. A requisition stays here, even from an old month, until it is merged.
3. To clear the second group, tick the requisitions of one month and press **Merge into Final Requisition**. Check the items, create the Final Requisition, then submit it.
4. If an old requisition is no longer needed, ask Admin to open it and **Cancel** it with a reason. It then leaves the list and stays on record.

A Final Requisition waiting for the Store Head shows above the list under **Waiting for your approval**. **Approved by me** lists what you have already approved. To see requisitions that have moved on, set **Show** to **Everything sent to Store**; that view opens on the current month, and **All months** shows every month. Other departments see **Waiting for me** and **Approved by me**, as before.

**Merging Individual requisitions.** When several Individual requisitions are waiting, any Store user who may merge requisitions (and the Store Head or a Store Admin) can join them into one before receiving them. You can merge only the ones waiting for you: not one you raised yourself or already approved. Once a requisition is **Received** it goes to Finance and can no longer be merged.

1. Open **Purchase Requisition > Requisition Approvals > Ready to Merge**.
2. Press **Select all**, or tick two or more **Individual** requisitions waiting at **Received by (Store)**. They can be from the same section or from different sections and departments. A tick box shows only on these rows.
3. Press **Merge Individual**.

**The Ready to Merge tab.** It sits beside **Needs action** and is always there, with the number that can be merged. **0** means nothing is ready yet. Requisitions come here by themselves: a **Monthly** one when the Store presses **Received**, and **Individual** ones when two or more wait for you at the **Received** step. **Select all** ticks every Monthly requisition of one month (the oldest month first, because one Final Requisition holds one month); press it again to clear. Monthly and Individual requisitions are merged separately: Monthly into the Final Requisition, Individual into one Individual.

The oldest requisition is kept. The items of the others are added to it, and the same item is shown once with the quantities added up. The kept requisition then goes on as before: **Received by Store**, Finance & Commercial Head, Operation Head. The other requisitions show **Merged** and a link to the kept one.  Each item keeps its own **User Dept./ Section**, so you can still see which section asked for it.

**Stock stays up to date until the Store receives a requisition.** Stock can change between the day a requisition is raised and the day the Store receives it. While a sheet is on its way (with the head, or waiting for the Store), every receiving or issue of one of its items updates its **Stock in Hand**, **Safety Stock**, **To Be Procured** and **Amount** at once. Example: raised with 34 in stock and 86 to buy; 8 are issued the next day, the sheet now shows 26 in stock and 94 to buy. The note under the items says the figures are live. When the Store presses **Received**, the system reads today's **Stock in Hand** and **Safety Stock** for every item and works out **To Be Procured** and **Amount** again. Example: 2 requested with 4 in stock showed 0 to buy; if the item is out of stock when the Store receives it, it now shows 2 to buy. Quantity requested and rate do not change. After that the figures stay as the Store took them, and a note under the items says the day the stock was updated.

**Departments and their sections (Admin).** On **Admin, Settings, Departments**, a department's **sections** are the Store's indent sections (the same names used on Issues, requisitions and stock reports, for example Cutting, Quilting, Finishing under Production). You do not type new names: when you press **Add Department** or **Add Section**, choose from the list of existing indent sections. Each list item shows if the section already belongs to another department; choosing it moves it to this department. A section has no head of its own: the **Department Head** checks the department's requisitions. Leave the box empty and keep the tick on Add Department to get one section named after the department (for a department like SCM or Store). Users get access through their department, not through a section. In a department's section list, **Edit** lets you rename the section (this changes its name everywhere in the Store) or, under **Or use a different section**, pick another of the Store's sections to take its place (the old one is released from the department); **Remove** takes it out of the department (it stays on the Issue register).

**Every department has a role (Admin).** A user needs a department and a role. When you add a department and leave **Roles in this department** empty, the system creates one role with the department's name (for example **Quality**). To create a user in it:

1. Open **Users & Roles** and press **Create User**.
2. Fill the name, email and password.
3. Choose the **Department** (for example Quality), then the **Role** (Quality).
4. Give any extra screens this person needs under **Portal Access**.
5. Save.

A person on such a role can raise and follow their department's Purchase Requisitions, and nothing else until you give more access. If the user page says **This department has no role yet**, open **Settings, Departments**, open that department and press **Save**.

**Department Stock.** In the left menu under **General Stock**, press **Department Stock** (it is also a button on **Purchase Requisition**). It shows the stock of the items one department uses, never the whole store. The cards at the top count the department's items: **Items**, **In stock**, **Low stock**, **Out of stock**, and the **Stock value**; press a card to list only those items, and **Show all items** to go back. The **Item stock** table lists every item that department has ever asked for or been issued (any month), with its **Section**. **Requested** and **Issued** are the department's own for the months chosen by **From** and **To**; **Opening**, **Received**, **Store Issued**, **In Stock**, **Value** and the stock status (Ok, Low Stock, Place Order, Out of Stock) are the whole store's, the same as the Stock Report. Department people see their own department; Admin and Management can choose any department from the Department box. Store users do not have this page; they use the **Stock Report**. Received-against-department tracking is not built yet.

**Requested By and Raised By.** The requisition list shows **Raised By** first, then **Requested By**, in the order it happens. **Raised By** is the person who entered the requisition in the system. **Requested By** is always the head it then goes to (the section head, or the department head when the section has none). On a submitted requisition it stays the head that requisition went to, even if the head is changed later.

**A requisition went to the wrong head (Admin).** The head comes from the **Department** and **Role** of the person who raised it.

1. Open **Admin, Users**, press **Edit** on the person who raised it, and check **Department** and **Role**. The **Requisition approval route** card on that page shows who will check their requisitions.
2. If the name there is wrong, correct the department and role, or open **Settings, Departments** and set the right **Department Head**.
3. Press **Save**. Requisitions still waiting for a head move to the right head by themselves, the message says how many moved, and the new head gets an alert. The requisition's History shows **Sent to Another Head**.

A requisition a head has already approved does not move.

**Moving a wide table.** On every screen, a table that is wider than the page can be moved with the mouse: click on the table and drag it left or right (and up or down in a table that scrolls that way too). Links, buttons and fields work as usual. While a long list is on the screen and its own scroll bar is further down, a slim scroll bar stays at the bottom of the screen, so you never have to scroll to the end of the list to find it. Drag it or the table, they move together.

**Choosing a month.** Every month filter (the requisition lists, Stock Summary **From** and **To**, Requirement vs Issue **From** and **To**, the reports and Receiving, Issue and Bill Tracker lists) uses the same month picker: press the month button, then choose a month from the 12-month grid. Use the year arrows for another year. **This month**, **Last month** and **All months** are shortcuts where they apply. Where a **Prev** and **Next** button sits beside it, they move one month. Months in the future cannot be chosen. The list or report refreshes when you choose.

**Stock Summary on the Purchase Requisition page.** The Store Head and Admin see a Stock Summary card above the list: totals, the filters and a chart of the top items. The item-by-item table is not shown on this page, so the requisition list comes straight after. To see every item, use the card's **Excel** or **PDF** button.

**When can a Monthly requisition be submitted?** A Monthly requisition can be submitted only from the **20th to the end of each month**. A department may raise more than one Monthly requisition for the same month, but each must be submitted in this period. The Store then receives and merges them into that month's Final Requisition. If you press **Submit** outside this period, a message tells you to raise an **Individual** requisition instead. You can still **Save as Draft** on any day. An Individual requisition can be submitted on any day of the month.

Only Admin can change this period. In the Admin menu open **Requisition Setup > Monthly Requisition Window** (or press **Monthly Window** on **Purchase Requisition**). Store users do not see this button; ask Admin if the period must change. There you can switch Monthly requisitions on or off, set the opening and closing day (enter 0 to close on the last day of the month) and, if you wish, type your own message.

**A draft of last month.** A Monthly draft dated in the month before, left unsent when the window closed, can still be submitted on the **first 3 days of the next month** (the 1st to the 3rd). Example: a draft dated 25-Nov can be submitted on 1, 2 or 3 December. It stays a sheet of November. After the grace days it waits for the next window, or can be raised again as a new sheet. A sheet dated in the current month, or a new sheet, gets no grace. Admin changes the number of days with **Grace days for last month's draft** on the same Monthly Window screen (0 for none).

There are two kinds of sheet.

**1. The department / section sheet (3 steps)**

```
Prepared (section staff) -> Checked by Section / Department Head -> Received by Store
```

1. Section staff open **Purchase Requisition**, fill the items and press **Submit Requisition** (or **Save as Draft** to finish later).
2. The Section Head (or the Department Head if there is no section) finds it under **Requisition Approvals** and presses **Approve**, or **Return** with a note so the requester can correct it and submit again.
   Before approving, the head can change a quantity (**Change Quantities**, enter 0 if a line is not approved) and **add items** their staff forgot (**Add Items**: pick the item, the quantity, an approximate rate if known, and give a reason). Stock and last purchase are filled in for each added item, and the History lists what was added and why. An item already on the sheet is changed under **Change Quantities** instead. Only the head the sheet is waiting for can add items; later approvers (Finance, Operation) can change quantities but not add items. **The Store** (users with the Store correction right) can edit any department's requisition and add items to it from the moment it reaches the Store until it is merged into a Final Requisition or approved: in **Purchase Requisition** (All Requisitions) and **Requested** such a row has an **Edit** button, which opens the ordinary form where lines can be changed, removed or added, and the requisition page has an **Add Items** card (give a reason; it is saved in the History as done by the Store). An item already on the sheet is changed with **Change Quantities** or **Edit** instead. Adding items does not approve the sheet: press **Approve** when ready.
3. Any Store user opens **Requisition Approvals** and presses **Received**.
   For a Store user, the number on **Requisition Approvals** counts the sheets waiting for the Store to press **Received**, and any waiting for that user by name. Sheets still with a head, already received, or with a later approver (Finance, Operation) are not counted.

**Who sees a requisition, and when.** A requisition is shown to people in the order of its approval, never ahead of it. While it is with the Section / Department Head it is shown only to the person who raised it, that head and Admin. It appears for the Store side (Store, Store Head, Management) only after the head has approved it. On an Individual sheet, Finance & Commercial Head sees it when the Store has received it, and Operation Head when Finance has approved it. Each person named on a sheet's approval plan sees it from the moment it reaches them and keeps seeing it afterwards. Nobody else sees it: a department head who is not the one assigned to check a section's sheet does not see it either. If a sheet is returned, it goes out of sight of everyone but its raiser and the head until it is approved again. Admin sees everything. The same applies to the lists, **Requisition Approvals** (the **All Pending** tab shows Management only what has reached them), and the sheet's own link: a sheet not yet shown to you answers "not found". Sheets from before the stage engine keep the old rule (Management and the department's head can open them).

**What each tab is for.** The tabs above the list are one row of buttons, each with its own job:
- **All Requisitions**: every requisition, newest first, the full history. Each row has an **SL** number. The **Section** column shows the section the sheet was raised for; for a department with no sections (Accounts, for example) it shows the department, and **All** only on a Final Requisition.
  Who sees what: the Store team and Admin see every requisition that has reached the Store. A user on the **Management** role (without the Store's Received / Final Requisition rights) sees only the requisitions they raised and those where they are named in the signature approval map (for example, an Individual requisition that only another approver signs is not shown to them). Other people's drafts are never shown. The tab is then called **My Requisitions**.
  The Store's queue is for the Store team only; a Management user sees only what waits for them. **Department Review** lists only the sheets you can actually open (for a Management user, the ones whose approval map names you), so every row opens. An unsubmitted **Draft** is shown only to the person who raised it (and Admin).
  **Requisition Approvals** has three views: **Waiting for me** (needs your decision now), **Approved by me** (every requisition you have already approved, newest first, with a **View** button, so you can look back even when nothing is waiting) and, for Admin / Management, **All Pending**. When nothing is waiting, the page links straight to **Approved by me**.
- **Requisition Approvals**: what is waiting for you personally, at the step Admin gave you.
- **Requisition Approvals** (for the Store): the Store's work queue. By default **Show: Needs Store action** lists only sheets waiting for **Received** and received Monthly sheets waiting to be merged, oldest first. Sheets that have moved on (approved, with Finance, merged) are not repeated here; find them in **All Requisitions**, or choose **Show: Everything sent to Store**. The **Status** filter appears only in that second view, because every row of the queue has the same status. The queue opens on **All months**, so work from an earlier month (for example last month's received Monthly sheets waiting to be merged) is never hidden; the **Everything sent to Store** view opens on the current month. **Ready to Merge** also shows every month, with the tick boxes and **Merge into Final Requisition**.

Store users do not raise sheets for another section. Each section raises its own, and the Store raises only for itself.

**2. The final sheet (one per month)**

The same items come every month, so the Store joins one month's received sheets into one final sheet.

1. In **Requisition Approvals**, open **Ready to Merge**, press **Select all** (or tick the received sheets of **one month**) and press **Merge into Final Requisition**.
2. Check the list on **Review Before Merge** and press **Create Final Requisition**. The Store user who merges is shown as **Prepared by**.
3. The final sheet then goes through the approvers set by Admin, normally:

```
Store Head -> Finance & Commercial -> Operation Head (final approval)
```

Each approver finds it under **Requisition Approvals** and presses **Approve** or **Return**. The final sheets are listed under **Final Requisitions**.

**What the Final Requisitions list shows.** Only the sheets made with **Merge into Final Requisition**. The **Merged From** column says how many requisitions are in each one and names their sections. If the sheet was cancelled, it says **Its requisitions were released**.

**Older requisitions the Store raised directly.** Before 29 December 2026 a Store user could raise a Final Requisition without merging. Those are no longer under **Final Requisitions**. Find them in **All Requisitions** with an **Individual** badge (also under the **Individual** tab), because they were approved on their own and never merged. Only where they are listed has changed: the number, items, amounts, approvals, PDF and purchases stay as they were. Open one and its **Level** says **Raised directly by the Store**.

If a final sheet is deleted or cancelled, its department sheets become free to merge again.

**The Month column.** Every requisition list (**All Requisitions**, **Final Requisitions**, all the views of **Requisition Approvals** and **Department Review**) has a **Month** column, for example **Dec 2026**. It is the month of the requisition's own date, the same month the **Month** filter uses, not the month it was approved.

**Finding a requisition you approved.** **Approved by me**, **Waiting for me** and **All Pending** have the same search row as the other lists. Type part of the requisition number, the name of the person who raised it, an SKU or an item name in **Search** and press **Filter**. You can also choose the **Month** of the requisition, the **Section**, and the **All / Monthly / Individual** tabs. **Approved by me** has **Status now** too, for example to see only those that are **Approved**. **Clear** shows everything again.

**Going to another requisition page.** Every requisition page has the same buttons at the top right: **Monthly Report**, **Category Summary**, **Final Requisitions**, **New Individual Requisition**, **New Monthly Requisition** and, for those who use them, **Monthly Window** and **Department Stock**. The button of the page you are on is left out. You see only the pages you may open. **Monthly Report**, **Category Summary** and **Requirement vs Issue** show the page buttons without the two **New** buttons, next to their PDF and Excel buttons.

**Choosing a month.** On **Purchase Requisition**, **Requisition Approvals** (Store) and **Department Review**, and also on **Receiving**, **Issues**, **Receiving Report**, **Issue Report**, **Category Summary**, **Monthly Report**, **Stock Report** and **Bill Tracker** (Challan month), the **Month** filter is a button that shows the month, for example **December 2026**. Press it to open a grid of the twelve months: press a month to choose it. Use **2025** / **2027** at the top to change the year, **This month**, **Last month** or **All months** for a shortcut, and **Prev** / **Next** beside the button to step one month back or forward. On the three requisition lists the list changes by itself: you do not press **Filter**, and the other filters you set (status, section, search) stay. On the other screens, choosing a month reloads the page with it. **All months** is offered where the screen can show every month (Receiving, Issues, the two reports and Bill Tracker), and not on Category Summary, Monthly Report and Stock Report, which always show one month. The address in the browser follows, so you can reload or share the page. The current month has a small orange dot, and months in the future cannot be chosen. With the keyboard, use the arrow keys in the grid, **Enter** to choose and **Esc** to close.

**Working on a long requisition (New and Edit).** On a computer, the requisition form shows a scroll bar at the right edge of the screen: drag it to move up or down. A bar also stays at the bottom of the screen while you scroll. It shows how many items are on the form and has these buttons:

- **Top** and **Bottom**: go straight to the first or the last part of the form.
- **Add Another Item**: adds a new line at the end and takes you to it, ready to choose the item.
- **Save as Draft** and **Submit Requisition**: save from wherever you are, with no need to scroll to the end.

On a phone, these buttons are at the end of the form.

**Moving around the items table.** The items table of a requisition (and of the Monthly Report) is wide. It scrolls inside its own box, so its scroll bar is always on the screen: you do not have to scroll down a long list to reach it. The column headings and the Total stay in view. You can also click and hold anywhere on the table and drag it left, right, up or down with the mouse; Shift + mouse wheel moves it sideways.

**Choosing the months of To Be Procured (Store).** A Monthly sheet shows **To Be Procured for 1 month** and, beside it, the extra months you choose. Until you choose, they are 2 and 3 months.

1. Press the **Months** button. It is on **Review Before Merge** (above the items), on the page of a Monthly or Final requisition (above the items) and on the **Monthly Report** (beside **Month**).
2. Press the months you want, from 2 to 12, up to four. Press a month again to take it out. 1 month always shows, because it is the quantity to buy.
3. On the Monthly Report press **Show**. On a requisition press **Save**. On Review Before Merge the choice is saved when you create the Final Requisition.

The PDF and Excel follow your choice. With three or four extra months the PDF text is a little smaller, so the sheet still fits on A4. The Monthly Report and Review Before Merge remember your last choice in your browser. The months of a requisition can be changed until it is approved; after that they stay as approved. Older requisitions keep 2 and 3 months. On the screen the items table fills the page for any number of months; with more months than the page can hold, scroll it sideways.

**Adj. Qty: buy more or less than calculated (Final Requisition, Store only).** **To Be Procured for 1 month** has an **Adj. Qty** column beside the calculated **Qty**. It starts with the calculated quantity. Change it and the **Amount** follows: Amount = Adj. Qty x Rate. The extra months of that item follow too: **Qty for 2 months = Adj. Qty x 2**, for 3 months x 3, and so on. Example: Adj. Qty 300 at rate 396 gives 118,800 for 1 month, 600 pieces and 237,600 for 2 months, 900 pieces and 356,400 for 3 months.

*While merging:*

1. Open **Purchase Requisition > Requisition Approvals > Ready to Merge**, tick the requisitions and press **Merge into Final Requisition**. The **Review Before Merge** page opens.
2. In **Adj. Qty**, type the quantity you want to buy: lower, higher, or 0 to buy nothing. A changed box turns yellow, and the Amount and the Total change at once. Press **Enter** to go to the next item.
3. Choose the **Months** you want to see. You type Adj. Qty once, for 1 month; the extra months are worked out from it.
4. Clear a box to go back to the calculated quantity. **Reset** does this for every item.
5. Press **Create Final Requisition**.

*After merging:* open the Final Requisition, change **Adj. Qty** in the items table and press **Save Adj. Qty**. The Store team can do this until the requisition is submitted. After that the approver it is waiting for, for example the **Store Head**, can do it at their step and must write a reason. Every change is kept in the **History** with the old and new quantity.

- An item whose Adj. Qty you did not change keeps the usual planning quantity for the extra months (last month's consumption plus 10%).
- **Qty Requested** is never changed, so you can always see what the sections asked for.
- Purchasing, the PO, the Category Summary and the Monthly Report use the Adj. Qty. The PDF and Excel of the Final Requisition print both quantities.
- If the **Qty Requested** of an item is changed later, its Adj. Qty is cleared and calculated again. Check it once more.
- Only the Store side sees Adj. Qty. Other approvers see Qty Requested and its amount, as before.
- It is on Final Requisitions merged from this update on. Older ones stay as they were.
- **Final qty** and **Needed qty** are no longer on Review Before Merge; Adj. Qty takes their place.

**To Be Procured for 2 months, 3 months and more (Monthly sheets, Store only).** On a **Monthly** requisition, the **Final Requisition** and the **Monthly Report** (screen, PDF and Excel) the two old blocks **Store Acknowledgement on GRN** and **Accounts Acknowledgement on Pmt** are replaced by planning groups, one for each extra month you choose (2 and 3 to begin with), each with **Qty**, **Rate** and **Value**:
- **Qty** = Consumption (Last Month) x the number of months, plus 10%, rounded to a whole number. Example: consumption 4 gives 9 for 2 months (8.8) and 13 for 3 months (13.2).
- **Rate** is the **Rate Appx.** of the line, or its last purchase rate when none is set. **Value** = Qty x Rate.
- The **Total** row (and each **Category Sum**) shows the value of each group on its own.
- The extra month groups are for planning only. Purchasing follows **To Be Procured for 1 month**. Because 1 month comes from the quantity requested and the other groups from last month's consumption, a longer period can show a smaller quantity than 1 month. Only the Store sees these figures; for everyone else the cells are empty.
- An **Individual** requisition has neither the planning groups nor the acknowledgement blocks: its table is shorter by those four columns.

**Formulas in the Excel download.** The Excel of a requisition (single sheet, Final Requisition and Monthly Report) shows how each figure is worked out: click a cell and read its formula. **To Be Procured** (for 1 month on a Monthly sheet) = Requested - Stock in Hand + Safety Stock (no Safety Stock on an Individual sheet), never below 0; **Amount** = To Be Procured x Rate Appx.; **Qty for 2 or more months** = Consumption (Last Month) x the number of months, plus 10%, rounded; **Rate** = Rate Appx., else the last purchase rate; **Value** = Qty x Rate; **Category Sum** and **Total** add the lines. Change a quantity in Excel and the rest follows. The first group on a Monthly sheet is headed **To Be Procured for 1 month**. (On a Section-wise tab, To Be Procured stays a plain figure because the stock there is shared out between sections.) Figures the Store alone sees are empty for everyone else, so no formula gives the stock away.

**The Final Requisition by category.** The final sheet lists its items by category, the largest spend first (the same order as the **Category Summary**), with a **Category** column after **Type**. After each category a highlighted **Category Sum** row shows that category's quantity, quantity to buy and amount. **PDF** opens the sheet as it reads in a new tab, and **Excel** downloads it. **PDF by Category** and **Excel by Category** add one page or sheet per category after it, as the Monthly Report does. Excel is set for A4 landscape, one page wide, with the table heading repeated on every page. The Excel is made for a black-and-white printer: black text on light grey headings, black borders on every cell, and no merged cells, so you can select and copy any cell. The signature boxes at the bottom run from the left edge to the right edge of the page. In the Excel each box has three lines: the caption (for example Prepared by), the name in bold italic, and the designation. The signing date is on the PDF and next to the name in the top block. Item rows are tall enough to read and write on. The page has wider side margins so the left and right borders are not cut in print, short values such as the unit (Square Feet, Kilogram) stay on one line, the labels in the top block stay on one line, and there is clear space between the last item and the signatures. The **Monthly Report** (PDF and Excel) has the same plain look: light grey headings, black text and borders, no merged cells, and the signature boxes spread edge to edge. To print a requisition straight from the screen, open it and press **Print**; it prints the same document as the **PDF** button, without saving a file first.

The **Category Summary** is built from the same lines, so its category amounts and total are the Final Requisition's figures. The **Monthly Report** recalculates stock across sheets, so its totals can differ slightly.

**Stock Report: Stock by Unit.** A total quantity across Piece, Kg, Carton and Box means nothing, so the Stock Report no longer shows one. The **Stock by Unit** card shows the three units with most items and their stock; **View all** lists every unit. It follows the filters (month, category, supplier, status). A unit written several ways (Pcs, Pieces, Piece) is counted as one, under the spelling most items already use, and new items are saved with that one spelling. The Total row of the table is unchanged.

**Two approval lists in the side menu.** **Requisition Approvals** (top of the menu, under Dashboard) lists the *purchase requisitions* waiting for your decision. **Payment Approvals** (under Approvals) lists the *payment requests (PRA)* waiting for your check or approval. Each has a red number when something is waiting for you. You see only the lists that apply to your role.

**Requisition items: search.** On a requisition (including a merged Final requisition), the **Items** table has a search bar above it. Type in **Search items** to find items by SKU, name, specification, section or remark (separate several words with a comma, for example *tape, oil*); choose a **Category** and/or a **Section** (an item asked for by several sections is listed under each of them); the count shows how many items match, and **Clear** shows all again. While a search or category is on, the Category Sum rows are hidden. The table uses larger, darker type so it is easy to read.

**Stock Report: Idle Time (stock that is not moving).** The **Idle Time** column, just before **Remarks**, shows a time on **every item that has stock**: how long since the item last moved, meaning its last **receiving** or its last **issue**, whichever is later. An item with no receiving and no issue recorded is counted from its stock count date (or, if there is none, from the day it was added to the Item Master). It is written in years, months and days: **3 y 9 m 13 d** for a year or more, **5 m 12 d** under a year, **20 d** under a month. It is counted to today (or to the end of the month if you look at an earlier month). Only an item with no stock, or one not counted yet, shows a dash. The colour: grey under 30 days, yellow 30 to 89, orange 90 to 364, red for a year or more. Hover it to see the total days and the date it is counted from. To list slow items, use the **Idle stock** filter: **All in stock**, **30+ days**, **90+ days**, **180+ days** or **1 year +**; the longest idle comes first. The PDF and the Excel download have the column too, and both follow the filters you set: with **30+ days** chosen, **Download PDF** and **Download Excel** contain only those items.

**Stock Report: the Order? column.** The first column is a small sign with one short word, so the table has more room: **Out** (Out of Stock), **Order** (Place Order), **Low** (Low Stock), **No count** (Not Counted Yet) and **Ok**. Hover the sign to see the full name. The PDF and the Excel download still print the full name.

**Large requisitions.** A Final Requisition can have well over a hundred lines. The form sends the lines as one package, so every line, the quantities and the Submit button always reach the server. The Store Head can merge and submit a Final Requisition; their own Store Head step is then approved when they submit, and Finance & Commercial Head and Operation Head approve it as usual.

**3. An Individual requisition**

```
Prepared (section staff) -> Section / Department Head -> Received by Store -> Finance & Commercial Head -> Operation Head (final approval)
```

It is never merged. The approvers are set by Admin in **Admin > Requisition Signatures**, under **Individual Requisition**. HR Audit is not part of the Monthly (final) or the Individual steps. An Admin can still add it back in Requisition Signatures. When Admin saves a change there (a box removed, added, or given to another person), sheets already on their way follow it for the steps they have not reached yet. Steps already signed stay as signed. Example: a sheet waiting for the Finance & Commercial Head moves to the Operation Head when Admin removes the Finance box, and its PDF shows the new boxes.

**To Be Procured.** The system works out the quantity to buy for each item: **Qty Requested − Stock in Hand + Safety Stock**, as a round figure. Example: Qty 420, Stock 180, Safety Stock 42.54 (shown as 43) → 420 − 180 + 43 = **283**. If the stock already covers the request and the safety level, To Be Procured is 0. **Individual requisitions do not add Safety Stock**: To Be Procured is Qty Requested − Stock in Hand (the Safety Stock is still shown for reference). Amount = To Be Procured × Rate. All quantities on a requisition (screen, PDF and Excel) are shown as round figures; rates and amounts keep 2 decimals.

**Who sees stock figures.** Hand stock, safety stock and the other stock details on a requisition are shown only to Store, Admin and Management. Other departments see their items and quantities only.

**Admin: who approves.** Admin sets the steps and the person for each step in **Admin > Requisition Signatures**. Nothing in the code needs to change when a person changes. Saving also updates the steps still to come on open requisitions; the message after saving says how many were updated.

### 5.1b Editing a long requisition (a Final Requisition with hundreds of lines)

- The page opens in a couple of seconds, however many lines it has. The item list of a line is filled in when you first click that line's **Item Name** box; until then the box simply shows the chosen item.
- Stock, safety stock and last purchase of every line come in one go when the page opens (and again if you change the **Requisition Date**).
- **To Be Procured** = Qty requested − Stock in Hand + Safety Stock (rounded), never below 0, and **Amount** = To Be Procured × Rate. The **Total Amount** under the lines uses exactly this rule, so it is the same figure the saved requisition and its View page show. (It used to leave Safety Stock out, which made the total on the edit page smaller than the saved one.)
- If you change a line's **Category** after choosing its item and the item is not in that category, the item is cleared and you must choose it again.

**"You are the Store Head approver for this sheet" when submitting.** The person who prepares a sheet cannot approve it. The Store Head preparing the Final Requisition is allowed (the Store Head step then counts as approved by them). If Admin set the Store Head box on **Requisition Signatures** to a named person, that person is allowed the same way as long as they are the Store department head. Any other approver preparing their own sheet is refused: ask another person to prepare it. Admin can give someone that job without changing their role (section 5.1a).

### 5.1a Giving someone the Final Requisition or the Category Summary

Admin can give a person these two Store requisition tasks without changing their role.

**Open it:** **Admin, Users**, open the person, in the permission list find **General Stock**.
- **Purchase Requisition, Prepare Final Requisition**: the person can see the Store's queue under **Requisition Approvals** and every requisition, and merge the departments' sheets into the Final Requisition, like the Store team. They also see the stock figures on the lines.
- **Category Summary (view + export)**: the person can open **Category Summary** and download its PDF and Excel. Nothing else of the Store's desk opens with it.

In the permission list each section (Items, Receiving, Purchase Requisition and so on) is one line with a labelled box for every action it has, so nothing hides off to the right. **Select all** on a line, or at the top of a module, ticks every box you may change there; it turns into **Clear** when all are ticked. Boxes that come with the role stay locked.

Both start with **Purchase Requisition, View** (they need it to reach the screen). Untick a box to take the task away again. The Store, Admin and Management roles already have them.

### 5.2 Item Master: adding and approving items

1. A Store user adds a new item in **Items**. It shows **Pending Approval** and cannot be used until it is approved.
2. The **Store admin** gets a message (bell icon), opens **Items** and presses **Approve** (or rejects it).
3. Items added by the Store admin or Admin are approved straight away.
4. The Store admin and Admin can **Edit** an item. A change to the item name or unit shows everywhere the item is used (stock, receiving, issue, requisitions, reports), because every screen reads the same item.

### 5.3 General Stock purchasing: Comparative Statement, Internal PO and receiving

This is for the **Supply Chain General** desk: the people who buy the factory's general stock (consumables) after a requisition is approved. It is separate from the buyer-order Supply Chain (BOM, booking, PI, payment request). A Supply Chain General user does not see those screens.

**The flow**

```text
Final or Individual requisition approved
  -> To Purchase (items waiting)
  -> Comparative Statement (CS): compare suppliers, choose one per item
  -> CS checked, then approved
  -> Internal PO (booking with an internal PO number)
  -> PO authorised
  -> Store records the goods "Against PO"
```

**1. To Purchase.** Open **General Stock Purchasing, To Purchase**. It lists every item of an approved Final or Individual requisition that is not on a Comparative Statement yet, with the quantity left to buy and the last rate. Tick the items (or the whole requisition) and press **Review & Make CS**: a **Review Selected Items** page shows only what you ticked, by category, with the quantity, last rate and requisition. Check it, press **Remove** beside any item that should not be there, then press **Make Comparative Statement** to open the statement. **Back to list** returns to the list with your ticks kept. An item you have not ticked stays in the list. If a requisition has no items here, everything on it is already on a statement.

**Picking from a long list.** Click anywhere on an item's row to tick it, and hold **Shift** while clicking to tick every item between two clicks. With many items the categories start closed: press **Show items** on one (or **Open all**), and the ticks on it are counted on its heading. The ticks stay while you search or filter, so you can search "chemical", tick, search "tape", tick, and make one statement. An item you tick leaves the long list and appears in the **Selected items** table at the top (item, specification, UoM, quantity, last rate, category and requisition), so the list below gets shorter as you pick; **Remove** in that table puts the item back in the list, and **Clear selection** empties it. In **Search** you can type several words separated by a comma (for example `chemical, tape`) to see any of them.

**By category or by requisition.** The list is grouped by **Category** by default. Choose **Group by: Requisition** (it is chosen for you when **Requisition type** is **Individual**) to see one block per requisition, with its number, **Individual** or **Final**, the section, who requested it and the date. Each block has its own button, **Make CS for this requisition only**, so one department's one-off need becomes its own Comparative Statement in one click. Narrow the list with **Section** or **Requisition**, and with Requisition type, Category or the search box. In the by-requisition view the last column shows each item's category.

**1a. Long monthly lists (200 to 500+ items).** The list is grouped by **category** (Electrical, Stationery, Cleaning and so on), because each supplier type gets its own Comparative Statement. Use the **Category** filter to look at one, or press **Make CS** on that category (hover it to see which category it is for) to start a statement for just that category in one click. You can still tick single items, a whole category (the box in its heading) or **Select all shown**. Items with no category appear under **Uncategorised**.

**2. Make the Comparative Statement.**
1. **Suppliers compared.** Two supplier columns are open. Pick a saved supplier from **From supplier list** (name, phone and address fill in) or type one. Add terms such as "Excluding VAT. One month credit along with work order." Press **Add supplier** for a third or fourth (up to 4). Tick **Recommended supplier** on the one the committee prefers.
2. **Items and rates.** For each item enter the quantity (never more than is left on the requisition), the specification or brand, and each supplier's **unit price**. The lowest price on an item turns green. The circle beside a price chooses that supplier for that item: the lowest supplier is ticked for you when you type prices, and you can tick another supplier's circle to choose that one instead (a note says it was chosen manually). The chosen price is shaded, and that is the supplier the purchase order goes to. **Choose lowest price for every item** and **Choose recommended supplier** do it for all items at once.
Once a supplier's name is entered (typed or picked from the list), the price table shows that name as the column heading and in the "priced" count, instead of "Supplier 1/2/3".

3. **Entering many prices.** Use **Find an item**, the **Category** filter and **Show: Items still missing a price** to work through the list. The small pills under the filters count how many items each supplier has a price for (a pill turns green when every item is priced) and how many items have a supplier chosen. The help text was taken off the screen to keep it clean; hover **Copy item list** for a one-line reminder. The column headings stay on top while you scroll down the items. Use **Freeze columns** to keep the item columns (Item, or Item up to Qty, Specification or Current supplier) on screen while you scroll sideways to the later suppliers; choose **None** to unfreeze. Your choice is remembered on this computer. Press **Copy item list** and paste into Excel to send suppliers the items in the order shown. When a quotation comes back in that order, copy its price column in Excel, click the first price box under that supplier and press **Ctrl+V**: every price drops into its row (copy two columns to fill two suppliers at once; text such as "Tk 1,040" is read as 1040). **Enter** moves down to the next item. The statement prints with a heading row for each category.
   - **Comment (optional).** Each supplier has a **Comment** box. Use it only when a supplier needs a note, for example "N.B. The model offered does not match the sample." It prints on the form, highlighted, above that supplier's terms and address. Leave it empty for the others.
4. Write the **Recommendation from committee members**.
   - Under it, **Signature boxes on the printed form** starts with the boxes Admin set in **Settings → CS Signatures** (see below) and lets you change them for this sheet only. You can set the titles printed at the bottom (up to 5; the standard ones are Jr. Executive - SCM, Manager - SCM and Approved By). For each box choose whose name and date fill in automatically (the person who prepared, checked or approved the sheet) or **Blank signature line** for a box that is signed by hand, for example a Director. Clear a title to drop that box.
5. Press **Save Draft**, or **Save & Send for Checking**.

**Excel and PDF.** On the Comparative Statement page press **Excel** to download the statement as a spreadsheet laid out like the printed form: the items, each supplier's specification, unit price and total, the chosen supplier's price shaded green, the totals, the supplier terms, the recommendation and the sign-off names. Prices and totals are real numbers, so you can sort or calculate on them. The **Print / PDF** copy uses smaller type (7 pt) and tighter rows so that far fewer pages are needed; the screen keeps the larger type.

**Signatures never print alone.** On the PDF the last three items always travel with the totals, the recommendation and the signature boxes, and the column headings repeat at the top of every page. When the sheet is long and the closing block does not fit on the last page, those items move to the next page with it, so the signature boxes are never on a page of their own.

**On the printed form** the columns are sized to what they hold: the amount columns are narrow, and the Current Supplier column is wide enough for a supplier's name on one line, so the rows stay low. The chosen total, the Recommendation box and the sign-off boxes always stay together on one page, so the signature boxes never print alone on a page of their own. Only the unit price of the **chosen supplier** of each item is highlighted (the lowest by default, or the one picked by hand), one cell per item even when two suppliers quote the same price (not the whole supplier column), and the table has a border all round, including the empty cells left and right of the totals and supplier details.

**Setting the standard signature boxes (Admin).** Open **Supply Chain → CS Signatures** (Admin menu: Departments → Supply Chain). Enter up to 5 titles in print order, and for each choose whose name and date fill in (preparer, checker, approver, or a blank line). Press **Save Signature Boxes**. Every Comparative Statement follows these boxes, including sheets already made, so a change here shows on the next print. Only a sheet whose maker changed the boxes on that one sheet keeps its own. **Use Standard Three** goes back to Jr. Executive - SCM, Manager - SCM and Approved By.

Sending for checking needs at least 2 suppliers and a priced supplier chosen on every item. The statement number looks like **CS-26-27/0001** and restarts every financial year (July to June). You can split one requisition item over two statements, but never ask for more than it has left. **Print / PDF** gives the form on A4 landscape with the form code, the supplier columns, the chosen suppliers highlighted, the terms and the three signature boxes: **Jr. Executive - SCM**, **Manager - SCM**, **Approved By**.

**2a. Price comparison (on the statement's page).** Above the printed form, every viewer sees a **Price comparison** box. It is only on the screen; the printed form is unchanged.
- For each supplier: how many items it quoted, the **total of its quote**, on how many items it is the **lowest**, on how many it is **chosen**, and the amount of its chosen items. The supplier with the lowest full quote (it priced every item) is marked **lowest full quote**.
- A yellow line says what the chosen suppliers come to and what taking the **lowest price on every line** would come to, and the **difference** in amount and per cent. Under it, each item where the chosen supplier is **not** the lowest lists the chosen and the lowest supplier, both prices and the **extra cost**. Any remark on the item is shown there, so a reason for choosing a dearer supplier is visible to the checker and approver.
- If the lowest price is chosen on every line, a green line says so.
It is information only: nothing is blocked. To change a choice, **Send Back** the statement; it can no longer be changed once approved.

**3. Check and approve.** The statement moves **Draft, Waiting for Check, Waiting for Approval, Approved**.
- **Mark as Checked** is the Manager - SCM step. **Approve** is the final step, with an optional approver note (for example "take approval from internal audit before purchasing").
- **Send Back** returns it to the person who made it with a note saying what to fix; they correct it and send it again.
- **Alerts.** Nobody has to ask for a check or approval. When a statement is sent for checking, everyone with the **Comparative Statement: Check** right gets an alert (the **Alerts** button, top right) that opens the statement. When it is checked, everyone with the **Approve** right gets one, and the person who made it is told. They are also told when it is approved or sent back.
- **Menu and waiting count.** Anyone given a purchasing right sees a **General Stock Purchasing** section in the left menu (**To Purchase**, **Comparative Statement**, **Internal PO**, and **Bill Tracker** for those who may use it), whatever their role (Merchant, Account, Commercial, Supply Chain, Management and so on). A red number beside **Comparative Statement** or **Internal PO** is how many are waiting for that person's check, approval or authorisation.
- The person who made a statement can never check or approve it. One person may do both the check and the approval if Admin gave them both.
- **Cancel Statement** (with a reason) puts its items back on **To Purchase**. A statement that already has a purchase order cannot be cancelled until the PO is cancelled.


**Deleting test documents (Admin only).** Cancel keeps a document on record. To remove one for good, for example a Comparative Statement or PO made while testing, Admin opens **Comparative Statements** or **Internal POs** and presses **Delete** on its row (or on the document itself), then confirms. Nobody else sees the button.
- **Delete a PO:** the PO and its items are removed. Its Comparative Statement stays, and the requisition items it covered are counted again (a requisition marked **Purchase Action Taken** goes back to **Approved** if nothing else covers it). A PO that Store has already received goods against cannot be deleted; remove those receivings first.
- **Delete a CS:** the statement is removed and its items go back on **To Purchase**. A statement that has a purchase order, even a cancelled one, cannot be deleted until that PO is deleted. Delete the POs first, then the statement.
- Numbers are not reused: if you delete CS-26-27/0003, the next statement is still 0004 or later.

**4. Make the Internal PO.** On an approved statement tick the items in **Items to order**, press **Preview Purchase Order**, check it, then **Generate Purchase Order**. **One statement gives one PO per chosen supplier**: if different items were chosen from different suppliers, you get several POs from the same statement. When more than one supplier is chosen, a **Purchase orders by supplier** box lists each supplier with the items still to order, the amount and the POs already made, and a **Select items of [supplier]** button, so you can make one supplier's PO now and the others later. A quantity already on a live PO is never ordered twice; cancelling a PO makes its items available again. Each PO is made as a draft, with the quantities and rates of the statement. The number looks like **NOV-26-KTC-SS-009**: the month in letters, the year (2 digits), the supplier (up to 3 letters from its name), the person who made the PO (2 letters from their name) and a serial number that keeps counting through the financial year (July to June), so no two POs ever share a number. POs made before this keep their old number, for example PO-26-27/T-081. **Reference No.** starts empty on a new PO: type the supplier's reference there. Admin or a department head can change the number's layout under **Purchase Order Setup, PO number format** (for example to bring back the older PO-26-27/T-081 style); the serial part is always required. Open the PO and press **Edit** to change the date, reference, consignee, terms and remarks. **Terms of Delivery** has one box per line, up to 5 lines: press **Add Line** for the next one. **Remarks** works the same way with **Add Remark**; each remark prints numbered (1., 2., ...) in a **Remarks** box under the amount in words. The Remarks box prints even when empty, so a remark can be written in by hand. The logo and company print in one bordered box, with the **Consignee (Ship to)** under it, lined up with the PO number table on the right. **Supplier (Bill from)** and **Mode / Terms of Payment** sit side by side, always the same height, then **Terms of Delivery** in a full-width row (label on the left), so a five-line Terms of Delivery leaves no empty box. Headings and the total use light grey, not dark blue, for plain black-and-white printing. The **PURCHASE ORDER** title is centred at the top. The PO's status (Draft, Checked, Cancelled) is shown on the PO screen, not on the print, so check it there before you send a PO. **Reference No.** can be changed on the PO screen with **Save Reference** at any time until the PO is cancelled, even after it is checked or authorised (a supplier's quotation reference often comes later). The signing lines over **Checked By** and **Authorised Signatory** are only as long as the caption, and the whole order prints inside one square border drawn close around the content. The company name and address sit beside the logo, and the items table shows ten rows (the items, then blank rows to ten). The **items table cannot be edited** (item, quantity, rate, due on and remarks come from the approved statement), and the **BIN number (0056353810406) is fixed** for every PO. **Print / PDF** gives the purchase order on one A4 portrait page: letterhead with the logo, PO number, date, reference and BIN, then supplier and consignee boxes, payment and delivery terms, the items table, the total with the amount in words, and **Checked By** and **Authorised Signatory**.

**5. Check and authorise the PO (two approvals).** A new PO is a **Draft**. Approval 1: someone with the checking right, who did not make the PO, presses **Check PO** (the Checked By box); it becomes **Checked**. They can press **Send back** to return it to draft if something is wrong. Approval 2: the Authorised Signatory, who is neither the maker nor the checker, presses **Authorise PO**; it becomes **Issued**. Store can receive only against an Issued PO. When every item of a requisition is on an issued PO, the requisition shows **Purchase Action Taken**; cancelling a PO puts it back to **Approved**. A PO that Store has received goods against cannot be cancelled. The printed PO carries the Humana logo and shows DRAFT or CHECKED until it is authorised.

**6. Store receives against the PO.** On **General Stock, Receiving, Record Receiving**:
1. Choose the **Supplier Name**. **Against PO** then lists only that supplier's open POs. A PO still waiting for check or authorisation is named under the box as **Not ready yet** and cannot be chosen. If you change the supplier, a PO of the old supplier is cleared. Its items are removed from the list too, and a message under **Against PO** says how many. Items you added yourself that are not on that PO stay. The same happens when you change **Against PO** from a PO to **Independent**. To bring the items back, choose the supplier and the PO again; quantities you had typed must be entered again. You can also choose the PO first; the supplier fills in by itself.
2. Choose the PO in **Against PO** (required). One line for every item still to come is filled in, with the quantity left and the PO rate. Under each item you see what was ordered, received and left. Change the quantity to what actually arrived and the rate to the invoice rate if it differs.
3. **Goods with no PO:** choose **Independent** and write the **Independent Reason**. If a challan has items with a PO and items without, choose the PO and add the other items as usual: they are marked **received as Independent**, and one reason is asked for them.
4. Press **Record Receiving**.

The system refuses a PO from another supplier and more than the PO still expects. The PO shows **Partly Received** then **Received**, and its page shows what is still to come.

**Seeing the PO of a receiving.** **Purchase History** and the **Receiving Report** (screen, PDF and Excel) have a **PO No** column. **Independent** means the item was received without one; Purchase History shows the reason under it. A dash is a receiving recorded before the PO was required. Type a PO number in **Search**, or use the **PO** filter (**With PO** / **Independent**).

**Excel import and the PO.** The sample template has two more columns at the end: **PO No** and **Independent Reason** (called No PO Reason in the first template; those files still upload). While the PO is required, every row needs one of them. The same checks as on the form apply; a delivery with a refused row is left out and the row is named on the screen.

**Receiving PO Rules (Admin).** Open **Admin, Requisition Setup, Receiving PO Rules**. Choose whether **Against PO** is **Required** or **Optional**, who can receive as Independent (without a PO), and who can change the PO of a saved receiving (everyone, or only the users you select). Admin can always do both. Press **Save Rules**; it works from the next receiving.

**Dashboard.** On **General Stock, Dashboard** anyone who can open Comparative Statements or Internal POs sees a **Purchasing** panel above the stock figures: items waiting to be purchased, statements waiting for check or approval, POs waiting for check or authorising, POs open for receiving, a chart of statements and of POs by stage, the ordered value per month, the waiting items by category (click a category to open it on To Purchase) and the latest POs. Each tile opens the list it counts.

**Choosing from a search box.** In boxes such as **Supplier Name** and **Item Name**, type a few letters and press **Enter** or **Tab**, or click the name. The name you chose shows in the box at once. To change it, click the box, type again and choose another name.

**Correcting a receiving.** In **Purchase History** each item line has an **Edit** button (Store, Admin and Management). It opens the line so you can change the Qty, Unit Price and Remarks, and the RCV Date and Supplier. RCV Date and Supplier are shared by every item on the same GRN, so a change there reaches all of them. **Against PO** adds, changes or removes the PO of that one item: the list shows the supplier's open POs that have the item, and **Independent** asks for a reason. The quantity received on the old PO and the new PO is updated at once; the stock does not change. The quantity cannot go above what the PO still expects. To move a GRN to another supplier, first change the PO of its other items. An old receiving can be linked to its PO here. GRN No, Challan No and Challan Date are locked. Qty cannot be set below what has already been issued. **Remove** stays with Admin and Management.

**Correcting a Challan No.** Admin can change the **Challan No** in the same Edit box. The new number is written to every item on that GRN. Other users see it locked unless Admin gives them the right: **Admin, Users**, open the person, in the permission list find **General Stock**, line **Receiving**, tick **Edit Challan No** and save. The person also needs **Receiving, Edit** to open the Edit box. A challan number that already has the same item, supplier and remark is refused. GRN No and Challan Date stay locked.

**Why Remove still shows after I untick Receiving, Delete.** On **Users & Roles** the **Whole module** row (View, Edit, Delete...) covers every section of General Stock at once. While **Whole module, Delete** is ticked, the user can still remove receiving lines even if **Receiving, Delete** is empty. That empty box is now shown in amber as **Delete (via Whole module)** to say so. To stop it: untick **Whole module, Delete**, then tick **Delete** on only the sections that should keep it (for example Items and Issues). The same applies to **Edit**.

**Who can see a requisition before it is submitted.** A requisition kept as **Draft** is private to the person who raised it (Admin and Management can still see it). It does not appear in the Store's list, **Requested** queue or counts. A department requisition also stays out of the Store until the section head has checked and accepted it; it appears for the Store only after that. The Store always sees the requisitions it raised itself.

**Checking Receiving without entering it.** A person who has only the **Receiving: View** right opens **General Stock, Receiving** and sees a **Receiving summary** (deliveries, items, value, suppliers and POs awaiting delivery this month) and the full **Purchase History** to check. The **Record Receiving** form, **Import** and drafts are hidden; they appear for people with the **Create / Entry** right (and for the Store, Admin and Management roles).

**Who can do what (Admin).** Admin sets this in **Admin, Users, Portal Access** (or the permission list under **General Stock**):
- The **Supply Chain General** role can see **To Purchase**, make and edit Comparative Statements, and make and edit Internal POs. It cannot check, approve or authorise.
- **Comparative Statement: Check**, **Comparative Statement: Approve** **Internal PO: Check** and **Internal PO: Authorise** are given to the right people one by one. The switches can be on in any mix: for example Approve alone stays on after you save, even though Check and the PO switches are off.
- Store needs no purchasing right to receive against a PO. The form code printed on the CS, the consignee and BIN printed on the PO, the PO number code (T) and the first number of the year (`PURCHASING_PO_FIRST_NO`, so the system carries on after the last hand-booked PO) and the minimum number of suppliers are in `config/purchasing.php`.


### 5.3b Suppliers (Supply Chain General)

**Adding suppliers.** Open **General Stock Purchasing, Suppliers** (the **Suppliers** button beside **To Purchase**, or **Suppliers** in the left menu). Press **Add Supplier**, enter the name (and, if you have them, contact person, phone, email and address) and press **Save**. Press **Edit** on a row to correct the details or make the supplier **Inactive**. This is the same supplier list the Store uses on Receiving, so a supplier added here can be picked there.

**Adding a supplier in General Stock (Store).** On **General Stock, Setup, Suppliers**, fill the name (and contact person, phone, email and address if you have them). Open **Bank details (optional)** to enter the bank name, branch, account name, account number, routing number and SWIFT code, then press **Add Supplier**.

**Seeing what was bought from a supplier (Supply Chain General).** On **General Stock Purchasing, Suppliers**, press **View** on a row (or the number under **Purchases**). The supplier page shows the contact and bank details and the full purchase history: item, GRN no, challan no, challan date, quantity, rate and amount, with the totals on top. It is read-only; use **Edit** on the list to correct the details.

**Editing a supplier in General Stock (Store).** Open **General Stock, Setup, Suppliers**. Press **Edit** on a row: one dialog opens with the name, contact person, phone, email, address, bank details and the **Active** switch, all filled in. Change what you need and press **Save Supplier**. Press **View** to see the supplier page: contact and bank details are shown as a clean read-only card, with **Edit** beside them, next to the full purchase history (GRN, challan, quantity, rate and amount).

**Suppliers typed on a Comparative Statement are saved.** When you type a supplier's name, phone or address on a Comparative Statement and save, the supplier is added to this list automatically. Next time, choose it under **From supplier list**. If the name is already in the list (capital or small letters do not matter), that supplier is used and any empty phone or address is filled from the sheet; details already saved are not overwritten.

**Digital signature on the Comparative Statement.** Each person uploads their signature once under **My Profile, Signature** (PNG or JPG). On a Comparative Statement that has been submitted, checked or approved, the signature of the person in each box prints above their name and date, on screen and in the PDF. A draft, and a person who has not uploaded a signature, print as before (name and date only). Admin can switch this on or off under **Requisition Setup, CS Signatures, Show digital signature on the printed form**; it is on by default. The signature shown is the person's current one on **My Profile**.

### 5.4 Bill Tracker (Supply Chain General)

**What it is.** A tracker for every supplier bill (challan or invoice), from the day Store receives the goods to the day the cheque comes. It replaces the "Received Bill Tracker" Excel. Open **General Stock Purchasing, Bill Tracker** (the fourth button beside **To Purchase**, **Comparative Statements** and **Internal POs**). Supply Chain General and Admin can open it; Admin can give the right to others (**General Stock, Bill Tracker**: **View**, **Edit**).

**Bills appear by themselves.** When Store records a receiving, its bill is added to the tracker with the **Challan Date**, **Challan / Invoice No**, **Supplier**, **GRN** and **PO** numbers and the **Amount** (received quantity x price). One challan received in two deliveries is **one bill**: the GRN numbers are listed together and the amounts are added. If Store later changes a receiving, or Admin corrects its Challan No, the bill follows it and keeps the dates you entered. Bills already received before this screen existed were added once, automatically.

**The steps.** SCM dates each step: **Store to SCM**, **Bill Process**, **Bill Check**, **Bill Release**, **Audit Submission**, **Audit Release**, **Account Submission**, **Cheque Received**.
- **Waiting at** shows the step the bill is waiting for, with the days it has waited there. A row of eight dots shows the steps done (green) and the current one.
- Press **<Step> today** (for example **Store to SCM today**) to date the next step as today. Press **Update** to enter or correct any dates: each step must be on or after the one before it, not in the future, and a step cannot be dated while an earlier one is empty. To undo a step, clear its date (the latest first).
- **Days Given** is the days from the challan date to the cheque, or to today while the bill is open. Hover a dot to see a step's date and the days it took.
- **Amount on the bill**: the received value is filled in for you. If the supplier's bill differs (VAT, charges), type the bill's amount in **Update**; it is used from then on and the received value is shown under it.
- **Remarks** can be written on any bill.
- **Challan / Invoice No** can be corrected in **Update**. On a bill made from a receiving, the number is corrected on its receiving lines too, and the dates already entered stay. A number the same supplier already has is refused, and a received bill cannot be left without one. A manual bill simply takes the new number.

**Alerts.** A bill turns **amber** after **5** days at one step and **red** after **7** (change them with **Alert days** above the table). The cards at the top count the red and amber bills; click one to list them. Every morning, SCM gets one notification, **Bills waiting too long**, saying how many bills are red.

**Filters apply by themselves.** The search box, the **Open bills / Cheque received / All bills** buttons, **Challan month**, **Supplier**, **Waiting at** and **Delay** refresh the list as soon as you change them; there is no Filter button. Search waits a moment after you stop typing. **Clear** appears when a filter is on.

**Finding bills.** The cards **Waiting at each step** show how many bills (and how much money) wait at each step, with the average days that step has taken; click a step to list them. The filters are **Show** (open bills, cheque received, all), **Challan month**, **Supplier**, **Waiting at**, **Delay** and the search box (challan no, supplier, GRN, PO, remarks). **Excel** downloads the list as filtered, with the days of every step.

**One bill per supplier and challan no.** The same supplier's same Challan / Invoice No is always one row. If you added a bill by hand and Store later records its receiving, the receiving joins your row (your dates, amount and remarks stay) instead of a second row appearing. **Add Bill** and the **Update** screen refuse a Challan / Invoice No the supplier already has in the tracker; press **Update** on the existing bill instead.

**A bill with no receiving** (a service bill, for example): press **Add Bill**, enter the date, challan / invoice no, supplier, amount and remarks. While you type the **Challan / Invoice No** (here, and in **Update**), the screen warns if that number is already in the tracker: a red message when the same supplier already has it (the bill is held back; press **Update** on the existing bill instead), and an amber message when another supplier uses the same number (check that it is not a double entry). It is marked **Manual**, and only a manual bill can be deleted.

### 5.5 Requisition Tracker and Summary (Supply Chain General)

**What it is.** One row for every requisition line, from the request to the payment. It replaces the "Requisition Tracker" Excel. Open **General Stock Purchasing, Requisition Tracker**. Supply Chain General and Admin can open it; Admin can give the right to others (**General Stock, Requisition Tracker**: **View**, **Edit**). Management can look but not change.

**What fills in by itself.** Requisition date and number, requester, department, item, unit, specification, category, quantity and amount, then the **CS No**, **PO No**, supplier, **GRN**, challan and received quantity as the line moves on. Nothing is typed twice. Draft and cancelled requisitions are not shown.

**PO Qty** is what is on purchase orders (cancelled ones left out). **PO Pending Qty** (red) is what is approved to buy but not on a purchase order yet, for example an item left out of a PO or ordered in part.

**Status.** *Requested*, *In CS*, *Part Ordered* (some of the quantity is still to order), *PO Issued*, *Partly Received*, *Received* (everything to buy is ordered and has arrived). **Days Given** is the days from the requisition to the last receiving; **Days Elapsed** keeps counting until the line is received and then stops.

**Payments (Supply Chain General and Admin).**
1. On the line, press **Payments**.
2. Under **Add a payment** enter the **Amount paid**, **Paid on**, **Payment type** (Cash, BEFTN, Cheque, Other), **Paid to**, and, if an advance was settled, **Amount adjusted** and **Adjusted on**. Press **Save payment**.
3. A line can have many payments (an advance, then the balance). The tracker shows the total, the last date and the types. **Delete** removes a wrong one.

**Hold or suspend.** On the **Payments** page, **Hold or suspend** marks a line that cannot go on, with a reason. Choose **Active (clear)** to bring it back.

**Find, copy and download.** Filter by **Month**, **Department**, **Category**, **Supplier**, **Status** and **Payment**. In **Search** you can type several words separated by a comma (for example `liner, stapler`) to see any of them. The table shows 100 lines a page; **Download Excel** gives every line of the current filter.

**Summary Dashboard.** The **Summary Dashboard** button opens the figures the Excel dashboard gave: required and paid amount, completion rate, average days to complete, order status, payment type, category-wise and department-wise spending, monthly trend, top 10 suppliers, high value lines (over 50,000) and the **ABC analysis** (class A is the items that make the first 70% of the money paid, B the next 20%, C the last 10%). Filter it by month, department or category. The page now shows charts: a doughnut for order status and for payment type, bars comparing required and paid amount for the top 8 categories and departments, a monthly column chart, and a ranked list of the top suppliers. Press **Show table** (or **Show all ... in a table**) under a chart to see every figure as a table. The Watch list on the right lists what needs attention (pending lines, high value lines and so on).

**First time only: bring in the old workbook (Admin or Supply Chain General).** Press **Import old workbook**, choose the Requisition Tracker .xlsx and press **Import**. The sheet "Entry" is read. Department and payment names are tidied (for example "Maintanance" becomes "Maintenance", "BFTN" becomes "BEFTN"). A line with a Purchase Qty is taken as paid at Purchase Qty x Unit price, in its Procure Type. Importing again replaces the earlier import, so lines are never doubled; payments typed on imported lines are lost, so import once at the start.

### 5.6 Requisition to PO Report (Store)

**What it is.** One report that shows, for every requisition, how many items were requested, approved on a Comparative Statement (CS), put on a purchase order (PO) and received, and what is still pending. Nothing is typed: it reads the requisition, CS, PO and receiving. It shows quantities only, no prices.

**Open it:** left menu, **General Stock, Requisition to PO Report**. Store users, Admin and Management can open it. (The purchasing team uses the **Requisition Tracker**, 5.5.)

**The cards on top** count items: to buy, CS approved, on PO, received, **pending PO** and **pending goods**. Press a card to list only those; press it again to clear.

**The list.** **By Requisition** gives one line per requisition. **By Item** gives one line per item with its quantities. Filter by **Month**, **Department** and **Show**, or search a requisition, CS, PO, item or supplier (several words separated by a comma find any of them).

**What the figures mean:**
- **To Buy:** the To Be Procured quantity of an approved requisition. A requisition still in approval shows a dash.
- **CS Approved:** the quantity on approved CSs.
- **On PO / PO Made:** the quantity on purchase orders. A draft PO counts; a cancelled PO does not.
- **Pending PO:** To Buy less PO Made. An item left out of a PO, or ordered in part, stays here until the rest is ordered.
- **Pending Goods:** ordered but not received yet.

A department's Monthly requisition is counted after the Store merges it into a Final Requisition. Requisitions from before the system are not in this report.

**One requisition's full history.** Press **History**. The page lists every item with its CS and PO numbers, and below it everything that happened with date, time and person: submitted, approved, CS made / checked / approved, PO made / authorised / changed / cancelled, and goods received.

**Open PDF** and **Download Excel** give the list as filtered (Excel has one row per item), or one requisition when pressed on its History page.

---

## 5a. Production Reports

Before, the Line Plan and the Daily Production Report (DPR) lived in separate Excel files. Now both are in one place, and the dashboard compares plan with actual output for you.

In the left menu, **Production Reports** opens a group with Overview, Sewing, DHU Quality, Shipment Plan, Machine Efficiency, Day Details, Line Plan and Upload Excel. You see only the ones Admin gave you.

**All production data comes from Excel uploads.** Typing data in by hand (Daily Entry, Daily DHU Entry, and adding Line Plan or Shipment rows) is switched off for now. Data typed in before is kept and still counts. An old link to an entry page opens **Upload Excel** instead.

Who sees what: Admin chooses it for each person. A person sees only the screens they were given.

### Admin: give each person their own production data
Different people can upload different data, for example one person the DHU, another the Line Plan, another the Shipment Plan.

1. Open **Admin, Users** and press **Create User** (or open a person and press **Edit**).
2. Find the box **Production Data Entry**. Switch on what this person uploads:
   - **Line Plan Upload**: upload the Line Plan Excel and mark off days and duty days.
   - **Daily Production Upload (DPR)**: upload the DPR Excel.
   - **DHU Quality Upload**: upload the DHU Excel, and see the DHU Quality page.
   - **Shipment Plan Upload**: upload the Shipment Plan Excel, and see the Shipment page.
   - **Machine Efficiency Upload**: upload the Machine Efficiency Excel, and see the Machine Efficiency page.
   - **View Production Dashboards**: see the Overview, Sewing and Day Details pages that compare all the data. Leave this off for people who only upload data.
3. Press **Save**.

What the person gets: only the pages of their data, and **Upload Excel** with only their report types in the list. A person who may upload DHU cannot upload a Shipment Plan file. The **Upload Excel** permission in the full permission list still means every report type.

Good to know:
- One person can have more than one switch, for example DHU and Machine Efficiency.
- Two people can share the same report. Switch it on for both.
- To take a report away from someone, open the person, switch it off and press **Save**. Only that report is removed.
- To see who uploads what, open **Users & Roles**, then **Module Access**, and pick **Production Reports**.

After signing in, a person who only has production switches lands on their first production page: the **Overview** if they have **View Production Dashboards**, otherwise the page of their own data. If a person has no access at all yet, they land on their **Profile** with a message to ask Admin.

If a page says **You do not have access to this**, press **Logout** on that page to sign out, or **Back to dashboard** to continue. If the login page was open for a long time, the system opens a fresh login page and asks you to sign in again.

How the person uploads their report:
1. Sign in and open **Production Reports**, then **Upload Excel**.
2. In **Report**, choose the report. Only the reports given to you are listed.
3. Choose the .xlsx file and press **Upload and preview**.
4. Check the preview and press **Import**.

### Missing data alert
A yellow **Missing data** box tells people what has not been uploaded yet. Press **Upload Excel** next to a line to open the upload page with that report already chosen:
- **DPR** and **DHU**: each working day (a day the Line Plan has pieces, or a marked duty day) in the last 30 days, up to yesterday, with no uploaded data.
- **Line Plan**: when the plan ends before today.
- **Shipment Plan**: when the current month has no shipment rows.
- **Machine Efficiency**: working days that are not in the uploaded Excel. This starts after the first Machine Efficiency Excel is uploaded.

A person sees the box only for their own data on their own pages. The Overview, Sewing and Day Details pages show it for every kind of data the person can see.

### Overview, Sewing and Day Details

- **Overview** is the first screen: the management summary of the whole of Humana, from the 1st of the month up to the chosen date. From top to bottom:
  - The report date, **Month to Date** with its dates, and the floor show under the page title. If the Machine Efficiency Excel ends before the report date, a tag says **Efficiency up to** and its last date. A small amber tag appears there if the shipment, cutting/finishing or DHU file is missing.
  - If any data is missing, an amber strip above the filters lists the missing days, with a button to upload the Excel.
  1. **Six cards at the top:** Cutting, Sewing, Finishing, Shipped, Efficiency and DHU. Each shows the number, the plan or target, a ring or bar, the gap and a status (green = On track 95% or more, amber = Watch 85 to 95%, red = Behind under 85%). A card shows **No data** when its Excel file is not uploaded. **Efficiency** comes only from the Machine Efficiency Excel, against the 35% target. If that Excel ends before the report date, the card shows **Data to** and its last date.
  2. **Six smaller cards in one row:** the main reason lines stop with the **Zero-output days** next to it, the shipment at risk, output per day, output per running line and style changes. **Style changes** also shows the plan: the changes in the Line Plan, for the days that have a DPR.
  3. **Responsible Persons:** one card for each PM, with the Head and the lines. It shows the output of those lines against plan, the efficiency, the zero-output days and the result of the last day. Below them, **Head-wise Summary** has one card for each Head with the total of all lines of their PMs. Names and lines are set in **Report Settings**.
  4. **Daily Sewing Output** and **Daily Efficiency** charts. The sentence above each chart says what it shows. Move the mouse over a chart to see the exact numbers.
  5. **Zero-output Reasons** and **Zero-output Days per Line:** why lines made nothing, and how many days each line stood still. Each column is one line; its colours are the reasons. Move the mouse over a column to see the dates. You see these after the Machine Efficiency Excel is uploaded.
  6. **Floor-wise Performance** and **Line Achievement:** each floor and each line against its plan.
  7. **Line-wise Production** of the last day. Open **View line table** for the PM, the numbers and the reason of each zero-output line. **Waiting for Excel** means the Machine Efficiency Excel for that day is not uploaded yet.
  8. **Upcoming Shipments** and **Needs Attention**. Open **Data checks** to see where two files do not agree, and **View daily numbers** for the table behind the charts.
- **Sewing** shows the detailed sewing dashboard in three views. Press the buttons above the figures to change the view.
  1. **Summary:** six boxes with a small trend, the daily output against plan, what needs attention, and each line against its plan.
  2. **Daily details:** one row for each day. Press **On track**, **Watch** or **Behind** to see only those days. Click a date to open it in Day Details.
  3. **Line details:** one row for each line. Press **Review** to see only the lines that need a look, or **OK** for the others.
- **Day Details** lists every day of the month in one table.
  1. The four boxes on top show the output of the month so far, how many days were on track, the best day and the lowest day. Click the best or lowest day to open it.
  2. In **Day-wise summary**, the colours mean the same as on the Overview: green = On track, amber = Watch, red = Behind. For DHU, green is within the target. The bottom row, **Month to date**, stays in view when you scroll.
  3. Press **On track**, **Watch** or **Behind** above the table to see only those days. Press **All days** to see every day again. **Month to date** always counts all days.
  4. Move the mouse over a Cutting or Finishing figure to see the pieces.
  5. Click any day to open it below the table: first the day's main figures, then each floor and line with its line plan, DPR plan, output, status and efficiency. Use the buttons with the date before and after to move one day at a time.
- **One filter everywhere:** Month, Up to date and Floor. Choose them and press **Apply**. Press **Latest** to go back to the newest date. Cutting, Finishing and Shipped always show all floors.
- **Cutting and Finishing:** they come from the "Build up plan Vs. actual" sheets of the DPR workbook. Upload the DPR Excel again once to load them.
- **Floors:** 8th Floor = lines 1 to 6, 9th Floor = lines 7 to 17, 6th Floor = lines 18 to 24.

### Off days and duty days (holiday, or Friday swapped with another day)
A day counts in the reports when its DPR is uploaded, also on a Friday. Two marks on the **Line Plan** page tell the system about unusual days:
- **Off day:** the factory was closed. The missing-data alert does not ask for data. A plan, or lines with 0 output, left in the Excel for that day do not count.
- **Duty day:** the factory worked on a day that is usually off, such as a Friday. The missing-data alert asks for DPR, DHU and Machine Efficiency even when the Line Plan has nothing on that day.

**Example: Friday 11 December was worked, and Thursday 17 December was off instead**
1. Open **Production Reports**, then **Line Plan**, and choose the month. Go to the box **Off days and duty days**.
2. Choose 17 December, type a reason (for example: Swapped with Friday 11 Dec) and press **Mark off day**.
3. Choose 11 December, type a reason and press **Mark duty day**.
4. Upload the DPR, DHU and Machine Efficiency Excel of 11 December as on any other day.

Good to know:
- Each mark shows as a tag in the box. Press **Remove** on the tag to take it away. A date has one mark only: marking it the other way replaces the first.
- In the amber **Missing data** strip you can also press **17 Dec was an off day** (the date changes).
- Only people who can upload the Line Plan (the **Line Plan Upload** switch) can add or remove marks.
- If something was made on an off day, that output and its plan still count.
- If a Cutting or Finishing day is made blank in the "Build up" sheet, uploading the DPR Excel again removes the old figures of that day.
- On an off day the daily mail still goes out with the last report. A line at the top says that the day was an off day.

### Upload your Excel file
1. Open **Production Reports**, then **Upload Excel**.
2. Choose the report. Drag your Excel file into the box, or click the box and choose it (.xlsx or .xlsm, up to 20 MB). The box shows the file name and size; press **Remove** to pick another file. Then press **Upload and preview**. The list shows only the reports you are allowed to upload.
3. Check the preview and any yellow warnings.
4. Press **Import** to save, or **Cancel** to throw the upload away. Nothing is saved until you press Import.
5. Uploading the same dates again replaces the rows for the same date, line and style. Nothing else is deleted. For **Machine Efficiency**, every date in the file is replaced in full.

**File too big?** The Upload page shows the largest file the server accepts. If your Excel is bigger, the page tells you before uploading. Ask IT to raise `upload_max_filesize` and `post_max_size` (the monthly DHU workbook is about 9 MB), or remove old sheets from the workbook.

**The DPR workbook grows every day.** Upload the whole month file as usual; the system gives a large workbook extra memory while it reads it. If the upload still shows an error page, remove the sheets of days already imported from a copy of the file, keep the "Build up" sheet, and upload the copy. Days imported before stay as they are.

### Line Plan
Open **Line Plan**, and pick the month to see the plan day by day. To add or correct the plan, press **Upload Excel** and upload the Line Plan file again. Old rows marked **Entered** were typed by hand and can still be deleted.

### Dashboard
- **Summary:** output against plan, pieces short, zero-output line days, style changes, average output per running line, efficiency, and a daily plan-versus-actual chart.
- **Daily details / Line details:** the same numbers day by day and line by line. Use **Daily Excel** or **Lines Excel** to download them.
- **Data source:** shows only for a month that still has rows typed in by hand. Use upload, entry, or both. On a day that has both, the typed rows are used unless you choose **Excel upload**. **Compare both** shows the days where the upload and the daily entry disagree.
- Status: On track is 95% of plan or more, Watch is 85% to 95%, Behind is under 85%.
- Zero-output day: the line has a DPR row with output 0. Style change: a line runs a different style from its previous day.

### DHU Quality
DHU means defects found per 100 pieces checked. The factory goal is below 5%.
1. **Upload:** Upload Excel, choose "Daily Sewing DHU Report". Every daily sheet (named like 13-Dec) is read; the weekly summary sheets are skipped. The year is taken from today's date.
2. The DHU page shows DHU and Right-First-Time for the month, a chart by day and by line with the goal marked, the top defects, and the lines to follow up. Green is within the goal, amber is up to 7.5%, and red is above that. In the two tables below, press **Within goal**, **Watch** or **High** to see only those days or lines.
3. If two rows for the same day, line, style and colour are in the Excel, they are added together.

### Shipment Plan
1. Upload Excel, choose "Style Wise Shipment Plan". The "Month wise" sheet gives the style rows; the "Summary" sheet gives the planned and shipped FOB for each date.
2. Open **Shipment** to see shipped against ordered, what is still to ship, FOB shipped against FOB planned, each ex-factory date, and each buyer. A date whose ex-factory day has passed but is not fully shipped shows as **Open**. Press **Open**, **Upcoming** or **Shipped** above the table to see only those dates. **Next ex-factory dates** shows how much is packed for the next three dates. In **Style rows**, type a buyer or style in the search box to find it.
   - **A new file replaces the old plan of that month.** If a style moved to another ex-factory date or was taken out of the sheet, its old row goes away, so the order quantity is the same as the sheet's **Order QTY**. Rows added by hand stay.
   - On the Overview and in the daily mail, the **Shipped** card shows the **Grand Total** of the "Month wise" sheet: Ship QTY of Order QTY for the whole month. Its status (On track, Watch, Behind) looks only at the ex-factory dates up to the report date, so orders that are not due yet do not turn it red.
3. To correct a row, correct the Excel and upload it again. Old rows marked **Entered** were typed by hand and can still be deleted.

### Machine Efficiency
This page shows how well the lines used their machine time, and why a line made nothing.

**Upload the Excel**
1. Open **Production Reports**, then **Upload Excel**, and choose **Machine Efficiency Report**.
2. Choose your monthly Excel (Machine shift Efficiency report). The month sheet must be named like **Dec-26**. The other sheets are not used.
3. Check the preview and press **Import**. Upload the same file again when new days are added.

Write the reason in the **Remarks** column when a line has no output, for example "Input not available". The preview warns you if a reason is missing.

**Read the page**
- **Efficiency:** earned minutes against available minutes, only for the lines that had output that day. The target is 35%.
- **Including zero-output lines:** the same output, with the time of the stopped lines added.
- **Zero-output line-days:** one line with no output on one day counts as one.
- **Estimated loss:** zero-output line-days multiplied by the average output of a running line in a day. It is an estimate, not a counted figure.
- **Efficiency % by line and day:** dark blue is better. A red letter is a day with zero output; the letters are explained above the table.
- Below it: efficiency by line and by buyer, the reasons, the top 10 styles and the zero-output lines of the latest day.

Use the Month, Up to date and Floor filters as on the other pages.

**One efficiency in every report:** the Overview, Sewing, Day Details, the mail, the PDF and the Excel all use this figure, in the cards and in the tables. The efficiency in the DPR is not shown any more. A day that is not in the Machine Efficiency Excel yet shows a dash (—), so upload that Excel every day before the mail goes out. **Data checks** on the Overview lists the days where this Excel and the DPR have different output, machines, hours or SMV, so you can correct the wrong file.

### Daily summary mail to management
- Every day the system emails the full production report for the newest day that has a DPR. The default time is 7:30 PM (Bangladesh time).
- **The whole factory comes first.** The top of the mail, PDF and Excel shows **Month to Date** with its dates, and **Efficiency up to** with the last date in the Machine Efficiency Excel. The mail starts with the month to date for all of Humana: the six cards, one row of six smaller cards (the main reason lines stop, zero-output days, the shipment at risk, output per day, output per running line and style changes), the daily output chart, the efficiency chart, the zero-output reasons, **Floor-wise Performance**, **Upcoming Shipments** and **Needs Attention**. After that comes **Production of the Day** with **Line-wise Production Today**, then the tables **Daily Production This Month** and **Line-wise Production This Month**.
- **Responsible Persons** stands right after the cards in the mail, on page 1 of the PDF and on the Excel **Summary** sheet: one card for each PM with the Head, the lines and their result. **Head-wise Summary** comes right below: one card for each Head with the total of their PMs. The line tables also have a **PM** column.
- **The same report is attached** as a PDF and an Excel file.
  - The **PDF** is A4 landscape, 5 pages, with cards and charts: page 1 the whole factory this month, page 2 stoppages, floors and shipments, page 3 the lines this month (achievement, efficiency and DHU), page 4 the production of the day, page 5 the full daily and line tables.
  - The **Excel** opens on **Summary**, a dashboard with the same boxes and cards as the mail, the production of the day, and charts: daily output, efficiency, lines this month, lines today, floors, zero-output reasons and upcoming shipments. Below the charts are the floor table, the shipment table, **Needs Attention** and **Data Checks**. A chart is left out when its data is not uploaded. Move the mouse over a column to see its number. The sheet prints on two or three A4 landscape pages.
  - The next sheets are the full tables: Lines Today, Daily, Lines Month, Floors, Ex-factory and Machine Efficiency. Each sheet has a title, one sentence that says what to look at, the table, and its charts on the right. Each heading has a filter button; the charts always show all rows, also when you filter. Green, amber and red mean the same as in the mail. **Key Figures** lists every summary number in two columns, for copying. **Chart Data** feeds the charts, so please do not delete it.
- Parts that come from the Machine Efficiency Excel show the date they run to. If that Excel was never uploaded, those parts are left out.
- The mail has no link into the system, because many people on the list have no login. Everything they need is in the mail and the two files.
- **Who gets it and when:** open **Production Reports**, then **Report Settings** (before: Mail Recipients). This screen is for people who hold the permission "Daily Summary Mail (send now / manage recipients)". Admin always has it.
- **If the screen shows "Mail is not connected":** the server is not set up to send real mail, so nobody receives anything and **Send now** shows a red message instead of success. Admin opens **Settings, Mail (SMTP)** and fills the mail server details (see the Mail (SMTP) section).

**Add people**
1. Type one or more email addresses in **Email addresses** (one per line, or separated by commas). Buyers and shared mailboxes are fine; they do not have to be system users.
2. Choose **Add as**: **To** (main receiver), **Cc** (copy) or **Bcc** (hidden copy).
3. To pick people who already have a login, open **Pick from system users**, tick them, then press **Add to list**.

**Change or remove people**
- On a row, change the **Type** and press **Save**, press **Make inactive** to pause that person without deleting, or **Remove** to delete them from the list.
- To change many at once, tick the rows (or the top box for all), choose an action (make active, make inactive, change to To / Cc / Bcc, remove) and press **Apply to ticked**.
- Use the search box and the type and status filters to find a person in a long list.

**Responsible persons (PM and Head)**
1. In the **Responsible persons** box, each row is one group of lines: **From line**, **To line**, **PM name** and **Head name**.
2. Change a name or a line number, press **Add row** for a new group (up to 8), or **Remove** to take a row out.
3. Press **Save responsible persons**. Nothing changes until you save.
- Write the name of a Head the same way in every row: rows with the same Head are added together in **Head-wise Summary**. A row without a Head is in no Head card. The report has room for up to 4 different Heads.
- One line can have only one PM. If a line is in two rows, a red message names both PMs and nothing is saved. A yellow message lists the lines that have no PM.
- The report always shows the names saved now, also when you open an older month.

**Send time**
1. In the **Send time** box choose the time and press **Save time**.
2. Untick **Send the summary automatically every day** to switch daily sending off. The mail goes out once a day, within the hour after the chosen time.

**Send now:** **Send summary mail now** (on this screen and on the dashboard) sends the newest summary straight away to everyone who is active. The green message lists each name and email, and the mail is also recorded in Sent Emails. If nobody is active, or there is no DPR yet, nothing is sent and a message says why.

### Admin: who can open which module (Module Access)
1. Open **Users & Roles**, then **Module Access**.
2. Each active user shows Full, Partial or None for every module. Pick one module to see the exact actions each user holds, and filter by department.
3. Press **Edit access** on a row to change that person's permissions.

## 6. Follow-ups: asking someone to chase

A follow-up is a small task: **one person, one style, one due date.** It follows the "Time and Action" way of working used by garments ERP systems: everyone has a to-do list, tasks have a traffic light, and nothing is forgotten.

### 6.1 Ask someone to follow up (Merchandising, Admin, Management)

1. Open the style: **Style Status** or **Style Library**, then **View Status** on the style.
2. In the **Follow-up** box choose **Who should follow up**, the **Due date** (three days ahead is filled in) and, if you want, a **Note**.
3. Press **Create Follow-up**.

If the style has late or due-soon materials, the task is named after them, for example "Order 4 late material(s) for style 748268". The person gets a message in the bell icon straight away.

You can only choose people who may see that buyer. One person cannot be given two open follow-ups for the same style. The due date cannot be in the past.

### 6.2 Your to-do list (everyone who can be given a task)

**Open it:** left menu, **Follow-ups**. A red number next to it is how many of your follow-ups are due today or overdue.

- **My follow-ups** are the ones given to you. **Given by me** are the ones you asked others to do. Admin and Management also see **Everyone**.
- Tasks are grouped **Overdue** (red), **Due today** (yellow), **Coming up** (green). **Show done** also lists finished ones.
- Press **Mark Done** when finished. The person who gave the task is told. **Reopen** brings a finished task back.
- Click the style number to see the materials behind the task.

Only the person it was given to, the person who gave it, and Admin can change a task.

**Where your tasks come from.** A task reaches this list from three places: a person asking you to follow up on a style (6.1), a **TnA plan** applied to a style (6.4; the style's **TnA Plan** box shows them), and an **action from a meeting** (section 2.4e). They all look the same here and work the same way. If a task stays overdue for several days, the supervisor is told as well (6.4).

### 6.3 Reminders

Every morning (about 8:30) anyone with a follow-up that is **due today or overdue** gets one message: "You have 2 overdue and 1 due today follow-up(s)." You get at most one a day.

The **Season page** of Style Status shows how many follow-ups are open for each style.

### 6.4 TnA plans (Time and Action)

A TnA template is a ready list of tasks for an order, for example "Fabric booking 60 days before ship date (Supply Chain)", "PP sample approval 30 days before ship date (Merchandising)".

**Make a template (Admin):** left menu, Admin, **TnA Templates**, **New Template**.
1. Type a **Template name** and choose a **Buyer** (or All buyers).
2. For each task type the **Task**, the **Days** (negative = before, positive = after), **From** (Ship date or Order received) and **Given to role**. **Add Task** adds a row.
3. Tick **Apply automatically every morning** if every style of that buyer should get the plan by itself. Press **Save Template**.

**Critical steps:** on each template task, tick **Critical** for the steps the shipment depends on (fabric in-house, PP approval, cutting start). Tasks made from the template keep the mark.

**Apply it to a style:** open the style, in the **TnA Plan** box choose the template and press **Apply TnA Plan**.
- One follow-up task is made per template task, due on the anchor date plus the days. It goes to someone with that role who can see the buyer: you, if you have the role, otherwise the person with the fewest open tasks.
- Each person gets one message. The tasks appear in **Follow-ups** with the same red / yellow / green lights and the 8:30 reminder.
- Applying again only adds tasks that are not there yet. A task that cannot be made (no ship date yet, nobody with the role) is named in a yellow message.
- The **TnA Plan** box shows every TnA task of the style with its status and "done / total".

**Critical path.** In the style's **TnA Plan** box a green, amber or red line shows where the critical steps stand: **On track**, **Watch** (one is due within 2 days), **At risk** (one is overdue) or **Complete**, with how many are done and the next one due. Critical tasks carry a **Critical** badge.

**Overdue e-mail and escalation (Admin).** On **Admin > TnA Templates**, the **Alerts** box has two settings:
- **E-mail the daily list of overdue tasks:** when ticked, the morning reminder is also sent by e-mail to people who have an e-mail address on their profile. It is off until you tick it, and it needs mail to be set up on the server. If the mail server fails, the in-app reminder still arrives.
- **Tell the supervisor after (days overdue):** a task that stays overdue for this many days is reported **once** to the supervisors (Admin, Management of the buyer, and a Merchandising department head), never to the person who owns it. The task then shows **Escalated**. Type 0 to switch this off. The default is 3 days.

Both run with the 08:30 morning reminder (Dhaka time). Press **Save Alert Settings** after a change.


---

## 7. For IT / Admin

| Task | How |
|---|---|
| After pulling new code | `php artisan migrate`, then `php artisan view:clear` |
| Fill the standard order tables for files that were uploaded before | Done once by itself on the deploy that added the Merchandising dashboard. To run it again by hand: `php artisan bom:sync-tables --dry-run` to see what would happen, then `php artisan bom:sync-tables` |
| Let a department admin (Merchandising or Supply Chain) work on more buyers without becoming their owner | **Admin > Users**, **Edit** that person, **Buyer Access**. Tick the extra buyers and **Save**. They then see those buyers' workspace files and reports. The buyers they own are listed below the ticks and are changed in **Buyers this admin owns** (Merchandising) or **Admin > Buyers**. Extra access never makes someone the buyer's department admin or its approver. An admin who owns no buyer must keep at least one ticked, otherwise they would see every buyer. Accounts, Commercial and Store users are not offered Buyer Access: they work with every buyer's files, and their Edit screen says so instead of asking you to tick buyers. Saving their profile (name, section, role, permissions) works without choosing any buyer. |
| Give a Merchandising department admin more buyers | **Admin > Users**, **Edit** that person. In **Buyers this admin owns** tick every buyer they are responsible for (a buyer that already has another owner shows "now <name>" and moves to this person when ticked), then **Save**. Un-ticking a buyer leaves it without an owner. For an ordinary team member use **Buyer Access** on the same screen instead. The Admin > Buyers screen sets the same thing from the buyer's side. |
| Show each buyer only the columns it uses on the workspace | **Admin > Buyers**, **Edit** the buyer, **Choose Columns**. Press **Use Saved Matching** to tick the Merchandising columns from the buyer's saved import matching, or tick by hand, then **Save Columns**. On that buyer's files the workspace says "Showing the N columns … uses"; anyone can press **Show All Columns**. Nothing is deleted. |
| See, rename, copy or delete a buyer's saved import matching, and set how its mother and child styles are worked out | **Admin > Buyers**, **Edit** the buyer, **Choose Columns**, then **Import Profiles**. Change a profile's name, **Mother style comes from** and **Fit words**, press **Save**; **Copy** and **Delete** are on each profile. Files already imported are not changed. To change a matching itself, import a file with the new layout and save it again. |
| Teach the import another name for a column (a buyer calls "Wastage" something new) | **Admin > Excel Headers**, **Edit** the column, type the buyer's name under **Other Names**, **Update Header**. It is matched automatically in every buyer's file from then on. |
| Choose which columns appear in a style's **Order Changes** box | **Admin > Excel Headers**, **Edit** the column, tick **Show in Order Changes**, **Update Header**. Order qty, ship date, contract, colour, BOM qty and consumption start ticked. |
| Let another department edit a column (for example shipment columns for both Merchandising and Commercial) | **Admin > Excel Headers**, press **Edit** on the column, tick the roles under **Also Editable By**, press **Update Header**. The owner role can always edit; untick all for owner only. The list shows "Also editable by …" or "Owner Edit Only". |
| A big import or a PDF export stops with "Something went wrong" (500) | Look in `storage/logs/laravel.log` for "Allowed memory size". The default PHP limit is 128 MB. The import raises its own limit to 512 MB for that request; for PDF exports set `memory_limit = 512M` in the PHP container's `php.ini` and restart the container. |
| Delete an uploaded Excel file | In the **Workspace** list (Merchant or Admin), press **More** at the end of the file's row, then **Delete file**, and confirm. Delete is kept behind **More** so it is not pressed by mistake. |
| Clean up styles left over from a deleted test file | Deleting a file does not delete its styles: the Style Library is shared by all files. Open **Style Library**, choose the buyer and season. A style with a green "N order line(s)" tag is in use, keep it. A style with no tag has no orders: press **Delete** on it. |
| Turn the second (Management) BOM approval or the PO gate on or off | Screen: **BOM Approvals**, Settings box (Admin only). Both are off by default. |
| Give a person the General Stock purchasing sign-offs (check a CS, approve a CS, check a PO, authorise a PO) | **Admin > Users**, open the person, **Portal Access**, switch on **Comparative Statement: Check**, **Comparative Statement: Approve** or **Internal PO: Authorise**. The role **Supply Chain General** (created by the deploy; an existing role with that name is reused) has view and create only. |
| Change the CS form code, the PO consignee / BIN, the PO number code or the minimum suppliers | `config/purchasing.php` (or the `PURCHASING_*` values in `.env`) |
| Switch off automatic refresh of Workspace columns from PO / PRA | `.env`: `SUPPLY_CHAIN_SYNC_WORKSPACE=false` |
| Switch off automatic filling of the standard order tables | `.env`: `BOM_SYNC_TABLES=false` |
| Make TnA tasks from the auto-apply templates by hand | `php artisan tna:apply` (the scheduler runs it every morning at 08:15, Dhaka time) |
| Let PO Tracking search inside PDFs | Nothing to do. Every deploy checks for `poppler-utils`, installs it in the app container if it is missing, and reads the PDFs that have no text yet. If the deploy log says "poppler-utils could not be installed", the search uses PDF file names only until the next deploy. |
| A large PO PDF does not upload | Set `upload_max_filesize` and `post_max_size` in the PHP container (and the web server's body limit) to at least 32 MB. |
| Send the daily follow-up reminders by hand | `php artisan followups:remind` (the scheduler runs it every morning at 08:30, Dhaka time; the server's scheduler must be running) |

On the live server, every push to `master` runs the migrations by itself, and the one-time `bom:sync-tables` fill too. If the Merchandising dashboard stays empty after a deploy, look in the log for "Backfilling order_lines" and run `php artisan bom:sync-tables` by hand.

---

### 7a. Email Templates (the standard email text)

**Open it:** **Admin, Settings, Email Templates**. Two tabs: **Payment Request (PRA)** and **PO Booking to Supplier**.

1. Change the **Subject** if needed.
2. Write the **Email message** like a normal letter. Use **Bold**, **Italic** and **Bullet list** above the box. Plain text is pasted without formatting.
3. To add data that changes each time (buyer name, season, PO number, supplier, amount...), click in the message where you want it, then click the matching blue item under **Insert data from the document**. It appears as a small blue box, for example *Buyer name(s)*, and is filled in automatically when the email opens. Delete a blue box like a normal word.
4. Press **Save Template**. Senders can still change the text before they send.

IT staff who prefer code can switch on **Advanced: edit HTML code**.

## 8. Common questions

**How are dates shown?** Everywhere in the system a date looks like **01-JAN-2026** (day-MONTH-year): lists, filters such as IHOD from / to, PO and payment documents, reports and the Workspace. In a date box, click it and pick from the calendar; the box then shows the date in this style. Dates you type or save are not changed, only the way they are shown.


**Who makes the BOM? Is it created by the system after I upload the Excel?** The **merchant** makes it: either on screen with **Create BOM** (section 2.2a) or in an Excel file that is uploaded or imported (section 2.2). The system does **not invent** materials or consumption; they come from the merchant (from the buyer's tech pack or the costing). Once the BOM is in, the system takes over: it arranges every line under the right style, season and colour, **calculates** the formula columns, and passes it on to BOM approval, PO, payment, receiving and issue. Filling the materials from standard figures is built: see the Consumption Master (section 2.2b). Fully automatic BOM, without a merchant checking it, is not built and not planned.

**The Style status page says "No orders are linked".** The style has no order yet. Import the buyer's Excel with the same season code, or run `bom:sync-tables` for older files.

**My buyer's Excel has no Season column.** That is fine. You type the season in Step 1 of the import.

**A column stays yellow in Match columns.** The system does not know that title. Pick the system column yourself, or Skip it. Save the matching so you do not repeat it.

**Record Payment says my role cannot edit Pmt Doc No.** Ask Admin to give your role that column.

**A file is locked.** Admin has locked it for editing. Ask Admin to unlock it.

---

## 9. Words used in this system

| Word | Meaning |
|---|---|
| BOM | Bill of Materials: all materials needed for a style |
| Season | A buyer's selling season, for example SP27 |
| Mother / child style | Main style / a style or fit linked to it |
| PO | Purchase Order sent to a supplier |
| PI | Proforma Invoice from the supplier |
| PRA | Payment Request Approval |
| CS | Comparative Statement: supplier rates compared item by item before a purchase |
| Internal PO | The purchase order for general stock, made from an approved CS; Store receives against its number |
| Workspace | The shared sheet of order and material columns |
| IHOD | The ship (handover) date the buyer asks for on the PO |
| Pmt Doc No | Payment reference recorded against a line |
| Follow-up | A task asking one person to chase a style by a date |
| BOM builder | The Create BOM screen: order lines and materials of a style entered on screen |
| Material suggestions | Materials this buyer used before, offered while you type; learned from earlier BOMs |
| BOM approval | Checking and approving a style's BOM before it is ordered |
| Pre-costing | Cost sheet of a style by cost head, before the order; Buyer and In-house, in revisions |
| Margin | Profit as a share of the quoted price |
| TnA | Time and Action: a to-do list with due dates and traffic lights |

---

## 10. Not built yet

Reading buyer PO PDFs of a layout the system does not know yet, and scanned ones (these are typed or pasted, see 3b), fully automatic BOM (the Consumption Master only proposes), the rest of TnA (mobile app, tasks at PO level), planning, commercial (LC / export documents) extensions, shipment documents, SAP FICO-style accounting, HR. These will be added to this manual as they are delivered.


**Create User and Edit User: how the page works.** Both pages look the same. The form is split into cards: **Profile and sign-in**, **Department and role**, **Buyers**, **Portal Access**, **Requisition approval route** and **Additional permissions**.

1. Fill the boxes marked with a red star. The bar at the bottom always shows what is **still needed**. When nothing is missing it says **Ready to save**.
2. The card on the right (on a computer screen) shows the person as you type: name, email, department, role and status. Press a line in that card to jump to that part of the form.
3. **Staff with no company email:** type the **Employee ID**, then press **No company email? Make one from the Employee ID**. The email box is filled for you (for example 074047@staff.humanaapparels.com).
4. **Password:** type one, or press **Suggest a password**. The password is shown so you can give it to the person. Write it down before you save, because it is not shown again.
5. Switch **Active** off to block an account. The system asks you to confirm when you do this on Edit User.
6. Press **Save User** (or **Save Changes** on Edit User). The bar stays at the bottom, so you do not need to scroll down.

**The lower cards, in short:**

- **Requisition approval route** shows the steps with names: the person, then the head who checks, then the Store. It changes at once when you change the department, role or section. **Section Head checks first** (Admin only) is optional; leave it on *No section* for most people.
- **Additional permissions** shows how many permissions come from the role, how many are extra, and which modules the person can already use. Press **Open Advanced permissions** to see or change the full list, and **Hide the list** to close it.
- **Password** (Edit User only) is below the form and is saved on its own, not with **Save Changes**. Choose one way: type a new password twice (or press **Suggest a password**) and press **Set Password**, or press **Send Password Reset Email** to let the person choose one. Two marks turn green when the password is long enough and both boxes are the same.

**If a new user is not saved (Admin, Users, Create User).** When something is missing or wrong (for example the password is blank, the email is already used, or the department or role is not chosen), the same page opens again with a red box at the top, "The user was not saved", listing each problem, and the field concerned is marked in red with its message. Fix the points listed and press **Save User** again. Nothing is created until the form is accepted.

**Buyer Access when creating a user.** The **Buyer Access** choice (All buyers / Specific buyers) appears on Create User only for **Merchandising** and **Supply Chain** users. For every other department (Accounts, Commercial, Store and so on) there is no such choice and none is needed: the user is created with access to **all buyers**.

## Deleting a leftover Payment Request (Admin only)

Use this when a Payment Request (PRA) is left behind after test data was removed.

1. Open Supply Chain > Payment Request > Payment Request List.
2. Find the PRA. Admin sees a red **Delete** button on a Draft, Cancelled or Rejected PRA.
3. Click **Delete** and confirm. The PRA, its lines and its approval history are removed. This cannot be undone.
4. A PRA that is in approval, approved or completed has no Delete button. Cancel it first, then delete it.

## Material Items (Store: Buyer / Style Stock)

The master list of fabric, trims, packing and interlining bought for buyer orders. **Merchandising adds and edits the items** (they know the material). **The Store looks them up and ticks them "Store verified"**, and keeps the stock side (receiving, issue). Admin keeps the Types & Categories and chooses who approves new items.

**Open it:** left menu, **Buyer / Style Stock > Material Items** (Merchandising: next to Consumption Master).

**Find an item:** choose a type (Fabric, Sewing Trim, Packing Trim, Interlining & Filling), then a category, or type in the search box (name, item code, supplier article no or SAP code).

**Add an item:**
1. Press **Add Item**.
2. Step 1: choose the type, then the category (for example Sewing Trim, Thread).
3. Step 2: fill the details. Type, or tap a suggestion. The item name builds itself, for example *Thread - Polyester Spun 27 - White*.
4. Steps 3 and 4 are optional: supplier article no, SAP code, unit, wastage, safety level and price.
5. Press **Save Item**. The item code (for example THD-00012) is given and never changes.

**Same item twice:** if the details match an existing item, a yellow box shows it. Check it, or tick **Save anyway**.

**Approval of new items.** If Admin has chosen approvers (Types & Categories > Who approves new items), a new item shows **Waiting for approval** and cannot be used in a BOM yet. The approver opens **Needs attention** and presses **Approve**, or **Return** with the reason. A returned item shows the reason; fix it with **Edit** and it goes back to the approver. If nobody is chosen, new items are approved at once. A person never approves their own item, and an approver's own items are approved straight away.

**Store verified (Store).** On an approved item press **Store Verify**. A blue "Store verified" mark shows. If the details are changed later the mark is removed, so the Store checks again.

**Use the items.** In **Create BOM**, type in Description or SAP code: approved Material Items come first in the list (marked with the item code), then materials from past BOMs of the buyer. In **Consumption Master**, use **Pick from Material Items** above the add form; it fills the fields and links the line to the item. Typing a material yourself still works. Only approved, active items are offered.

**Item code in the BOM and the Store.** When you pick a Material Item in Create BOM, the BOM line remembers its item code. If you type the material yourself, the system links it automatically when the SAP code matches exactly one approved item. In the Store, **Receiving History**, **Bulk Issue** and **Stock Ledger** then show a blue **Item CODE** tag under the material name, so Store can tell which item a stock movement belongs to. In **Receiving**, when you pick a PO, each material line also shows its **Item CODE** tag (or "Not linked to a Material Item"), so you can see what you are receiving before you save. The tag is only for checking; it does not change what is saved. Lines that are not linked show no tag. To see totals per item, open **Closing Stock** and click **Stock by Item**: it adds received, issued and closing quantity for each item code. Rows not linked to an item are shown together as "Not linked to a Material Item". Use the Buyer, Season, Style and search boxes to narrow the list, and **Download Excel** to take the filtered list into a sheet.

In the Supply Chain **Payment Request** screen, the PI lines also show the item code tag when the BOM line is linked.

**Approval alerts and history.** When an item waits for approval, the approvers get a bell notification; click it to open the list of items that need attention. When an item is approved or returned, the person who added it gets a notification. If someone who is not an approver changes an approved item's details, article number or SAP code, the item goes back to approval and cannot be picked in a BOM until it is approved again (remarks, price and units do not need it). Open **Edit** on any item and look at the **History** card to see who changed what and when.

**Link old BOM lines to items (Merchandiser, Admin).** BOM lines made before Material Items, or typed by hand, are not linked to an item. To fix them, open **Merchandising > Link BOM to Items**.
1. Choose a buyer if you want, or search a material.
2. Each row is one material (same description and SAP code) with the number of BOM lines.
3. If the system found a close item, it is shown with **Strong** (same SAP code), **Good** or **Maybe**. Check it, then click **Link**.
4. If the suggestion is wrong, type the item code (for example THD-00001) in the box on the right and click **Link**.
5. If no item exists, click **Create item**, make the item, and come back.

One click links every line of that material for the buyer. Nothing is linked unless you click. Only approved items can be linked.

**Change an item:** press **Edit**. The type and category cannot change. Use **Make Inactive** instead of deleting.

**Import and export:** **Import** takes an Excel file (**Download Template** gives the layout). In *Details* write *Label: value; Label: value*. If one row is wrong nothing is imported and the problem rows are listed. **Export** gives all items.

**Types & Categories (Admin):** add or change a category, its short code, usual unit and the details it asks for. The short code is fixed once an item uses it. The same screen has **Who approves new items**: choose a user for all types or for one type, and press **Add Approver**. **Remove** takes the person off; with nobody left, no approval is needed.


**Approval History order.** On a payment request's review page, **Approval History** lists the decisions in step order (Step 1, 2, 3 and so on, the order set under PRA Approval Steps), not in the order of the steps' internal ids.

**PRA History (was "All PRAs").** Under **Payment Approvals** the second tab is now **PRA History**. It lists every payment request you raised, decided on, or that passed through **your step**. If two Accounts checkers share a step, a request approved by either of them shows for both (the **Your Decision** column says "by [name]" when a teammate did it). People at other steps, or on other buyers, do not see it. Admin sees every request. **My Step** still shows only what is waiting for you.

**PO List (General Stock, read-only).** Under **General Stock** in the left menu there is a **PO List** entry (above Receiving) for Store users. It lists the **issued** purchase orders (Issued, Partly Received, Received) with PO No, date, supplier, items, amount and status. Search by PO number, supplier or item, or filter by status. Press **Print** in the list to open the PO as a PDF to print or save. Press **View** to open a PO: use **Print / PDF** or **Excel Download** at the top, and you see each item with what was **ordered**, **received** and **still to come**, and the printed PO below it. This screen is for looking only: there is no Edit, Check, Authorise, Cancel or Delete. Those stay on **Internal POs** under Purchasing. Drafts and cancelled POs are not shown here.

**Editing a PO: saved wordings (dropdown and default).** Open a Draft PO and press **Edit**. The screen is in cards: Parties, Reference and shipping, Terms printed on the PO, Items, and a side card with the PO number, supplier, total, **Save** and **Cancel**. Under **Mode / terms of payment**, **Terms of delivery**, **Remarks**, **Dispatched through** and **Destination** there is a dropdown of saved wordings:
1. Pick one from **Choose a saved wording** and it fills the box (for the line boxes, it fills every line).
2. To keep a new wording, type it in the box and press **Save to list**. Next time just pick it. The same wording is never saved twice.
3. With a wording picked, **Make default** makes it the one every new PO starts with (marked with a star) and fills an empty box on this screen. **Remove** takes it out of the list (POs already made keep their text).
Each box has its own list and its own default. A supplier's own payment terms (set on the supplier) still come first for payment on a new PO. Changes to the list apply at once; the PO itself is saved with **Save**.

**The menu opens when you need it.** The left menu is no longer fixed on the screen, so every page uses the full width. This works the same on a computer, a tablet and a phone.
1. Press **Menu** at the top left. The left menu slides in and the page behind it goes dark.
2. Press a page to open it. A name with a small arrow is a group: press it to see its pages. The page you are on is highlighted in blue.
3. To close the menu without choosing, press **Close**, press the dark area, or press the **Esc** key.

Wherever this manual says "left menu", press **Menu** first.

**Back button on every page.** **Back** is in the top bar, next to **Menu**, in the same place on every page. You do not need the browser's own back arrow.
1. Press **Back** to return to the page you came from. A list opens with the search and filters you had.
2. If you searched or filtered several times on one page, one press of **Back** still leaves that page. A form you have already saved is not opened again.
3. If you opened the page in a new tab or from an email, **Back** goes to the list that page belongs to, or to your dashboard.

On your dashboard **Back** shows only when there is an earlier page to return to. The old **Back to ...** buttons in the page headings are gone, because this one does their work.

**Alerts and your account are in the top bar.** **Alerts** (the bell, with a red number when you have unread alerts) and your name are at the top right of every page. Press **Alerts** to see your notifications. Point at or press your name for **Profile settings** and **Logout**; on a computer the program version is shown at the bottom of that menu. Press **HAPL Threadloop** in the middle to go to your dashboard.

**Workspace file lists are compact.** The Workspace page of every department (Store, Commercial, Accounts, Supply Chain, Admin) now has a one-line title instead of a large banner, and the file list starts right under it. Each file is one slim row, so more files fit on the screen. The Store Workspace no longer shows the **Your share of the BOM** box; the same progress figures stay on the Admin Dashboard.

**Same side gap on every page.** Every page keeps the same small gap (12px) on the left and right side of the screen, on computers, tablets and phones. Page titles, boxes, filters and lists all start and end on the same line, and the rest of the width is used for your data. Sections are told apart by colour and thin lines. The browser's scroll bar on the right is hidden. You can still scroll with the mouse wheel, the arrow keys or Page Up / Page Down.

**Flat, clean pages.** On a computer screen every page uses the same flat look. The page heading, the summary boxes, the filter box and the main list each run the full width between the two side gaps, one under another, split by a thin line instead of a gap. There is no gap at the top or bottom. Boxes no longer have big rounded corners or shadows. Lists and reports show as a plain grid: rows sit close together with a thin line between them, so more rows fit on the screen and nothing is cut off at the right side. Phones and small screens keep the earlier look.

**Slim bottom bar.** The copyright line at the bottom of each page is gone on a computer screen (it is now in your name menu), so tables and their page buttons reach the bottom of the screen. In a Workspace file the row count and the **Previous / Next** page buttons sit on one slim line under the sheet.

**Notifications list scrolls.** The **Alerts** bell list now scrolls when there are more notifications than fit; the heading stays at the top while you scroll.

**Deleting a leftover PRA from the Admin menu.** Admin does not hold the Supply Chain role, so the Supply Chain Payment Request List is not open to Admin. Use **Admin, Settings, Payment Requests** instead (a new menu entry). It lists every PRA, whoever made it, with search and a status filter (choose **Can be deleted** to see Draft, Cancelled and Rejected ones). Press **Delete** on a Draft, Cancelled or Rejected PRA and confirm. A PRA that is in approval or completed shows "In approval or done" and cannot be deleted.

**Menu entries match your access.** **Department Stock** (and its button on the requisition list) now appears only for people who can really open it: Admin and Management, or users (not Store) given **Store requisition view** access, and who belong to a department. A Supply Chain user without that access no longer sees a link that ends in "You do not have access".


## Mail (SMTP) Settings (Admin)

All emails of the system (daily production summary, approvals, bookings) need a mail server. Admin sets it here, without touching server files.

1. Open **Settings**, then **Mail (SMTP)**.
2. Tick **Use these settings to send mail**.
3. Fill **SMTP host**, **Port**, **Security**, **Username** and **Password** (ask IT if you do not know them). Examples: Office 365 = smtp.office365.com, port 587, TLS. Gmail = smtp.gmail.com, port 587, TLS, with an App Password.
4. Fill **From email** and **From name**. This is what people see as the sender.
5. Press **Save settings**.
6. In **Send a test mail**, check your own email address and press **Send test mail**. If it arrives, mail is working. If it fails, the screen shows the reason.

The password is stored encrypted and is never shown again. Leave the password box empty when you save to keep the saved one. If mail is not connected, the Report Settings screen shows a yellow warning, and **Send now** does not show success.
