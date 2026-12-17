<?php
if (PHP_SAPI !== 'cli') exit;

$schema = $argv[1] ?? '';
$mode = $argv[2] ?? '';
if (!preg_match('/^[a-zA-Z0-9_]+$/D', $schema) || !in_array($mode, ['--copy', '--retire'], true)) {
    fwrite(STDERR, "Usage: php stock_catalog_in_branch_stocks.php DATABASE --copy|--retire\n");
    exit(1);
}

$config = require __DIR__ . '/../../config/database.php';
try {
    $db = new PDO("mysql:host={$config['host']};port={$config['port']};dbname=$schema;charset=utf8mb4",
        $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $columns = static fn(string $table): array => $db->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
    $hasLegacy = (bool)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products' AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
    $branchColumns = $columns('branch_stocks');
    if (!in_array('catalog_key', $branchColumns, true)) {
        if ($db->query("SELECT COUNT(*) FROM branch_stocks WHERE TRIM(company_name) = ''")->fetchColumn()) {
            throw new RuntimeException('Some existing branch balances have no company. Resolve them before migrating.');
        }
        $db->exec("ALTER TABLE branch_stocks ENGINE=InnoDB, MODIFY product_id INT NULL,
            ADD catalog_key VARCHAR(50) NULL, ADD catalog_identity CHAR(64) NULL,
            ADD catalog_name VARCHAR(150) NULL, ADD catalog_category VARCHAR(100) NULL, ADD catalog_category_id INT NULL,
            ADD catalog_tracking VARCHAR(50) NULL, ADD catalog_unit_price DECIMAL(12,2) NULL,
            ADD UNIQUE KEY uq_stock_catalog_key(catalog_key), ADD UNIQUE KEY uq_stock_catalog_identity(catalog_identity)");
    }
    $snapshotSql = "JSON_OBJECT('key', c.catalog_key, 'name', c.catalog_name, 'category', c.catalog_category,
        'category_id', c.catalog_category_id, 'tracking', c.catalog_tracking)";
    foreach (['stock_in', 'stock_out'] as $table) {
        if (!in_array('catalog_snapshot', $columns($table), true)) {
            $db->exec("ALTER TABLE $table ENGINE=InnoDB, ADD catalog_snapshot JSON NULL");
        }
    }
    if ($hasLegacy) {
        $missing = (int)$db->query("SELECT COUNT(*) FROM (
            SELECT product_id FROM stock_in UNION SELECT product_id FROM stock_out
            UNION SELECT product_id FROM branch_stocks WHERE company_name <> ''
        ) refs LEFT JOIN products p ON p.id=refs.product_id WHERE refs.product_id IS NOT NULL AND p.id IS NULL")->fetchColumn();
        if ($missing) throw new RuntimeException('Some stock rows reference missing products. Legacy storage was retained.');
        $unbalanced = $db->query("SELECT COUNT(*) FROM products p WHERE NOT (p.current_stock <=>
            COALESCE((SELECT SUM(b.current_stock) FROM branch_stocks b WHERE b.product_id=p.id AND b.company_name<>''),0))")->fetchColumn();
        if ($unbalanced) throw new RuntimeException('Product totals disagree with branch balances. Reconcile them before retiring the legacy table.');

        $lastId = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM products')->fetchColumn();
        $db->exec('ALTER TABLE branch_stocks AUTO_INCREMENT=' . ($lastId + 1));
        $db->beginTransaction();
        try {
            $db->exec("INSERT INTO branch_stocks (product_id,company_name,current_stock,created_at,catalog_key,catalog_name,
                catalog_category,catalog_category_id,catalog_tracking,catalog_unit_price)
                SELECT p.id,'',0,p.created_at,CONCAT('legacy:',p.id),p.product_name,p.category,
                    (SELECT MIN(c.id) FROM categories c WHERE LOWER(c.name)=LOWER(p.category)
                    OR LOWER(REPLACE(c.slug,'-','_'))=LOWER(REPLACE(REPLACE(p.category,' ','_'),'-','_'))),p.tracking_type,p.unit_price
                FROM products p ON DUPLICATE KEY UPDATE product_id=VALUES(product_id)");
            foreach (['stock_in', 'stock_out'] as $table) {
                $db->exec("UPDATE $table s JOIN branch_stocks c ON c.product_id=s.product_id AND c.company_name=''
                    SET s.catalog_snapshot=$snapshotSql WHERE s.catalog_snapshot IS NULL");
                if ($db->query("SELECT COUNT(*) FROM $table WHERE product_id IS NOT NULL AND catalog_snapshot IS NULL")->fetchColumn()) {
                    throw new RuntimeException('Stock snapshot verification failed. Legacy storage was retained.');
                }
            }
            $mismatch = $db->query("SELECT COUNT(*) FROM products p LEFT JOIN branch_stocks c ON c.product_id=p.id AND c.company_name=''
                WHERE c.id IS NULL OR NOT (BINARY p.product_name <=> BINARY c.catalog_name)
                  OR NOT (BINARY p.category <=> BINARY c.catalog_category) OR NOT (BINARY p.tracking_type <=> BINARY c.catalog_tracking)
                  OR NOT (p.unit_price <=> c.catalog_unit_price) OR NOT (p.created_at <=> c.created_at)")->fetchColumn();
            if ($mismatch) throw new RuntimeException('Catalog verification failed. Legacy storage was retained.');
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    $db->exec("CREATE OR REPLACE VIEW stock_catalog AS SELECT c.product_id AS id, c.catalog_key AS product_key,
        c.catalog_name AS product_name, c.catalog_category AS category, c.catalog_category_id AS category_id,
        c.catalog_tracking AS tracking_type, c.catalog_unit_price AS unit_price, c.created_at,
        COALESCE((SELECT SUM(b.current_stock) FROM branch_stocks b WHERE b.product_id=c.product_id AND b.company_name<>''),0) AS current_stock
        FROM branch_stocks c WHERE c.company_name='' AND c.catalog_key IS NOT NULL");
    foreach (['stock_in', 'stock_out'] as $table) {
        $db->exec("CREATE TRIGGER IF NOT EXISTS catalog_snapshot_$table BEFORE INSERT ON $table FOR EACH ROW
            SET NEW.catalog_snapshot = COALESCE(NEW.catalog_snapshot,
                (SELECT $snapshotSql FROM branch_stocks c WHERE c.product_id=NEW.product_id AND c.company_name=''))");
    }
    if ($hasLegacy && $mode === '--retire') {
        $db->exec('LOCK TABLES products WRITE, products AS p READ, branch_stocks AS c READ, branch_stocks AS b READ, stock_in READ, stock_out READ');
        try {
            $changed = $db->query("SELECT COUNT(*) FROM products p LEFT JOIN branch_stocks c
                ON c.company_name='' AND c.product_id=p.id
                WHERE c.id IS NULL OR NOT (BINARY p.product_name <=> BINARY c.catalog_name)
                OR NOT (BINARY p.category <=> BINARY c.catalog_category) OR NOT (BINARY p.tracking_type <=> BINARY c.catalog_tracking)
                OR NOT (p.unit_price <=> c.catalog_unit_price) OR NOT (p.created_at <=> c.created_at)
                OR NOT (p.current_stock <=> COALESCE((SELECT SUM(b.current_stock) FROM branch_stocks b
                    WHERE b.product_id=p.id AND b.company_name<>''),0))")->fetchColumn();
            foreach (['stock_in', 'stock_out'] as $table) {
                $changed += (int)$db->query("SELECT COUNT(*) FROM $table WHERE product_id IS NOT NULL AND catalog_snapshot IS NULL")->fetchColumn();
            }
            if ($changed) throw new RuntimeException('Stock changed during migration. Legacy storage was retained.');
            $db->exec('DROP TABLE products');
        } finally {
            $db->exec('UNLOCK TABLES');
        }
    }
    echo "Stock catalog and historical snapshots verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof PDOException ? 'Database error ' . $error->getCode() : $error->getMessage()) . PHP_EOL);
    exit(1);
}
