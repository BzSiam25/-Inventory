# Requisition Brand/Model and Delivery Specification Design

## Intent & Overview
In the IT Inventory Management system, the hardware procurement and onboarding lifecycle has four main stages:
1. **Requisition**: The department/user specifies what device they need, including the desired **Brand/Model** (e.g. "Dell Latitude 3420", "HP ProBook 450 G8").
2. **Delivery Receipt (`due_products.php`)**: When the physical units arrive from the vendor, IT receives the units and specifies the exact delivered hardware **Specification** (e.g. "Intel Core i5-1135G7, 16GB DDR4 RAM, 512GB NVMe SSD, 14\" FHD Display") alongside vendor, invoice, serials, and date.
3. **Stock-In Persistence (`stock_in`)**: The system stores the requisition's Brand/Model into `stock_in.brand_model` and the delivery receipt's Specification into `stock_in.specification`.
4. **Asset Assignment (`item.php?action=entry`)**: When assigning the stock-in item to a user or department, selecting the item auto-populates the Brand/Model and Specification fields into the Asset Entry form without requiring re-typing.

## Approaches Considered
1. **Approach A (Unified & Backward-Compatible)**:
   - In `product_requisition.php` and `edit_product_req.php`, update Section 3 field UI labels and placeholders to "Brand/Model".
   - In `due_products.php` / `due-tracking.js`, add a dedicated "Specification" field to each delivery entry card.
   - Update `due_receipt_entries_helper.php` and `requisition_vendor_helper.php` to collect and normalize `specification`.
   - In `requisition_receiving_helper.php`, assign requisition's Brand/Model to `stock_in.brand_model` and the delivery's hardware specification to `stock_in.specification`.
   - `item.php` and `stock_in_autofill_card.php` seamlessly auto-fetch these values from `get_stock_in_assets.php`.
   - *Pros*: Completely backward-compatible with existing database tables, clean UI, immediate auto-fill support.
2. **Approach B (Schema Migration on requisition_items)**:
   - Alter `requisition_items` table to add a new `brand_model` column and migrate past rows.
   - *Cons*: Unnecessary schema migration risks and overhead when `requisition_items.specification` already serves as the item's descriptor, and `stock_in` already has dedicated `brand_model` and `specification` columns.

**Selected Approach**: Approach A.

## Key Changes
1. **Requisition UI (`product_requisition.php`, `edit_product_req.php`)**:
   - Change Section 3 field label: "Specification" ➔ "Brand/Model".
   - Change placeholder: "e.g. 16GB RAM, Intel i7..." ➔ "e.g. Dell Latitude 3420, HP ProBook 450 G8...".
2. **Due Delivery UI (`due_products.php`, `js/due-tracking.js`)**:
   - Add a "Product specification" text field (`entries[i][specification]`) to each delivery entry card in the modal.
3. **Backend Processing (`due_receipt_entries_helper.php`, `requisition_vendor_helper.php`, `requisition_receiving_helper.php`)**:
   - Extract `specification` in `build_due_receipt_entries()`.
   - Pass through `normalize_requisition_vendor_lines()`.
   - In `requisition_receiving_helper.php`, insert requisition's Brand/Model into `stock_in.brand_model` and delivery specification into `stock_in.specification`.
4. **Asset Autofill Verification (`stock_in_autofill_card.php`, `get_stock_in_assets.php`)**:
   - Ensure the newly populated `brand_model` and `specification` from `stock_in` auto-fill into `item.php?action=entry` on selection.
