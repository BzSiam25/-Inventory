<?php
// Vendor splits are validated before any receipt or stock mutation.
function normalize_requisition_vendor_lines(array $lines, int $quantity, array $defaults): array {
    if (!$lines) return [array_merge($defaults, ['quantity' => $quantity])];
    $result = [];
    $sum = 0;
    foreach ($lines as $line) {
        if (!is_array($line)) throw new InvalidArgumentException('Invalid vendor allocation.');
        $qty = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);
        $vendor = trim((string)($line['vendor'] ?? ''));
        $price = $line['unit_price'] ?? '';
        if ($qty === false || $qty < 1 || $vendor === '' || strlen($vendor) > 255) throw new InvalidArgumentException('Every vendor allocation needs a vendor and a positive whole quantity.');
        if ($price !== '' && (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0)) throw new InvalidArgumentException('Vendor unit price must be a non-negative number.');
        $invoice = trim((string)($line['invoice'] ?? '')) ?: $defaults['invoice'];
        if (strlen($invoice) > 255) throw new InvalidArgumentException('Invoice number is too long.');
        $result[] = ['quantity' => $qty, 'vendor' => $vendor, 'invoice' => $invoice,
            'unit_price' => $price === '' ? $defaults['unit_price'] : (float)$price,
            'serial' => trim((string)($line['serial'] ?? ''))];
        $sum += $qty;
    }
    if ($sum !== $quantity) throw new InvalidArgumentException('Vendor quantities must equal the item receiving quantity.');
    return $result;
}

function ensure_requisition_vendor_schema($pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS requisition_vendor_receipts (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(100) NOT NULL,
        requisition_item_id INT NOT NULL,
        vendor_name VARCHAR(255) NOT NULL,
        invoice_no VARCHAR(255) NOT NULL DEFAULT '',
        quantity INT NOT NULL,
        unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
        received_date DATE NOT NULL,
        company_code VARCHAR(100) NOT NULL,
        document_path VARCHAR(255) NULL,
        created_by VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_vendor_req_item (requisition_id, requisition_item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columns = $pdo->query('SHOW COLUMNS FROM stock_in')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('vendor_receipt_id', $columns, true)) {
        $pdo->exec('ALTER TABLE stock_in ADD COLUMN vendor_receipt_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD INDEX idx_vendor_receipt (vendor_receipt_id)');
    }
}
