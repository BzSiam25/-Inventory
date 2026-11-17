# Requisition Brand/Model and Delivery Specification Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Allow users to specify Brand/Model at the Requisition stage, enter detailed hardware Specification during Delivery Receipt in `due_products.php`, persist both properly into `stock_in`, and auto-fetch them during Asset Assignment in `item.php`.

**Architecture:** Update Requisition Section 3 UI to label item descriptor as Brand/Model; add a Specification field in `due_products.php` Receive Delivery modal; route and validate delivery specification through `due_receipt_entries_helper.php` and `requisition_vendor_helper.php`; populate `stock_in.brand_model` from requisition and `stock_in.specification` from delivery in `requisition_receiving_helper.php`; verify auto-population in `item.php` via `stock_in_autofill_card.php`.

**Tech Stack:** PHP 8, MySQL/PDO, JavaScript (vanilla/jQuery), Playwright CLI tests.

**Spec:** `docs/superpowers/specs/2026-11-17-requisition-brand-model-and-delivery-spec-design.md`

## Global Constraints
- Do not break existing database queries or schema compatibility.
- Ensure all delivery receipt validations (quantity, invoices, serials, uploads) continue working seamlessly.
- Backward compatibility: if delivery specification is left empty, gracefully fallback to requisition descriptor.

## Review Focus
1. Empty delivery specification: gracefully falls back to requisition descriptor.
2. Long specification strings (>255 chars): stored in `stock_in.specification` TEXT column without truncation.
3. Multiple delivery lines: each unit or line retains its own specific specification.
4. Asset assignment (`item.php`): selecting stock-in correctly fills both `brand_model` and `specification`.
5. Requisition item creation & editing: `product_requisition.php` and `edit_product_req.php` both display "Brand/Model".

---

### Task 1: Update Requisition UI to Brand/Model in Section 3

**Files:**
- Modify: `product_requisition.php:1298-1300` and `1906-1908`
- Modify: `edit_product_req.php:488-490` and `752-754`
- Test: `tests/test_requisition_brand_model_ui.cjs`

**Interfaces:**
- Produces: Updated Section 3 form fields labeled "Brand/Model" with placeholder "e.g. Dell Latitude 3420, HP ProBook 450 G8..."

- [x] **Step 1: Write UI test for Requisition Section 3 Brand/Model label and placeholder**

Write `tests/test_requisition_brand_model_ui.cjs` asserting that `product_requisition.php` and `edit_product_req.php` contain "Brand/Model" labels and updated placeholders.

- [x] **Step 2: Run test to verify it fails**

Run: `node tests/test_requisition_brand_model_ui.cjs`
Expected: FAIL (currently labeled "Specification")

- [x] **Step 3: Update `product_requisition.php` and `edit_product_req.php`**

Change label to `<label class="form-label">Brand/Model</label>` and placeholder to `placeholder="e.g. Dell Latitude 3420, HP ProBook 450 G8..."` in both initial HTML and dynamic JavaScript row templates.

- [x] **Step 4: Run test to verify it passes**

Run: `node tests/test_requisition_brand_model_ui.cjs`
Expected: PASS

- [x] **Step 5: Commit**

```bash
git add product_requisition.php edit_product_req.php tests/test_requisition_brand_model_ui.cjs
git commit -m "feat(requisition): change Section 3 specification field to Brand/Model"
```

---

### Task 2: Add Specification Field to Receive Delivery Modal in `due_products.php` & `js/due-tracking.js`

**Files:**
- Modify: `js/due-tracking.js:145-180`
- Test: `tests/test_due_delivery_spec_field.cjs`

**Interfaces:**
- Consumes: Requisition context items.
- Produces: `entries[i][specification]` input field rendered in each delivery card.

- [x] **Step 1: Write UI test for Delivery Specification field**

Write `tests/test_due_delivery_spec_field.cjs` testing that `addEntry()` generates an input with name `entries[0][specification]`, placeholder "e.g. Core i5 11th Gen, 16GB RAM, 512GB SSD", and appropriate label.

- [x] **Step 2: Run test to verify it fails**

Run: `node tests/test_due_delivery_spec_field.cjs`
Expected: FAIL

- [x] **Step 3: Implement specification field in `js/due-tracking.js`**

Add specification input field to the receipt entry grid in `js/due-tracking.js` inside `addEntry()` with `name="entries[${index}][specification]"`.

- [x] **Step 4: Run test to verify it passes**

Run: `node tests/test_due_delivery_spec_field.cjs`
Expected: PASS

- [x] **Step 5: Commit**

```bash
git add js/due-tracking.js tests/test_due_delivery_spec_field.cjs
git commit -m "feat(due-receive): add specification field to receive delivery entry cards"
```

---

### Task 3: Backend Processing & Stock-In Persistence

**Files:**
- Modify: `due_receipt_entries_helper.php:36-39`
- Modify: `requisition_vendor_helper.php:34-37`
- Modify: `requisition_receiving_helper.php:585-591` and `934-937`
- Test: `tests/test_delivery_specification_stock_in.php`

**Interfaces:**
- Consumes: `entries[i][specification]` from POST request.
- Produces: `$lines[$index]['specification']` populated and passed to `stock_in_stmt->execute(...)`.
- `stock_in.brand_model` populated with Requisition Brand/Model (`$item['specification']`).
- `stock_in.specification` populated with Delivery Receipt Specification (`$vendor_line['specification']`).

- [x] **Step 1: Write integration test for delivery receiving with specification**

Write `tests/test_delivery_specification_stock_in.php` that creates a test requisition with Brand/Model "Dell Latitude 3420", receives delivery with specification "Core i5 11th Gen, 16GB RAM, 512GB SSD", and verifies the resulting `stock_in` row has `brand_model = 'Dell Latitude 3420'` and `specification = 'Core i5 11th Gen, 16GB RAM, 512GB SSD'`.

- [x] **Step 2: Run test to verify it fails**

Run: `php tests/test_delivery_specification_stock_in.php`
Expected: FAIL

- [x] **Step 3: Update `due_receipt_entries_helper.php`, `requisition_vendor_helper.php`, and `requisition_receiving_helper.php`**

- In `due_receipt_entries_helper.php`, extract `specification` from `$entry['specification']`.
- In `requisition_vendor_helper.php`, preserve `specification` in normalized lines.
- In `requisition_receiving_helper.php`, pass requisition brand/model to `stock_in.brand_model` and delivery specification to `stock_in.specification`.

- [x] **Step 4: Run test to verify it passes**

Run: `php tests/test_delivery_specification_stock_in.php`
Expected: PASS

- [x] **Step 5: Commit**

```bash
git add due_receipt_entries_helper.php requisition_vendor_helper.php requisition_receiving_helper.php tests/test_delivery_specification_stock_in.php
git commit -m "feat(stock-in): persist requisition brand/model and delivery specification to stock_in"
```

---

### Task 4: Auto-fetch in Add Asset (`item.php`) & End-to-End Verification

**Files:**
- Test: `tests/test_stock_in_autofill_spec.php`
- Modify: `stock_in_autofill_card.php` (if needed)

**Interfaces:**
- Consumes: `get_stock_in_assets.php` JSON payload for the received stock_in record.
- Produces: Auto-filled `brand_model` and `specification` on asset assignment.

- [x] **Step 1: Write end-to-end test verifying stock-in API response and form autofill mapping**

Write `tests/test_stock_in_autofill_spec.php` to verify `get_stock_in_assets.php` returns the expected `brand_model` and `specification`, and that `stock_in_autofill_card.php` maps them accurately.

- [x] **Step 2: Run test to verify passing**

Run: `php tests/test_stock_in_autofill_spec.php`
Expected: PASS

- [x] **Step 3: Run full regression suite**

Run: `php tests/manual_stock_in_unassigned.php; php tests/test_requisition_unit.php; php tests/test_product_journey_helper.php`
Expected: All PASS

- [x] **Step 4: Commit**

```bash
git add tests/test_stock_in_autofill_spec.php
git commit -m "test: verify stock-in specification auto-fetch for asset assignment"
```
