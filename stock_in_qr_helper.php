<?php

function stock_in_qr_unit(array $row): ?array
{
    $prdSerial = trim((string)($row['prd_serial_number'] ?? ''));
    $productSerial = trim((string)($row['product_serial_number'] ?? ''));
    $assetTag = trim((string)($row['purbani_serial_number'] ?? ''));
    $placeholder = static fn(string $value): bool => in_array(strtolower($value), ['', '-', '0', 'na', 'n/a', 'unknown'], true);
    $productSerial = $placeholder($productSerial) ? $assetTag : $productSerial;

    if ((int)($row['quantity'] ?? 0) !== 1
        || ($row['details_status'] ?? '') !== 'completed'
        || trim((string)($row['requisition_id'] ?? '')) === ''
        || (int)($row['requisition_item_id'] ?? 0) <= 0
        || $placeholder($prdSerial)
        || $placeholder($productSerial)) {
        return null;
    }

    return [
        'prd_serial' => $prdSerial,
        'product_serial' => $productSerial,
        'specification' => trim((string)($row['specification'] ?? '')),
    ];
}

function stock_in_qr_lookup(PDO $pdo, int $id): ?array
{
    $query = $pdo->prepare(
        "SELECT s.*, p.product_name
         FROM stock_in s
         JOIN requisition_items i ON i.id = s.requisition_item_id AND i.requisition_id = s.requisition_id
         JOIN product_requisition r ON r.requisition_id = i.requisition_id
         LEFT JOIN stock_catalog p ON p.id = s.product_id
         WHERE s.id = ?"
    );
    $query->execute([$id]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function stock_in_qr_latest_for_assets(PDO $pdo, array $assets, string $company): array
{
    $tags = [];
    $serials = [];
    foreach ($assets as $asset) {
        $tag = trim((string)($asset['purbani_serial_number'] ?? ''));
        $serial = trim((string)($asset['prd_serial_number'] ?? ''));
        if ($tag !== '') $tags[$tag] = true;
        if ($serial !== '') $serials[$serial] = true;
    }
    if (!$tags && !$serials) return [];

    $conditions = [];
    $params = [$company];
    foreach ([['purbani_serial_number', array_keys($tags)], ['prd_serial_number', array_keys($serials)]] as [$column, $values]) {
        if (!$values) continue;
        $conditions[] = "s.$column IN (" . implode(',', array_fill(0, count($values), '?')) . ')';
        array_push($params, ...$values);
    }
    $query = $pdo->prepare(
        "SELECT s.*, p.product_name
         FROM stock_in s
         JOIN requisition_items i ON i.id = s.requisition_item_id AND i.requisition_id = s.requisition_id
         JOIN product_requisition r ON r.requisition_id = i.requisition_id
         LEFT JOIN stock_catalog p ON p.id = s.product_id
         WHERE COALESCE(NULLIF(s.company_code, ''), s.consignee_company) = ?
           AND (" . implode(' OR ', $conditions) . ")
         ORDER BY s.created_at DESC, s.id DESC"
    );
    $query->execute($params);

    $byTag = [];
    $bySerial = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $unit = stock_in_qr_unit($row);
        if (!$unit) continue;
        $entry = ['id' => (int)$row['id'], 'unit' => $unit];
        $tag = trim((string)($row['purbani_serial_number'] ?? ''));
        $serial = trim((string)($row['prd_serial_number'] ?? ''));
        if ($tag !== '' && !isset($byTag[$tag])) $byTag[$tag] = $entry;
        if ($serial !== '' && !isset($bySerial[$serial])) $bySerial[$serial] = $entry;
    }

    $latest = [];
    foreach ($assets as $asset) {
        $assetId = (int)($asset['id'] ?? 0);
        if ($assetId <= 0) continue;
        $tag = trim((string)($asset['purbani_serial_number'] ?? ''));
        $serial = trim((string)($asset['prd_serial_number'] ?? ''));
        $entry = ($tag !== '' ? ($byTag[$tag] ?? null) : null)
            ?? ($serial !== '' ? ($bySerial[$serial] ?? null) : null);
        if ($entry) $latest[$assetId] = $entry;
    }
    return $latest;
}

function stock_in_qr_text(array $unit): string
{
    return "Product Serial: " . $unit['product_serial'] . "\nPRD Serial Number: " . $unit['prd_serial']
        . "\nSpecification: " . ($unit['specification'] !== '' ? $unit['specification'] : 'Not recorded');
}

function stock_in_qr_svg(string $payload): string
{
    require_once __DIR__ . '/vendor/autoload.php';
    $matrix = (new TCPDF2DBarcode($payload, 'QRCODE,M'))->getBarcodeArray();
    if (empty($matrix['bcode'])) {
        throw new RuntimeException('Unable to encode this QR label.');
    }
    // Use four white modules around the grid so the code scans on any background.
    $quiet = 4;
    $width = $matrix['num_cols'] + 2 * $quiet;
    $height = $matrix['num_rows'] + 2 * $quiet;
    $path = '';
    foreach ($matrix['bcode'] as $y => $row) {
        foreach ($row as $x => $on) {
            if ($on) {
                $path .= 'M' . ($x + $quiet) . ' ' . ($y + $quiet) . 'h1v1h-1z';
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '" shape-rendering="crispEdges">'
        . '<rect width="100%" height="100%" fill="white"/><path fill="black" d="' . $path . '"/></svg>';
}
