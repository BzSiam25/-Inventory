# Shared invoices and partial deliveries

## Save one shop invoice for several products

1. Open **Requisition History**, find the requisition and click **Receive**.
2. Open **Invoices & covered products → Add invoice / link an earlier upload**.
3. Enter the supplier, invoice number and invoice date. Upload the invoice once. You can attach multiple files to that invoice.
4. Select every requisition product covered by this invoice. Enter the **full invoiced quantity**, including units arriving later.
5. Click **Save invoice**. This saves the invoice only; it does not receive products or increase stock.
6. Repeat for other shops, selecting only their products/quantities. One product can be split between invoices, up to its requested quantity.

## Receive what arrived

1. Beside each product, select its saved invoice. A single available invoice is selected automatically.
2. Enter **Receive Now** quantities for the products that arrived. Set the other products to **0**.
3. Complete receiving date, target branch, remarks, per-unit hardware serials and unit prices.
4. Confirm receiving. The saved invoice is attached to the received stock records. Its file is reused, not uploaded again.
5. For quantities from different shops on the same product, open **Vendor allocation**, add each shop's quantity and choose its saved invoice.

## Example: five units invoiced, four arrive now

- Save an invoice covering quantity **5**.
- Receive **4** against it. The invoice shows **4/5 received, 1 invoice balance**; the requisition still has one due.
- When the last unit arrives, reopen **Receive**, choose the same invoice and receive **1** with its delivery date and serial.
- No new payment-slip upload is needed. The invoice then shows **5/5 received, 0 invoice balance**.

## If the first invoice was accidentally saved for only the delivered quantity

If five Mouse units were requested but the invoice was saved for four and all four are received, click **Use same invoice for remaining 1 Mouse** beside that invoice. This explicitly extends its coverage to five, reuses its existing document and restores the supplier, invoice number and last unit price. It does not receive the fifth unit automatically. Check the new delivery date, enter the fifth unit's serial, and confirm receiving normally. Another invoice's reserved quantity cannot be claimed, and retrying the same adjustment cannot double it.

## Due Products uses the same invoice ledger

Open **Due Products → Receive**. Saved invoices covering that product are selected automatically when there is one choice; supplier, invoice number and the last unit price are filled, and upload is skipped. Enter the new delivery date/serial and confirm.

For a new invoice, set **Total quantity on this invoice (including later deliveries)** to the full invoiced quantity. For example, keep it at **5** while setting **Quantity to receive now** to **4**. Saving the receipt registers the invoice and delivery together. The fifth unit later reuses the saved invoice without another upload.

If the earlier invoice was saved for only four, click **Use same invoice for remaining 1**. The same explicit action can link another product from the requisition to that invoice; quantity limits and permissions are checked on the server.

## Earlier uploads

Choose **Or use an earlier uploaded document**, enter the matching original supplier and invoice number, and select the covered products/quantities. Existing receipt rows with the same requisition, product, supplier, invoice number and file are linked automatically; their received quantities remain counted. Ambiguous or unrelated old documents are not guessed.

Invoices and product links are retained independently of individual deliveries. Products on an invoiced requisition are protected from the legacy Edit page's delete-and-recreate operation, which would break these links.

## Deployment

The application adds the invoice tables and nullable receipt reference when loading Requisition History. On another installation, run `php tools/maintenance/enable_receiving_transactions.php` to preview, then `--apply` to back up and convert legacy `products`/`branch_stocks` tables to InnoDB. Invoice creation and receipt updates require transaction-safe storage. Backups contain private inventory data and are ignored by Git.

Checks: `php tests/requisition_invoices_integration.php` and `node tests/requisition_invoices_ui.cjs`. Integration fixtures roll back; uploaded files are not created by these tests.
