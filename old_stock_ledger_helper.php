<?php

function old_stock_ledger_installed(PDO $pdo): bool
{
    static $installed;
    $installed ??= new WeakMap();
    return $installed[$pdo] ??= (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_out' AND COLUMN_NAME='transfer_history_id'")->fetchColumn();
}

function old_stock_ledger_cycle(PDO $pdo, int $assetId, string $company, int $cycle): ?array
{
    $query = $pdo->prepare('SELECT id, category_id, status, return_details FROM old_stock_in
        WHERE asset_id = ? AND company_code = ? AND return_cycle = ?');
    $query->execute([$assetId, $company, $cycle]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function old_stock_ledger_save(PDO $pdo, int $assetId, int $categoryId, string $company, array $details, ?string $operator = null): int
{
    $cycle = max(1, (int)($details['cycle'] ?? 1));
    $status = match ($details['state'] ?? '') {
        'available' => 'available',
        'repair' => 'repair',
        'reassigned' => 'assigned',
        'installed_component' => 'installed',
        default => throw new InvalidArgumentException('Unknown Old Stock In status.'),
    };
    $previous = $details['previous_holder'] ?? [];
    $source = $details['source_module'] ?? $details['source'] ?? null;
    $values = [
        $status, $details['condition'] ?? null, $details['location'] ?? null,
        $previous['emp_id'] ?? null, $previous['name'] ?? null, ($details['returned_on'] ?? '') ?: null,
        $operator, $source, $details['note'] ?? null, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ];
    $existing = old_stock_ledger_cycle($pdo, $assetId, $company, $cycle);
    if ($existing) {
        $query = $pdo->prepare('UPDATE old_stock_in SET status=?, item_condition=?, stock_location=?,
            previous_employee_id=?, previous_employee_name=?, received_on=?, received_by=COALESCE(received_by, ?),
            return_source=?, remarks=?, return_details=? WHERE id=?');
        $query->execute([...$values, $existing['id']]);
        return (int)$existing['id'];
    }
    $assetLookup = $pdo->prepare("SELECT COALESCE(NULLIF(a.item_name, ''), c.name) AS device_name, a.purbani_serial_number AS asset_tag
        FROM assets a LEFT JOIN categories c ON c.id=a.category_id WHERE a.id=?");
    $assetLookup->execute([$assetId]);
    $asset = $assetLookup->fetch(PDO::FETCH_ASSOC) ?: [];
    $deviceName = ($details['device_name'] ?? '') ?: ($asset['device_name'] ?? null);
    $assetTag = ($details['asset_tag'] ?? '') ?: ($asset['asset_tag'] ?? null);
    $query = $pdo->prepare('INSERT INTO old_stock_in (asset_id,category_id,device_name,asset_tag,company_code,return_cycle,status,
        item_condition,stock_location,previous_employee_id,previous_employee_name,received_on,received_by,
        return_source,remarks,return_details) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $query->execute([$assetId, $categoryId, $deviceName, $assetTag, $company, $cycle, ...$values]);
    return (int)$pdo->lastInsertId();
}

function old_stock_ledger_issue(PDO $pdo, int $returnId, int $assetId, int $categoryId, string $company, array $event, int $historyId): void
{
    $query = $pdo->prepare('INSERT INTO stock_out (asset_id,category_id,company_code,old_stock_in_id,
        transfer_history_id,source_type,quantity,out_date,emp_id,remarks)
        VALUES (?,?,?,?,?,\'old_stock_in\',1,?,?,?)');
    $query->execute([$assetId, $categoryId, $company, $returnId, $historyId, $event['handover_date'],
        (string)($event['to']['emp_id'] ?? ''), $event['note'] ?? null]);
}
