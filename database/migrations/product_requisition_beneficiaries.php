<?php

/** Back up the schema and pause legacy requisition writers before running this migration. */
function migrate_product_requisition_beneficiaries(PDO $db, bool $retire): int
{
    $exists = $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'requisition_beneficiaries'")->fetchColumn();
    $column = $db->query("SHOW COLUMNS FROM product_requisition LIKE 'beneficiaries_json'")->fetchColumn();
    if (!$column) $db->exec('ALTER TABLE product_requisition ADD COLUMN beneficiaries_json JSON NULL');
    if (!$exists) return 0;

    // The locks also prevent a late write to the child table between verification and retirement.
    $db->exec('LOCK TABLES product_requisition WRITE, requisition_beneficiaries WRITE');
    try {
        $legacy = $db->query('SELECT * FROM requisition_beneficiaries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $grouped = [];
        foreach ($legacy as $row) $grouped[$row['requisition_id']][] = $row;

        $find = $db->prepare('SELECT requisition_id, beneficiaries_json FROM product_requisition WHERE requisition_id = ?');
        $pending = [];
        foreach ($grouped as $requisition => $rows) {
            $find->execute([(string)$requisition]);
            $parent = $find->fetch(PDO::FETCH_ASSOC);
            if (!$parent || $parent['requisition_id'] !== (string)$requisition) {
                throw new RuntimeException('Unmatched beneficiary rows. The legacy table was retained.');
            }
            if ($parent['beneficiaries_json'] !== null) {
                if (!product_beneficiary_migration_matches($parent['beneficiaries_json'], $rows)) {
                    throw new RuntimeException('Beneficiary data differs between the parent and legacy table. The legacy table was retained.');
                }
                continue;
            }
            $pending[$requisition] = json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        $save = $db->prepare('UPDATE product_requisition SET beneficiaries_json = ? WHERE requisition_id = ?');
        foreach ($pending as $requisition => $json) $save->execute([$json, (string)$requisition]);
        foreach ($grouped as $requisition => $rows) {
            $find->execute([(string)$requisition]);
            if (!product_beneficiary_migration_matches($find->fetch(PDO::FETCH_ASSOC)['beneficiaries_json'], $rows)) {
                throw new RuntimeException('Saved beneficiary verification failed. The legacy table was retained.');
            }
        }
        if ($retire) $db->exec('DROP TABLE requisition_beneficiaries');
        return count($legacy);
    } finally {
        $db->exec('UNLOCK TABLES');
    }
}

function product_beneficiary_migration_matches(?string $json, array $rows): bool
{
    $stored = json_decode($json ?? 'null', true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($stored) || count($stored) !== count($rows)) return false;
    foreach ($rows as $i => $expected) {
        $actual = $stored[$i] ?? null;
        if (!is_array($actual)) return false;
        ksort($actual);
        ksort($expected);
        if ($actual !== $expected) return false;
    }
    return true;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $schema = $argv[1] ?? '';
    $mode = $argv[2] ?? '';
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $schema) || !in_array($mode, ['--copy', '--retire'], true)) {
        fwrite(STDERR, "Usage: php product_requisition_beneficiaries.php DATABASE --copy|--retire\n");
        exit(1);
    }
    $config = require __DIR__ . '/../../config/database.php';
    try {
        $db = new PDO("mysql:host={$config['host']};port={$config['port']};dbname=$schema;charset=utf8mb4",
            $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $views = $db->query("SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()
            AND VIEW_DEFINITION LIKE '%requisition_beneficiaries%'")->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff($views, ['view_product_requisition_summary']) && $mode === '--retire') {
            throw new RuntimeException('A custom view still uses the legacy beneficiary table. Update it before retiring the table.');
        }
        if (in_array('view_product_requisition_summary', $views, true)) {
            migrate_product_requisition_beneficiaries($db, false);
            $sql = file_get_contents(__DIR__ . '/../schema_requisition_normalized.sql');
            $view = strpos($sql, 'CREATE OR REPLACE VIEW `view_product_requisition_summary`');
            if ($view === false) throw new RuntimeException('The replacement reporting view definition is missing.');
            $db->exec(substr($sql, $view));
        }
        $count = migrate_product_requisition_beneficiaries($db, $mode === '--retire');
        echo "Verified $count legacy product beneficiary rows.\n";
    } catch (Throwable $error) {
        fwrite(STDERR, ($error instanceof PDOException ? 'Database error ' . $error->getCode() : $error->getMessage()) . PHP_EOL);
        exit(1);
    }
}
