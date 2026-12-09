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

## Permissions (granted by the migration)
| Permission | store | store_material_stock | management | merchant | admin |
|---|---|---|---|---|---|
| production_items.view | yes | yes | yes | yes | yes |
| production_items.create / edit / setup | yes | no | no | no | yes |

## Not built yet (later phases)
Link to BOM lines and the Consumption Master (`material_item_id`), Store receiving / issue / ledger by item, size or colour wise consumption, change history.
