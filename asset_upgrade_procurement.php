<?php

require_once __DIR__ . '/product_journey_helper.php';

function asset_upgrade_procurement(PDO $pdo, ?array $receipt, array $fields = []): array
{
    $link = journey_requisition_reference($pdo, $receipt, $fields, [], '');
    $requisition = null;
    if ($link) {
        $query = $pdo->prepare('SELECT r.requisition_id, r.req_date, r.requested_by, r.emp_id, r.dept,
            r.company_name, r.receiving_status, r.payment_slip_path,
            i.item_name, i.specification, i.purpose_reason, i.requested_qty, i.unit
            FROM product_requisition r LEFT JOIN requisition_items i
            ON i.requisition_id = r.requisition_id AND i.id = ? WHERE r.requisition_id = ?');
        $query->execute([$link['item_id'], $link['requisition_id']]);
        $requisition = $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $receiptId = (int)($receipt['id'] ?? 0);
    $vendorId = (int)($receipt['vendor_receipt_id'] ?? $fields['purchase_receipt_id'] ?? 0);
    $vendor = null;
    $invoice = null;
    if ($vendorId && $link && $link['item_id']) {
        try {
            $query = $pdo->prepare('SELECT * FROM requisition_vendor_receipts
                WHERE id = ? AND requisition_id = ? AND requisition_item_id = ?');
            $query->execute([$vendorId, $link['requisition_id'], $link['item_id']]);
            $vendor = $query->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!empty($vendor['invoice_id'])) {
                $query = $pdo->prepare('SELECT i.id, i.invoice_no, i.invoice_date, i.documents
                    FROM requisition_invoices i JOIN requisition_invoice_items ii ON ii.invoice_id = i.id
                    WHERE i.id = ? AND i.requisition_id = ? AND ii.requisition_item_id = ?');
                $query->execute([$vendor['invoice_id'], $link['requisition_id'], $link['item_id']]);
                $invoice = $query->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) !== 1146) {
                throw $error;
            }
        }
    }

    $documents = [];
    $addDocument = static function (?string $path, ?string $name, string $scope) use (&$documents): void {
        if ($path && preg_match('~^uploads/(?:requisition_docs|stock_in_docs|stock_documents|receipts)/[^/]+$~D', $path)) {
            $documents[$path] ??= ['name' => $name ?: basename($path), 'scope' => $scope,
                'url' => 'download.php?' . http_build_query(['path' => $path])];
        }
    };
    foreach (json_decode($invoice['documents'] ?? '[]', true) ?: [] as $doc) {
        $addDocument($doc['payment_slip_path'] ?? null, $doc['payment_slip_original_name'] ?? null, 'Invoice');
    }
    $addDocument($vendor['document_path'] ?? null, null, 'Vendor receipt');
    if ($receiptId) {
        $query = $pdo->prepare("SELECT file_path, original_file_name FROM stock_in_documents WHERE stock_in_id = ? AND status = 'active'");
        $query->execute([$receiptId]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $doc) {
            $addDocument($doc['file_path'], $doc['original_file_name'], 'Stock In attachment');
        }
    }
    if (!$documents && $requisition) {
        $addDocument($requisition['payment_slip_path'], null, 'Requisition-level attachment');
    }
    if ($requisition) {
        unset($requisition['payment_slip_path']);
    }
    $unitPrice = $receipt['unit_price'] ?? null;
    if ((float)$unitPrice <= 0) {
        $unitPrice = (float)($vendor['unit_price'] ?? 0) > 0 ? $vendor['unit_price'] : null;
    }
    if ($unitPrice === null && (int)($receipt['quantity'] ?? 0) > 0 && (float)($receipt['total_cost'] ?? 0) > 0) {
        $unitPrice = number_format((float)$receipt['total_cost'] / (int)$receipt['quantity'], 2, '.', '');
    }
    return [
        'original_stock_in_id' => $receiptId ?: null,
        'requisition_id' => $link['requisition_id'] ?? null,
        'requisition_item_id' => $link['item_id'] ?? null,
        'vendor_receipt_id' => $vendor['id'] ?? null,
        'invoice_id' => $invoice['id'] ?? null,
        'requisition' => $requisition,
        'vendor' => $vendor['vendor_name'] ?? $receipt['purchase_from'] ?? '',
        'invoice_no' => $invoice['invoice_no'] ?? $vendor['invoice_no'] ?? '',
        'invoice_date' => $invoice['invoice_date'] ?? '',
        'received_date' => $vendor['received_date'] ?? $receipt['sr_date'] ?? '',
        'unit_price' => $unitPrice,
        'documents' => array_values($documents),
    ];
}

function asset_upgrade_old_receipt(PDO $pdo, array $asset, array $fields): ?array
{
    $savedId = (int)($fields['stock_in_id'] ?? $fields['source_stock_in_id'] ?? 0);
    $office = (string)($fields['registration_stock_office'] ?? '');
    $tag = (string)($fields['office_transfer']['original_asset_tag'] ?? $asset['purbani_serial_number']);
    if ($savedId) {
        return inventory_asset_registration_receipt($pdo, $savedId, '', '', $office, true);
    }
    if ($office === '' && empty($fields['office_transfer'])) {
        $office = $asset['company_code'];
    }
    return $office !== '' && journey_linkable_serial($tag) !== ''
        ? inventory_asset_registration_receipt($pdo, 0, $tag, '', $office, true) : null;
}
