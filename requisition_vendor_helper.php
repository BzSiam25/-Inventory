<?php
// One provided serial per unit. Dots are valid inside hardware serials.
function requisition_unit_serials(string $input,int $quantity):array {
    if($quantity<1)throw new InvalidArgumentException('Receiving quantity must be positive.');
    if(trim($input)==='')return array_fill(0,$quantity,'');
    $serials=array_values(array_filter(array_map('trim',preg_split('/[,;\r\n\x{FF0C}\x{060C}]+/u',$input)),fn($value)=>$value!==''));
    if(count($serials)!==$quantity)throw new InvalidArgumentException('Enter exactly '.$quantity.' hardware serial numbers, separated by commas, or leave the serial field empty to complete later.');
    $seen=[];foreach($serials as $serial){if(strlen($serial)>150)throw new InvalidArgumentException('A hardware serial must be within 150 characters.');$key=strtolower($serial);if(isset($seen[$key]))throw new InvalidArgumentException('Hardware serial numbers must be unique within a receipt line.');$seen[$key]=true;}
    return $serials;
}

function requisition_serial_entries(array $entries,int $quantity):string {
    if(count($entries)!==$quantity)throw new InvalidArgumentException('Enter one serial field per received unit.');
    $entries=array_map(fn($v)=>trim((string)$v),array_values($entries));
    if(!array_filter($entries,fn($v)=>$v!==''))return '';
    if(in_array('',$entries,true))throw new InvalidArgumentException('Complete all unit serials or leave all empty for pending details.');
    $serial=implode(', ',$entries);requisition_unit_serials($serial,$quantity);return $serial;
}

// Vendor splits are validated before any receipt or stock mutation.
function normalize_requisition_vendor_lines(array $lines, int $quantity, array $defaults): array {
    if (!$lines) return [array_merge($defaults, ['quantity' => $quantity,'upload_index'=>'single'])];
    $result = [];
    $sum = 0;
    foreach ($lines as $line_index=>$line) {
        if (!is_array($line)) throw new InvalidArgumentException('Invalid vendor allocation.');
        $qty = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);
        $vendor = trim((string)($line['vendor'] ?? ''));
        $price = $line['unit_price'] ?? '';
        if ($qty === false || $qty < 1 || $vendor === '' || strlen($vendor) > 255) throw new InvalidArgumentException('Every vendor allocation needs a vendor and a positive whole quantity.');
        if ($price !== '' && (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0)) throw new InvalidArgumentException('Vendor unit price must be a non-negative number.');
        $invoice = trim((string)($line['invoice'] ?? '')) ?: $defaults['invoice'];
        if (strlen($invoice) > 255) throw new InvalidArgumentException('Invoice number is too long.');
        $result[] = ['upload_index'=>(string)$line_index,'quantity' => $qty, 'vendor' => $vendor, 'invoice' => $invoice,
            'unit_price' => $price === '' ? $defaults['unit_price'] : (float)$price,
            'serial' => isset($line['unit_serials'])?requisition_serial_entries($line['unit_serials'],$qty):trim((string)($line['serial'] ?? '')),
            'specification' => trim((string)($line['specification'] ?? ($defaults['specification'] ?? ''))),
            'replacement_warranty'=>trim((string)($line['replacement_warranty']??$defaults['replacement_warranty']??'')),
            'service_warranty'=>trim((string)($line['service_warranty']??$defaults['service_warranty']??''))];
        $sum += $qty;
    }
    if ($sum !== $quantity) throw new InvalidArgumentException('Vendor quantities must equal the item receiving quantity.');
    return $result;
}

function ensure_requisition_vendor_schema($pdo): void {
    static $ready=[];$key=spl_object_id($pdo);if(isset($ready[$key]))return;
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns = $pdo->query('SHOW COLUMNS FROM stock_in')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('vendor_receipt_id', $columns, true)) {
        $pdo->exec('ALTER TABLE stock_in ADD COLUMN vendor_receipt_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD INDEX idx_vendor_receipt (vendor_receipt_id)');
    }
    $ready[$key]=true;
}
