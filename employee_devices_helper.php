<?php

require_once __DIR__ . '/employee_lookup_helper.php';
require_once __DIR__ . '/product_journey_helper.php';

function employee_device_report(PDO $pdo, string $employeeId, ?string $office): array
{
    $directoryScope = '';
    $assetScope = '';
    $aliases = $office === null ? [] : employee_company_aliases($office);
    if ($aliases) {
        $marks = implode(', ', array_fill(0, count($aliases), '?'));
        $directoryScope = " AND TRIM(company) IN ($marks)";
        $assetScope = " AND TRIM(a.company_code) IN ($marks)";
    }
    $directory = $pdo->prepare("SELECT emp_id, name, designation, section, department, company
        FROM employee_info WHERE emp_id = ?$directoryScope");
    $directory->execute(array_merge([$employeeId], $aliases));
    $employee = $directory->fetch(PDO::FETCH_ASSOC) ?: null;

    $custom = "IF(JSON_VALID(a.custom_fields), a.custom_fields, '{}')";
    $storedId = "NULLIF(JSON_UNQUOTE(JSON_EXTRACT($custom, '$.existing_user_id')), 'null')";
    // Older installations keep this field exclusively in JSON.
    if ($pdo->query("SHOW COLUMNS FROM assets LIKE 'existing_user_id'")->fetchColumn()) {
        $storedId = "COALESCE($storedId, a.existing_user_id)";
    }
    $holderFilter = "TRIM(LEADING '0' FROM TRIM($storedId)) = ?";
    $params = array_merge($aliases, [$employeeId]);
    $hasTransfers = (bool)$pdo->query("SHOW COLUMNS FROM transfer_history LIKE 'internal_transfer_details'")->fetchColumn();
    if ($hasTransfers) {
        $transfer = "IF(JSON_VALID(t.internal_transfer_details), t.internal_transfer_details, '{}')";
        $holderFilter .= " OR a.id IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT($transfer, '$.asset_id')) AS UNSIGNED)
            FROM transfer_history t
            WHERE TRIM(LEADING '0' FROM TRIM(JSON_UNQUOTE(JSON_EXTRACT($transfer, '$.to.emp_id')))) = ?)";
        $params[] = $employeeId;
    }
    $stmt = $pdo->prepare("SELECT a.*, c.name AS category_name
        FROM assets a JOIN categories c ON c.id = a.category_id
        WHERE COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0
          AND (COALESCE(a.transfer_flag, 0) = 0 OR TRIM(a.location) = TRIM(a.company_code))
          $assetScope
          AND ($holderFilter)
        ORDER BY c.name, a.company_code, a.serial_no, a.id");
    $stmt->execute($params);
    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $transfers = [];
    if ($hasTransfers) {
        foreach (array_chunk(array_column($candidates, 'id'), 400) as $ids) {
            $transfers += journey_custody_transfers($pdo, $ids);
        }
    }

    $devices = [];
    $counts = [];
    foreach ($candidates as $asset) {
        $custody = journey_current_custody($pdo, $asset, null, $transfers[(int)$asset['id']] ?? []);
        if ($custody['type'] !== 'assigned' || ltrim(trim($custody['emp_id']), '0') !== $employeeId) {
            continue;
        }
        $category = $asset['category_name'];
        $counts[$category] = ($counts[$category] ?? 0) + 1;
        $devices[] = [
            'id' => (int)$asset['id'],
            'category' => $category,
            'office' => employee_company_code($custody['company_code']),
            'tag' => $asset['purbani_serial_number'],
            'serial' => $asset['prd_serial_number'],
            'model' => $asset['brand_model'] ?: $asset['item_name'],
            'condition' => $custody['status'],
            'received_on' => $custody['received_on'],
        ];
    }

    return [
        'id' => $employeeId, 'employee' => $employee, 'devices' => $devices, 'counts' => $counts,
        'as_of' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('d M Y, h:i:s A') . ' (Dhaka)',
    ];
}
