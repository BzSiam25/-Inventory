<?php

/**
 * Unified Operator Attribution & Audit Helper
 *
 * Captures who performed an inventory operation (Assigned By / Transferred By /
 * Updated By / Issued By / Scrapped By) and formats operator names for Views.
 */

function inventory_operation_install_schema(PDO $pdo): void
{
    $sql = file_get_contents(__DIR__ . '/database/migrations/operation_actor_tracking.sql');
    foreach (explode(';', (string)$sql) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }

    $additions = [
        ['asset_repairs', 'performed_by', 'VARCHAR(100) NULL'],
        ['asset_repairs', 'performed_by_name', 'VARCHAR(255) NULL'],
        ['stock_out', 'issued_by', 'VARCHAR(100) NULL'],
        ['stock_out', 'issued_by_name', 'VARCHAR(255) NULL'],
        ['scrap', 'scrapped_by', 'VARCHAR(100) NULL'],
        ['scrap', 'scrapped_by_name', 'VARCHAR(255) NULL'],
    ];
    foreach ($additions as [$table, $col, $def]) {
        if (!inventory_operation_column_exists($pdo, $table, $col)) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
        }
    }
}

function inventory_operation_column_exists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = "$table.$column";
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        $cache[$key] = (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

function inventory_resolve_operator_names(PDO $pdo, array $empIds): array
{
    static $nameCache = [];
    $needed = [];
    foreach ($empIds as $raw) {
        $id = trim((string)$raw);
        if ($id !== '' && $id !== '0' && strtoupper($id) !== 'N/A' && !array_key_exists($id, $nameCache)) {
            $needed[$id] = true;
            $nameCache[$id] = '';
        }
    }
    if ($needed) {
        $list = array_keys($needed);
        $marks = implode(',', array_fill(0, count($list), '?'));
        try {
            $qAdmin = $pdo->prepare("SELECT emp_id, name FROM admin WHERE emp_id IN ($marks)");
            $qAdmin->execute($list);
            foreach ($qAdmin->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $eid = trim((string)$row['emp_id']);
                $nm = trim((string)($row['name'] ?? ''));
                if ($eid !== '' && $nm !== '') {
                    $nameCache[$eid] = $nm;
                }
            }
        } catch (Throwable $e) {}

        $missing = array_values(array_filter($list, static fn(string $id): bool => ($nameCache[$id] ?? '') === ''));
        if ($missing) {
            $m2 = implode(',', array_fill(0, count($missing), '?'));
            try {
                $qEmp = $pdo->prepare("SELECT emp_id, name FROM employee_info WHERE emp_id IN ($m2)");
                $qEmp->execute($missing);
                foreach ($qEmp->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $eid = trim((string)$row['emp_id']);
                    $nm = trim((string)($row['name'] ?? ''));
                    if ($eid !== '' && $nm !== '') {
                        $nameCache[$eid] = $nm;
                    }
                }
            } catch (Throwable $e) {}
        }
    }

    $result = [];
    foreach ($empIds as $raw) {
        $id = trim((string)$raw);
        if ($id !== '' && isset($nameCache[$id])) {
            $result[$id] = $nameCache[$id];
        }
    }
    return $result;
}

function inventory_current_operator(?PDO $pdo = null): array
{
    $empId = trim((string)($_SESSION['emp_id'] ?? ''));
    $name = trim((string)($_SESSION['name'] ?? $_SESSION['user_name'] ?? ''));
    if ($name === '' && $empId !== '' && $pdo instanceof PDO) {
        $names = inventory_resolve_operator_names($pdo, [$empId]);
        $name = $names[$empId] ?? '';
    }
    $role = function_exists('is_super_admin') && is_super_admin()
        ? 'Super Admin'
        : (function_exists('is_company_admin') && is_company_admin() ? 'Company Admin' : 'Moderator');
    $at = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d H:i:s');

    return [
        'emp_id' => $empId,
        'name' => $name,
        'role' => $role,
        'at' => $at,
    ];
}

function inventory_format_operator($operator, array $nameMap = []): string
{
    if (is_array($operator)) {
        $empId = trim((string)($operator['emp_id'] ?? ''));
        $name = trim((string)($operator['name'] ?? ''));
        if ($name === '' && $empId !== '' && isset($nameMap[$empId])) {
            $name = trim((string)$nameMap[$empId]);
        }
        if ($name !== '' && $empId !== '') {
            return "$name ($empId)";
        }
        return $name !== '' ? $name : $empId;
    }
    $empId = trim((string)$operator);
    if ($empId === '' || $empId === '0' || strtoupper($empId) === 'N/A') {
        return '';
    }
    $name = trim((string)($nameMap[$empId] ?? ''));
    return $name !== '' ? "$name ($empId)" : $empId;
}

function inventory_record_operation(PDO $pdo, array $entry): void
{
    try {
        $op = inventory_current_operator($pdo);
        $actorId = trim((string)($entry['actor_emp_id'] ?? $op['emp_id']));
        $actorName = trim((string)($entry['actor_name'] ?? $op['name']));
        $actorRole = trim((string)($entry['actor_role'] ?? $op['role']));
        $now = $op['at'];

        $stmt = $pdo->prepare(
            'INSERT INTO operation_audit_logs
             (company_code, module, action, target_type, target_id, target_tag,
              actor_emp_id, actor_name, actor_role, recipient_emp_id, recipient_name,
              summary, metadata_json, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim((string)($entry['company_code'] ?? '')),
            trim((string)($entry['module'] ?? 'system')),
            trim((string)($entry['action'] ?? 'update')),
            trim((string)($entry['target_type'] ?? 'asset')),
            isset($entry['target_id']) && (int)$entry['target_id'] > 0 ? (int)$entry['target_id'] : null,
            trim((string)($entry['target_tag'] ?? '')),
            $actorId,
            $actorName,
            $actorRole,
            trim((string)($entry['recipient_emp_id'] ?? '')),
            trim((string)($entry['recipient_name'] ?? '')),
            mb_substr(trim((string)($entry['summary'] ?? '')), 0, 500),
            isset($entry['metadata']) ? json_encode($entry['metadata'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            $now,
        ]);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1146) {
            error_log('Operation audit log error: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        error_log('Operation audit log error: ' . $e->getMessage());
    }
}

function inventory_asset_audit_stamp(PDO $pdo, int $assetId, array $keys = ['last_updated_by'], ?array $operator = null): void
{
    if ($assetId <= 0 || !$keys) {
        return;
    }
    try {
        $op = $operator ?? inventory_current_operator($pdo);
        if ($op['emp_id'] === '' && $op['name'] === '') {
            return;
        }
        $stmt = $pdo->prepare('SELECT custom_fields FROM assets WHERE id = ? LIMIT 1');
        $stmt->execute([$assetId]);
        $raw = $stmt->fetchColumn();
        if ($raw === false) {
            return;
        }
        $fields = json_decode((string)$raw ?: '{}', true);
        if (!is_array($fields)) {
            $fields = [];
        }
        $stamp = [
            'emp_id' => $op['emp_id'],
            'name' => $op['name'],
            'role' => $op['role'],
            'at' => $op['at'],
        ];
        foreach ($keys as $k) {
            if ($k === 'created_by' && !empty($fields['created_by']['emp_id'])) {
                continue;
            }
            $fields[$k] = $stamp;
        }
        $upd = $pdo->prepare('UPDATE assets SET custom_fields = ? WHERE id = ?');
        $upd->execute([json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $assetId]);
    } catch (Throwable $e) {
        error_log('Asset audit stamp error: ' . $e->getMessage());
    }
}
