<?php
/**
 * Requisition schema integrity – Phase 1
 *
 *   php tools/maintenance/requisition_integrity_phase1.php            # dry run (no changes)
 *   php tools/maintenance/requisition_integrity_phase1.php --apply    # archive orphans, fix schema, add FKs
 *
 * Optional flags (only with --apply):
 *   --delete-orphan-receiving   also archive + delete invoices / vendor receipts whose
 *                               product requisition no longer exists (left behind by the
 *                               old delete flow). Without it they block the migration.
 *   --drop-backup-tables        drop the scratch `*_backup_YYYYMMDD` copies of requisition
 *                               tables that were created inside the live database.
 *
 * What it does:
 *   1. products, branch_stocks, stock_out  -> InnoDB (receiving/stock-out transactions can roll back)
 *   2. requisition_invoices, requisition_invoice_items, requisition_vendor_receipts -> utf8mb4_unicode_ci
 *   3. requisition_id -> VARCHAR(100) utf8mb4_unicode_ci on every requisition table
 *   4. UNIQUE key on product_requisition.requisition_id
 *   5. Orphan rows are archived to database/backups/requisition-integrity-*.json, then removed
 *   6. Foreign keys between the product requisition tables
 *
 * Safe to run more than once: every step checks the current schema first.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$config = require $root . '/config/database.php';
$apply = in_array('--apply', $argv, true);
$deleteOrphanReceiving = in_array('--delete-orphan-receiving', $argv, true);
$dropBackupTables = in_array('--drop-backup-tables', $argv, true);

const COLLATION = 'utf8mb4_unicode_ci';

$pdo = new PDO(
    'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $config['database'] . ';charset=utf8mb4',
    $config['username'], $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec('SET NAMES utf8mb4 COLLATE ' . COLLATION);

function out(string $line = ''): void { echo $line, PHP_EOL; }
function q(string $name): string { return '`' . str_replace('`', '``', $name) . '`'; }

function table_info(PDO $pdo, string $table): ?array {
    $s = $pdo->prepare('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $s->execute([$table]);
    return $s->fetch() ?: null;
}
function column_info(PDO $pdo, string $table, string $column): ?array {
    $s = $pdo->prepare('SELECT column_type, collation_name, is_nullable FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
    $s->execute([$table, $column]);
    return $s->fetch() ?: null;
}
function has_unique_on(PDO $pdo, string $table, string $column): bool {
    $s = $pdo->prepare('SELECT index_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND non_unique=0
        GROUP BY index_name HAVING COUNT(*)=1 AND MAX(column_name)=?');
    $s->execute([$table, $column]);
    return (bool) $s->fetchColumn();
}
/** Existing FK on table.column -> parent.parentColumn, under any name (old setup scripts used other names). */
function existing_fk(PDO $pdo, string $table, string $column, string $parent, string $parentColumn): ?string {
    $s = $pdo->prepare('SELECT constraint_name FROM information_schema.key_column_usage
        WHERE table_schema=DATABASE() AND table_name=? AND column_name=? AND referenced_table_name=? AND referenced_column_name=?');
    $s->execute([$table, $column, $parent, $parentColumn]);
    return $s->fetchColumn() ?: null;
}

// --------------------------------------------------------------------------
// Definitions
// --------------------------------------------------------------------------
$engineTables = ['products', 'branch_stocks', 'stock_out'];
$collationTables = ['requisition_invoices', 'requisition_invoice_items', 'requisition_vendor_receipts'];
$idColumns = [
    ['product_requisition', 'requisition_id'],
    ['requisition_items', 'requisition_id'],
    ['requisition_beneficiaries', 'requisition_id'],
    ['requisition_invoices', 'requisition_id'],
    ['requisition_vendor_receipts', 'requisition_id'],
    ['email_requisition', 'requisition_id'],
    ['service_requisitions', 'requisition_id'],
];
// name, child table, child column, parent table, parent column, ON DELETE, ON UPDATE
$foreignKeys = [
    ['fk_req_items_requisition',       'requisition_items',           'requisition_id',      'product_requisition',  'requisition_id', 'CASCADE',  'CASCADE'],
    ['fk_req_beneficiaries_requisition','requisition_beneficiaries',  'requisition_id',      'product_requisition',  'requisition_id', 'CASCADE',  'CASCADE'],
    ['fk_req_invoices_requisition',    'requisition_invoices',        'requisition_id',      'product_requisition',  'requisition_id', 'RESTRICT', 'CASCADE'],
    ['fk_req_receipts_requisition',    'requisition_vendor_receipts', 'requisition_id',      'product_requisition',  'requisition_id', 'RESTRICT', 'CASCADE'],
    ['fk_req_receipts_item',           'requisition_vendor_receipts', 'requisition_item_id', 'requisition_items',    'id',             'RESTRICT', 'CASCADE'],
    ['fk_req_receipts_invoice',        'requisition_vendor_receipts', 'invoice_id',          'requisition_invoices', 'id',             'RESTRICT', 'CASCADE'],
    ['fk_req_invoice_items_invoice',   'requisition_invoice_items',   'invoice_id',          'requisition_invoices', 'id',             'CASCADE',  'CASCADE'],
    ['fk_req_invoice_items_item',      'requisition_invoice_items',   'requisition_item_id', 'requisition_items',    'id',             'RESTRICT', 'CASCADE'],
];

$required = ['product_requisition', 'requisition_items', 'requisition_beneficiaries', 'requisition_invoices',
             'requisition_invoice_items', 'requisition_vendor_receipts'];
foreach ($required as $table) {
    if (!table_info($pdo, $table)) {
        fwrite(STDERR, "Table `$table` does not exist. Open the requisition pages once (they create missing tables), then run again." . PHP_EOL);
        exit(1);
    }
}

// --------------------------------------------------------------------------
// 1. Pre-flight report
// --------------------------------------------------------------------------
out('== Requisition integrity – Phase 1 ' . ($apply ? '(APPLY)' : '(dry run)') . ' ==');
out('Database: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . ' on ' . $pdo->query('SELECT VERSION()')->fetchColumn());
out();

$blockers = [];

$dupes = $pdo->query('SELECT requisition_id, COUNT(*) n FROM product_requisition GROUP BY requisition_id HAVING n>1')->fetchAll();
if ($dupes) $blockers[] = 'Duplicate product_requisition.requisition_id values: ' . implode(', ', array_column($dupes, 'requisition_id'));

foreach ($idColumns as [$table, $column]) {
    if (!table_info($pdo, $table)) continue;
    $long = (int) $pdo->query('SELECT COUNT(*) FROM ' . q($table) . ' WHERE CHAR_LENGTH(' . q($column) . ')>100')->fetchColumn();
    if ($long) $blockers[] = "$long row(s) in $table.$column are longer than 100 characters.";
}

// Orphan queries. Comparisons go through COLLATE so they work before the collation fix.
$C = 'COLLATE ' . COLLATION;
$orphanSql = [
    'items_without_requisition' => "SELECT c.* FROM requisition_items c WHERE NOT EXISTS
        (SELECT 1 FROM product_requisition p WHERE p.requisition_id $C = c.requisition_id $C)",
    'beneficiaries_without_requisition' => "SELECT c.* FROM requisition_beneficiaries c WHERE NOT EXISTS
        (SELECT 1 FROM product_requisition p WHERE p.requisition_id $C = c.requisition_id $C)",
    'invoice_items_without_invoice' => "SELECT c.* FROM requisition_invoice_items c WHERE NOT EXISTS
        (SELECT 1 FROM requisition_invoices i WHERE i.id = c.invoice_id)",
    'invoice_items_without_item' => "SELECT c.* FROM requisition_invoice_items c WHERE NOT EXISTS
        (SELECT 1 FROM requisition_items i WHERE i.id = c.requisition_item_id)",
    'receipts_with_missing_invoice' => "SELECT c.* FROM requisition_vendor_receipts c WHERE c.invoice_id IS NOT NULL AND NOT EXISTS
        (SELECT 1 FROM requisition_invoices i WHERE i.id = c.invoice_id)",
    'invoices_without_requisition' => "SELECT c.* FROM requisition_invoices c WHERE NOT EXISTS
        (SELECT 1 FROM product_requisition p WHERE p.requisition_id $C = c.requisition_id $C)",
    'receipts_without_requisition_or_item' => "SELECT c.* FROM requisition_vendor_receipts c WHERE NOT EXISTS
        (SELECT 1 FROM product_requisition p WHERE p.requisition_id $C = c.requisition_id $C)
        OR NOT EXISTS (SELECT 1 FROM requisition_items i WHERE i.id = c.requisition_item_id)",
];
$orphans = [];
foreach ($orphanSql as $key => $sql) $orphans[$key] = $pdo->query($sql)->fetchAll();

// An orphan item can only be removed when nothing still points at it.
$itemIdsReferenced = array_map('intval', array_merge(
    $pdo->query('SELECT requisition_item_id FROM requisition_vendor_receipts')->fetchAll(PDO::FETCH_COLUMN),
    $pdo->query('SELECT requisition_item_id FROM requisition_invoice_items')->fetchAll(PDO::FETCH_COLUMN)
));

out('Orphan rows found:');
foreach ($orphans as $key => $rows) out(sprintf('  %-40s %d', $key, count($rows)));
out();

$receivingOrphans = count($orphans['invoices_without_requisition']) + count($orphans['receipts_without_requisition_or_item']);
if ($receivingOrphans && !$deleteOrphanReceiving) {
    $blockers[] = "$receivingOrphans invoice/vendor-receipt row(s) belong to requisitions or items that no longer exist. "
        . 'Review them in the dry-run output, then re-run with --apply --delete-orphan-receiving to archive and remove them.';
    foreach ($orphans['invoices_without_requisition'] as $r) out("    invoice #{$r['id']} requisition={$r['requisition_id']} vendor={$r['vendor_name']} invoice_no={$r['invoice_no']}");
    foreach ($orphans['receipts_without_requisition_or_item'] as $r) out("    receipt #{$r['id']} requisition={$r['requisition_id']} item={$r['requisition_item_id']} qty={$r['quantity']} vendor={$r['vendor_name']}");
}

$backupTables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()
    AND table_type='BASE TABLE' AND table_name REGEXP '^(product_requisition|requisition_[a-z_]+|email_requisition|service_requisitions)_backup_[0-9]{8}$'")
    ->fetchAll(PDO::FETCH_COLUMN);
if ($backupTables) out('Scratch backup tables in the live database: ' . implode(', ', $backupTables) . ($dropBackupTables ? '' : ' (kept; use --drop-backup-tables to remove)'));

out('Schema changes needed:');
$planned = 0;
foreach ($engineTables as $t) if (($i = table_info($pdo, $t)) && strcasecmp($i['engine'], 'InnoDB') !== 0) { out("  $t: {$i['engine']} -> InnoDB"); $planned++; }
foreach ($collationTables as $t) if (($i = table_info($pdo, $t)) && $i['table_collation'] !== COLLATION) { out("  $t: {$i['table_collation']} -> " . COLLATION); $planned++; }
foreach ($idColumns as [$t, $c]) if (($i = column_info($pdo, $t, $c)) && ($i['column_type'] !== 'varchar(100)' || $i['collation_name'] !== COLLATION)) { out("  $t.$c: {$i['column_type']} {$i['collation_name']} -> varchar(100) " . COLLATION); $planned++; }
if (!has_unique_on($pdo, 'product_requisition', 'requisition_id')) { out('  product_requisition: add UNIQUE(requisition_id)'); $planned++; }
foreach ($foreignKeys as [$name, $t, $c, $p, $pc]) if (!existing_fk($pdo, $t, $c, $p, $pc)) { out("  add FK $name: $t.$c -> $p.$pc"); $planned++; }
if (!$planned) out('  none – schema is already up to date');
out();

if ($blockers) {
    out('BLOCKED – nothing was changed:');
    foreach ($blockers as $b) out('  - ' . $b);
    exit($apply ? 1 : 0);
}
if (!$apply) { out('Dry run only. Take a full mysqldump, then re-run with --apply.'); exit(0); }

// --------------------------------------------------------------------------
// 2. Archive and remove orphan rows (one transaction)
// --------------------------------------------------------------------------
$removeItems = array_values(array_filter($orphans['items_without_requisition'], fn($r) => !in_array((int) $r['id'], $itemIdsReferenced, true)));
$keptItems = count($orphans['items_without_requisition']) - count($removeItems);
if ($keptItems && !$deleteOrphanReceiving) {
    fwrite(STDERR, "$keptItems orphan item(s) still have invoices/receipts. Re-run with --delete-orphan-receiving." . PHP_EOL);
    exit(1);
}

$hasOrphans = array_sum(array_map('count', $orphans)) > 0;
if ($hasOrphans) {
    $dir = $root . '/database/backups';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $file = $dir . '/requisition-integrity-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json';
    $archive = ['database' => $config['database'], 'created_at' => date(DATE_ATOM), 'orphans' => $orphans];
    if (file_put_contents($file, json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
        fwrite(STDERR, 'Could not write the orphan archive; nothing was changed.' . PHP_EOL);
        exit(1);
    }
    out('Orphan rows archived to ' . substr($file, strlen($root) + 1));

    $pdo->beginTransaction();
    try {
        $ids = fn(array $rows, string $col = 'id') => array_map(fn($r) => $r[$col], $rows);
        $del = function (string $sql, array $params) use ($pdo) { if ($params) $pdo->prepare($sql)->execute($params); };
        $in = fn(array $v) => implode(',', array_fill(0, count($v), '?'));

        // receipts pointing at a deleted invoice keep their receiving history; only the link is cleared
        $v = $ids($orphans['receipts_with_missing_invoice']);
        $del('UPDATE requisition_vendor_receipts SET invoice_id=NULL WHERE id IN (' . $in($v) . ')', $v);

        foreach (array_merge($orphans['invoice_items_without_invoice'], $orphans['invoice_items_without_item']) as $r)
            $pdo->prepare('DELETE FROM requisition_invoice_items WHERE invoice_id=? AND requisition_item_id=?')->execute([$r['invoice_id'], $r['requisition_item_id']]);

        $v = $ids($orphans['beneficiaries_without_requisition']);
        $del('DELETE FROM requisition_beneficiaries WHERE id IN (' . $in($v) . ')', $v);

        if ($deleteOrphanReceiving) {
            $receiptIds = $ids($orphans['receipts_without_requisition_or_item']);
            // stock rows stay; only their link to the removed receipt is cleared (archived above)
            $del('UPDATE stock_in SET vendor_receipt_id=NULL WHERE vendor_receipt_id IN (' . $in($receiptIds) . ')', $receiptIds);
            $del('DELETE FROM requisition_vendor_receipts WHERE id IN (' . $in($receiptIds) . ')', $receiptIds);
            $invoiceIds = $ids($orphans['invoices_without_requisition']);
            $del('UPDATE requisition_vendor_receipts SET invoice_id=NULL WHERE invoice_id IN (' . $in($invoiceIds) . ')', $invoiceIds);
            $del('DELETE FROM requisition_invoice_items WHERE invoice_id IN (' . $in($invoiceIds) . ')', $invoiceIds);
            $del('DELETE FROM requisition_invoices WHERE id IN (' . $in($invoiceIds) . ')', $invoiceIds);
            $itemIds = $ids($orphans['items_without_requisition']);
            $del('DELETE FROM requisition_invoice_items WHERE requisition_item_id IN (' . $in($itemIds) . ')', $itemIds);
            $del('DELETE FROM requisition_vendor_receipts WHERE requisition_item_id IN (' . $in($itemIds) . ')', $itemIds);
            $del('DELETE FROM requisition_items WHERE id IN (' . $in($itemIds) . ')', $itemIds);
        } else {
            $v = $ids($removeItems);
            $del('DELETE FROM requisition_items WHERE id IN (' . $in($v) . ')', $v);
        }
        $pdo->commit();
        out('Orphan rows removed.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fwrite(STDERR, 'Orphan cleanup failed and was rolled back: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

// --------------------------------------------------------------------------
// 3. Schema changes (DDL auto-commits; each step is idempotent)
// --------------------------------------------------------------------------
$step = function (string $label, string $sql) use ($pdo) {
    try { $pdo->exec($sql); out("  OK   $label"); }
    catch (Throwable $e) { fwrite(STDERR, "  FAIL $label: " . $e->getMessage() . PHP_EOL . 'Fix the cause and run the tool again; finished steps are skipped.' . PHP_EOL); exit(1); }
};
out('Applying schema changes:');

foreach ($engineTables as $t)
    if (($i = table_info($pdo, $t)) && strcasecmp($i['engine'], 'InnoDB') !== 0)
        $step("$t -> InnoDB", 'ALTER TABLE ' . q($t) . ' ENGINE=InnoDB');

foreach ($collationTables as $t)
    if (($i = table_info($pdo, $t)) && $i['table_collation'] !== COLLATION)
        $step("$t -> " . COLLATION, 'ALTER TABLE ' . q($t) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE ' . COLLATION);

foreach ($idColumns as [$t, $c]) {
    $i = column_info($pdo, $t, $c);
    if ($i && ($i['column_type'] !== 'varchar(100)' || $i['collation_name'] !== COLLATION))
        $step("$t.$c -> varchar(100)", 'ALTER TABLE ' . q($t) . ' MODIFY ' . q($c) . ' VARCHAR(100) CHARACTER SET utf8mb4 COLLATE ' . COLLATION . ' NOT NULL');
}

if (!has_unique_on($pdo, 'product_requisition', 'requisition_id'))
    $step('product_requisition UNIQUE(requisition_id)', 'ALTER TABLE product_requisition ADD UNIQUE KEY uq_yearly_requisition_id (requisition_id)');

foreach ($foreignKeys as [$name, $t, $c, $p, $pc, $onDelete, $onUpdate]) {
    if ($existing = existing_fk($pdo, $t, $c, $p, $pc)) { out("  skip $name (already present as $existing)"); continue; }
    $step("FK $name", 'ALTER TABLE ' . q($t) . ' ADD CONSTRAINT ' . q($name) . ' FOREIGN KEY (' . q($c) . ') REFERENCES '
        . q($p) . ' (' . q($pc) . ") ON DELETE $onDelete ON UPDATE $onUpdate");
}

if ($dropBackupTables) foreach ($backupTables as $t) $step("drop scratch table $t", 'DROP TABLE ' . q($t));

out();
out('Phase 1 complete.');
