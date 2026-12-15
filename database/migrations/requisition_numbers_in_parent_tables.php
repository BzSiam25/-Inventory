<?php
if (PHP_SAPI !== 'cli') exit;

require_once __DIR__ . '/../../requisition_number_helper.php';

$schema = $argv[1] ?? '';
if (!preg_match('/^[a-zA-Z0-9_]+$/D', $schema)) {
    fwrite(STDERR, "Usage: php requisition_numbers_in_parent_tables.php DATABASE\n");
    exit(1);
}
$config = require __DIR__ . '/../../config/database.php';
try {
    $db = new PDO("mysql:host={$config['host']};port={$config['port']};dbname=$schema;charset=utf8mb4",
        $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec(file_get_contents(__DIR__ . '/migration_service_requisitions.sql'));
    $tables = requisition_number_tables();
    foreach ($tables as $table) {
        if (!$db->query("SHOW COLUMNS FROM $table LIKE 'archived_at'")->fetchColumn()) {
            $db->exec("ALTER TABLE $table ADD COLUMN archived_at TIMESTAMP NULL DEFAULT NULL");
        }
        $unique = $db->prepare("SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME=? AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MAX(COLUMN_NAME)='requisition_id'");
        $unique->execute([$table]);
        if (!$unique->fetchColumn()) $db->exec("ALTER TABLE $table ADD UNIQUE KEY uq_yearly_requisition_id (requisition_id)");
    }

    $legacy = $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='requisition_number_sequences'")->fetchColumn();
    $preserved = 0;
    if ($legacy) {
        $db->exec('LOCK TABLES ' . implode(' WRITE, ', $tables) . ' WRITE, requisition_number_sequences WRITE');
        try {
            $counters = $db->query('SELECT company_code,request_type,request_year,last_number FROM requisition_number_sequences')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($counters as $counter) {
                $company = $counter['company_code'];
                $type = $counter['request_type'];
                $year = (int)$counter['request_year'];
                $last = (int)$counter['last_number'];
                if ($last === 0 || last_requisition_number($db, $company, $type, $year) >= $last) continue;

                // Reserve the previous counter even when its most recent requisition was physically deleted.
                $number = format_requisition_number($company, $type, $year, $last);
                $date = "$year-01-01";
                $table = $tables[$type];
                if ($type === 'Service') {
                    $db->prepare("INSERT INTO service_requisitions
                        (requisition_id,company_code,req_date,emp_status,requested_by,required_type,submission_token,items_json,receipts_json,archived_at)
                        VALUES (?,?,?,'Old','','Hardware',?,'[]','[]',CURRENT_TIMESTAMP)")
                        ->execute([$number, $company, $date, hash('sha256', 'reserved-number:' . $number)]);
                } else {
                    $db->prepare("INSERT INTO $table (requisition_id,company_name,req_date,archived_at)
                        VALUES (?,?,?,CURRENT_TIMESTAMP)")->execute([$number, $company, $date]);
                }
                if (last_requisition_number($db, $company, $type, $year) < $last) throw new RuntimeException('Could not verify a reserved number.');
                ++$preserved;
            }
            $db->exec('DROP TABLE requisition_number_sequences');
        } finally {
            $db->exec('UNLOCK TABLES');
        }
    }
    echo "Numbering schema ready. Reserved $preserved previous counter values.\n";
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof PDOException ? 'Database error ' . $error->getCode() : $error->getMessage()) . PHP_EOL);
    exit(1);
}
