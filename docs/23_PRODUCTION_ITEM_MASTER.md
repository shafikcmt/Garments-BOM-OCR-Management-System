# Production Item Master (Phase 1)

The master list of materials bought for buyer orders. It lives in the Store's **Buyer / Style Stock** menu as **Material Items**. It is separate from the General Store (`stock_items`, `item_categories`), which is not changed.

## Item types and categories (seeded, editable on screen)
| Code | Type | Categories |
|---|---|---|
| FAB | Fabric | Woven, Knit, Non-Woven, Leather & PU, Fur & Felt |
| TRM | Sewing Trim | Thread, Zipper, Button & Snap, Eyelet & Rivet, Elastic, Tape & Webbing, Cord & Stopper, Buckle & Hardware, Label & Badge, Shoulder Pad, Belt, Other Trim |
| PKG | Packing Trim | Hanger, Polybag, Carton, Tag & Sticker, Paper & Cardboard, Packing Tape, Packing Accessory, Protective Item, Extra Material Bag, Other Packing |
| INS | Interlining & Filling | Interlining, Padding & Wadding, Quilting, Down & Feather, Foam |

Store Excel for verification: `docs/22_PRODUCTION_STORE_ITEM_TYPES_FOR_STORE_VERIFICATION.xlsx`.

## Tables (migration `2026_12_09_000001`)
`material_item_types`, `material_categories` (carries its own `spec_fields` list), `material_options` (suggestions learned from saved items), `material_items` (`specs` json, `spec_signature` for duplicate detection).

## Rules
- Item code (SKU) = category short code + running number, e.g. `THD-00012`. Given once, never changes. A category's short code is fixed once an item uses it.
- Item name is made from the category and the details in order: `Thread - Polyester Spun 27 - White` (colour last). The user may write the name by hand.
- Same category + same details (any capitals or spacing) + same supplier article no = duplicate. The form warns live; saving needs "Save anyway".
- Category and type cannot change after an item is saved. Items are made Inactive, not deleted.
- New detail values are remembered and offered as suggestions next time.
- Import: Excel with Item Type, Category and Details (`Label: value; Label: value`). If any row is wrong nothing is imported.

## Who does what (settled with the Store, 2026-12)
Merchandising adds and edits items; the Store only looks and ticks "Store verified" (stock work stays in the Store); Admin owns Types & Categories and chooses the approvers.

| Permission | merchant | store | store_material_stock | management | admin |
|---|---|---|---|---|---|
| production_items.view | yes | yes | yes | yes | yes |
| production_items.create / edit | yes | no | no | no | yes |
| production_items.setup | no | no | no | no | yes (give to a named user if needed) |
| production_items.store_verify | no | yes | no | no | yes |

Migration `2026_12_10_000001` moves the rights from the first release (Store had create/edit/setup). Users given a permission one by one are not touched.

## Approval (dynamic, chosen by Admin)
- Table `material_item_approvers` (user, optional item type). Admin edits it on Types & Categories > "Who approves new items".
- No approver chosen = new items are Approved at once (so the screen works before setup).
- With approvers: a new item by anyone who is not an approver (for that type) starts `pending`. An approver's or Admin's own item is approved at once. Nobody (except Admin) approves their own item.
- Approver presses Approve, or Return with a reason (`returned`). The maker's edit of a returned item sends it back to `pending`.
- Only `approved` + `active` items are usable: BOM suggestions, Consumption Master pick, `GET production-items/search`.
- Edits to an already approved item do not need re-approval (kept simple); changed details clear "Store verified".
- Notifications are not built; the list has a "Needs attention" pill with a count.

## Links to other modules
- Create BOM: `BomBuilderController::suggest` returns approved items first (`source: master`), then past BOM lines. The BOM still stores text (it is written as workspace rows); there is no `material_item_id` on BOM lines yet.
- Consumption Master: `consumption_masters.material_item_id` (nullable) is set by "Pick from Material Items". Free text still works.

## Item id on BOM lines and Store screens
- `bom_items.material_item_id` (nullable FK). Create BOM saves it when a material was picked from the list (only approved, active items; a hand-typed description clears the link). Consumption Master and "copy from style" carry it along.
- `BomTableSync` links a line without an item when its SAP code matches exactly one approved item (case-insensitive); an existing link is never cleared by a resync.
- Store Receiving History, Bulk Issue history and Stock Ledger show an "Item CODE" badge through `bomItem()` (same `excel_row_id`). Rows without a link show nothing.

- **Closing Stock > Stock by Item** (`store.material.ledger.by-item`) adds receiving, issue and closing per item code; unlinked rows are grouped as "Not linked". Filters: buyer, season, style, material/SAP search; Excel download (`StockByItemExport`) uses the same filters. Added up in PHP (MySQL/PostgreSQL safe), buyer scope applied.

- **Link BOM to Items** (`merchant.itemlinks.*`, Merchandising own buyers + Admin): old unlinked BOM lines grouped by buyer + description + SAP code (case/space-insensitive). Suggests up to 3 approved items (SAP exact = Strong, shared words = Good/Maybe). A person confirms each group (suggestion button or typed item code); only `bom_items.material_item_id` changes, only approved + active items, existing links untouched. Service: `MaterialItemLinker`.

- **Receiving form:** the PO material-lines payload (`po-items`) carries `item_sku` (display only, never saved with the receiving); the line picker and the added-lines table show the tag.

- **Approver notifications:** a new or changed item waiting for approval sends a bell notification (`app_notifications`, type `material_item`) to the chosen approvers (not the maker); approve / return notifies the maker. Opens the "Needs attention" list.
- **Re-approval:** when approval is on, an approved item whose details (spec signature), article no or SAP code is changed by a non-approver goes back to *pending* (not usable until approved again). Remarks, price, wastage and units do not trigger it. Approvers and Admin keep their own changes approved.
- **History:** `material_item_logs` (created, edited with before/after, approved, returned, store verified, made active/inactive, import). Shown as a "History" card on the edit page (last 30).

- **Purchase side:** the PRA screen's PI lines show the Item CODE tag (`PaymentRequestItem::bomItem()`, same `excel_row_id`). Booking list rows are grouped, so they do not show a single code yet.

## Not built yet (later phases)
size or colour wise consumption.
