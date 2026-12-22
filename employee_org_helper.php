<?php

/**
 * Dynamic Organization Master Fields Helper (Department, Designation, Section)
 */

function employee_org_allowed_types(): array
{
    return ['department', 'designation', 'section'];
}

function employee_org_default_master_lists(): array
{
    return [
        'designation' => [
            'ED', 'Sr. DGM', 'DGM', 'Sr. AGM', 'AGM', 'Head of Marketing',
            'Sr. Manager', 'Manager', 'Outlet Manager', 'Dy. Manager', 'Asst. Manager',
            'Sr. Fashion Designer', 'Fashion Designer', 'Sr. Merchandiser', 'Merchandiser',
            'Sr. Executive', 'Executive', 'Front Desk Executive', 'Sr. Officer', 'Officer',
            'Asst. Officer', 'Sr. Supervisor', 'Supervisor', 'Sr. IT Assistant',
            'Sr. Procurement Assistant', 'Procurement Assistant', 'Electrician',
            'Transport Assistant', 'Sr. Messenger',
        ],
        'section' => [
            'Foreign', 'Local', 'Legal', 'In House Documentation', 'Yarn Sales',
            'Collection & Credit Manag', 'Despatch', 'Admin', 'Transport', 'IT',
            'General', 'Internal Audit', 'HR', 'Accounts', 'Finance', 'Civil',
            'Treasurey', 'Co-Ordination', 'Dyeing Sales (Sub-Contact', 'Export',
            'Apparel', 'Import & Banking', 'Operation', 'Design',
            'Marketing & Branding', 'Merchandising', 'Wearhouse', 'Quality',
        ],
        'department' => [
            'Procurement', 'Finance & Accounts', 'Marketing', 'HR & Administration',
            'Internal Audit', 'Commercial', 'Sales & Retail Operation',
            'Design & Product Development', 'Marketing & Branding', 'Merchandising',
            'Wearhouse', 'Quality Assurance',
        ],
    ];
}

function employee_org_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $sql = file_get_contents(__DIR__ . '/database/migrations/employee_org_options.sql');
    if ($sql !== false && trim($sql) !== '') {
        $pdo->exec($sql);
    }

    // Seed canonical HR master lists idempotently
    try {
        $seedStmt = $pdo->prepare(
            'INSERT IGNORE INTO employee_org_options (option_type, option_name, created_by) VALUES (?, ?, ?)'
        );
        foreach (employee_org_default_master_lists() as $optType => $names) {
            foreach ($names as $optName) {
                $seedStmt->execute([$optType, $optName, 'master']);
            }
        }
    } catch (Throwable $e) {
        error_log('Org master default seed skipped: ' . $e->getMessage());
    }
}

function employee_org_list(PDO $pdo): array
{
    employee_org_ensure_schema($pdo);
    $grouped = [
        'department' => [],
        'designation' => [],
        'section' => [],
    ];
    $stmt = $pdo->query(
        'SELECT id, option_type, option_name
         FROM employee_org_options
         ORDER BY option_type ASC, option_name ASC'
    );
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $t = (string)$row['option_type'];
        if (isset($grouped[$t])) {
            $grouped[$t][] = [
                'id' => (int)$row['id'],
                'name' => (string)$row['option_name'],
            ];
        }
    }
    return $grouped;
}

function employee_org_add(PDO $pdo, string $type, string $name, string $actorEmpId = ''): array
{
    employee_org_ensure_schema($pdo);
    $type = strtolower(trim($type));
    if (!in_array($type, employee_org_allowed_types(), true)) {
        throw new InvalidArgumentException('Invalid organization field type.');
    }
    $clean = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    if ($clean === '' || mb_strlen($clean) > 150) {
        throw new InvalidArgumentException('Enter a valid name (1 to 150 characters).');
    }

    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO employee_org_options (option_type, option_name, created_by) VALUES (?, ?, ?)'
    );
    $stmt->execute([$type, $clean, $actorEmpId !== '' ? $actorEmpId : null]);

    return employee_org_list($pdo);
}

function employee_org_rename(PDO $pdo, int $id, string $newName, bool $syncEmployees = true): array
{
    employee_org_ensure_schema($pdo);
    if ($id <= 0) {
        throw new InvalidArgumentException('Invalid option ID.');
    }
    $clean = trim(preg_replace('/\s+/', ' ', $newName) ?? $newName);
    if ($clean === '' || mb_strlen($clean) > 150) {
        throw new InvalidArgumentException('Enter a valid name (1 to 150 characters).');
    }

    $ownsTx = !$pdo->inTransaction();
    if ($ownsTx) {
        $pdo->beginTransaction();
    }
    try {
        $q = $pdo->prepare('SELECT option_type, option_name FROM employee_org_options WHERE id = ? FOR UPDATE');
        $q->execute([$id]);
        $existing = $q->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            throw new RuntimeException('Option not found.');
        }
        $type = (string)$existing['option_type'];
        $oldName = (string)$existing['option_name'];

        $dup = $pdo->prepare('SELECT id FROM employee_org_options WHERE option_type = ? AND option_name = ? AND id <> ?');
        $dup->execute([$type, $clean, $id]);
        if ($dup->fetchColumn()) {
            throw new RuntimeException('An option with that name already exists.');
        }

        $upd = $pdo->prepare('UPDATE employee_org_options SET option_name = ? WHERE id = ?');
        $upd->execute([$clean, $id]);

        if ($syncEmployees && $oldName !== $clean && in_array($type, employee_org_allowed_types(), true)) {
            $empUpd = $pdo->prepare("UPDATE employee_info SET `$type` = ? WHERE TRIM(`$type`) = ?");
            $empUpd->execute([$clean, $oldName]);
        }

        if ($ownsTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownsTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return employee_org_list($pdo);
}

function employee_org_delete(PDO $pdo, int $id): array
{
    employee_org_ensure_schema($pdo);
    if ($id <= 0) {
        throw new InvalidArgumentException('Invalid option ID.');
    }
    $stmt = $pdo->prepare('DELETE FROM employee_org_options WHERE id = ?');
    $stmt->execute([$id]);
    return employee_org_list($pdo);
}

/**
 * Strictly validate an employee row's Designation, Department, and Section
 * against the master lists (exact case and spacing required).
 *
 * @return string[] List of validation error messages
 */
function employee_org_validate_row(PDO $pdo, array $row, ?array $masterSets = null): array
{
    if ($masterSets === null) {
        $listed = employee_org_list($pdo);
        $masterSets = [
            'designation' => array_flip(array_column($listed['designation'], 'name')),
            'department' => array_flip(array_column($listed['department'], 'name')),
            'section' => array_flip(array_column($listed['section'], 'name')),
        ];
    }

    $errors = [];
    $checks = [
        'designation' => 'Designation',
        'department' => 'Department',
        'section' => 'Section',
    ];
    foreach ($checks as $key => $label) {
        $val = isset($row[$key]) ? trim((string)$row[$key]) : '';
        if ($val === '') {
            continue;
        }
        if (!isset($masterSets[$key][$val])) {
            $errors[] = "$label \"$val\" does not match the master $label list.";
        }
    }
    return $errors;
}
