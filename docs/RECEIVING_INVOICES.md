# Receiving products against shop invoices

Open **Requisition → Requisition Due Items → Receive**.

First choose the receiving layout:

- **Same Shop**: one shared invoice interface. All unlinked products are selected by default, across categories. Upload once and enter full invoice quantities including later arrivals.
- **Different Shops**: a product-by-product interface. Choose a product's **Add shop invoice** button, save that shop's document and quantity, then repeat for other products. A product can also have quantities split between shops.

Changing layouts preserves typed invoice details and the selected upload. The choice changes the interface only: it does not rewrite existing invoice links, receive products automatically, or merge shops. Previously saved invoices remain reusable on both paths.


1. In **Shop invoices**, choose **New shop invoice**. Enter the supplier, invoice/challan number and date. Upload its document once (or link an earlier upload from this requisition).
2. Tick every product on that invoice, across all categories. Set each product's full purchased quantity, including units arriving later. Save the invoice and product links.
3. In the delivery entry, choose the saved invoice. Its supplier, invoice number and document are restored. Enter the actual receiving date, destination, units received now, unit serial numbers and unit price. Confirm receiving.
4. For a later delivery, open Receive again and choose the same saved invoice. Its remaining quantity and last price/destination are restored; no document upload is needed.

For five products from one shop, save one invoice covering all five products. For five different shops, save five invoices and link each to that shop's products. If one product comes from multiple shops, split the invoice quantities between them; use separate receiving entries for each invoice.

To link another product to an invoice already saved, open the invoice editor and choose that saved invoice. Select its additional products/quantities and save. The existing document is reused; no new upload is requested. Products are never attached to an unrelated invoice automatically.

Every stock unit references its invoice's saved document. A single physical upload can therefore appear on multiple category/product records without duplicate file uploads. Coverage cannot exceed the requested quantity, and receipts cannot exceed the invoice balance. Existing invoices and stock records remain linked; no database migration or historical cleanup is required for this change.

## Product-specific serial entry

Each delivery entry starts with **Select product**. Choose a requisition product, choose its saved shop invoice, and enter the quantity arriving now. One clearly labelled hardware-serial box appears for every unit (for example, Laptop · Unit 1 and Laptop · Unit 2). Enter a single serial per box; comma-separated entry is not needed.

Use **Add another delivery entry** to receive another product or another shop's delivery in the same confirmation. Each entry keeps its own product ID, invoice, price, quantity and unit serials. Changing a product clears that entry's old serials so they cannot be attached to the new product accidentally. The server validates product ownership, per-product due balances and unique serials, then saves the complete batch in one transaction. Later deliveries continue to reuse the saved invoice document.

## Due and received totals

Due quantity is calculated on every read as `max(0, requested quantity - received quantity)`. Summary totals and row balances use this same calculation rather than trusting a cached due/status value. Summary metrics cover all categories for the selected company (or all companies); the list total follows the active search/category filters.

The page fetches a fresh, read-only database snapshot every 10 seconds while visible. Metrics, category counts, filters and ledger rows update together from that snapshot. Refresh pauses while a receiving popup is open or a filter is being edited, preserving unsaved serial numbers, documents and searches. Opening Receive loads current balances, and confirmation locks/rechecks quantities server-side to prevent over-receiving. Failed background refreshes retain the last valid data and display an update-delayed status.
