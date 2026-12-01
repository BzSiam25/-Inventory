<?php
/**
 * Requisition schema integrity – Phase 2 (remove duplicated data)
 *
 *   php tools/maintenance/requisition_integrity_phase2.php                          # dry run
 *   php tools/maintenance/requisition_integrity_phase2.php --apply                  # backfill + generated columns
 *   php tools/maintenance/requisition_integrity_phase2.php --apply --drop-header-columns
 *
 * Run Phase 1 first. Recommended order: --apply, check the requisition pages, then
 * --apply --drop-header-columns.
 *
 * What it does:
 *   1. Archives the values it will replace or drop to database/backups/requisition-phase2-*.json
 *   2. Copies legacy single-item / single-beneficiary requisitions (data only on the header)
 *      into requisition_items / requisition_beneficiaries
 *   3. Fills requested_qty from the old quantity column where it was never set
 *   4. Fills allocation_department / allocation_section for department and hybrid requisitions
 *   5. requisition_items.quantity -> generated from requested_qty (VIRTUAL)
 *      requisition_items.due_qty  -> generated GREATEST(0, requested_qty - received_qty) (STORED)
 *   6. With --drop-header-columns: drops the duplicated summary columns from product_requisition
 *
 * Safe to run more than once.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$config = require $root . '/config/database.php';
$apply = in_array('--apply', $argv, true);
$dropHeader = in_array('--drop-header-columns', $argv, true);

$pdo = new PDO(
    'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $config['database'] . ';charset=utf8mb4',
    $config['username'], $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

function out(string $line = ''): void { echo $line, PHP_EOL; }
function columns(PDO $pdo, string $table): array {
    $s = $pdo->prepare('SELECT column_name, column_type, extra FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? ORDER BY ordinal_position');
    $s->execute([$table]);
    $result = [];
    foreach ($s->fetchAll() as $r) $result[$r['column_name']] = $r;
    return $result;
}
function is_generated(array $cols, string $name): bool {
    return isset($cols[$name]) && stripos($cols[$name]['extra'], 'GENERATED') !== false;
}

const HEADER_SUMMARY_COLUMNS = [
    'beneficiary_name', 'beneficiary_emp_id', 'beneficiary_designation', 'beneficiary_dept', 'beneficiary_section',
    'item_name', 'specification', 'quantity', 'required_for', 'purpose_reason', 'product_status', 'serial_no',
];

out('== Requisition integrity – Phase 2 ' . ($apply ? '(APPLY)' : '(dry run)') . ' ==');
out('Database: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . ' on ' . $pdo->query('SELECT VERSION()')->fetchColumn());
out();

// --------------------------------------------------------------------------
// Pre-flight
// --------------------------------------------------------------------------
$phase1 = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.key_column_usage WHERE table_schema=DATABASE()
    AND table_name='requisition_items' AND column_name='requisition_id' AND referenced_table_name='product_requisition'")->fetchColumn();
if (!$phase1) {
    fwrite(STDERR, 'Phase 1 has not been applied (no foreign key on requisition_items). Run tools/maintenance/requisition_integrity_phase1.php --apply first.' . PHP_EOL);
    exit(1);
}

$header = columns($pdo, 'product_requisition');
$items = columns($pdo, 'requisition_items');
$presentSummary = array_values(array_filter(HEADER_SUMMARY_COLUMNS, fn($c) => isset($header[$c])));
$hasLegacyHeader = isset($header['item_name']);
$hasAllocation = isset($header['allocation_department']);

$legacyItems = $hasLegacyHeader ? $pdo->query("SELECT pr.* FROM product_requisition pr
    WHERE pr.item_name IS NOT NULL AND TRIM(pr.item_name) <> ''
      AND NOT EXISTS (SELECT 1 FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id)")->fetchAll() : [];
$legacyBeneficiaries = isset($header['beneficiary_emp_id']) ? $pdo->query("SELECT pr.* FROM product_requisition pr
    WHERE pr.beneficiary_emp_id IS NOT NULL AND TRIM(pr.beneficiary_emp_id) <> ''
      AND NOT EXISTS (SELECT 1 FROM requisition_beneficiaries rb WHERE rb.requisition_id = pr.requisition_id)")->fetchAll() : [];
$zeroRequested = isset($items['quantity']) && !is_generated($items, 'quantity')
    ? $pdo->query("SELECT id, requisition_id, quantity, requested_qty FROM requisition_items
        WHERE (requested_qty IS NULL OR requested_qty <= 0) AND CAST(quantity AS SIGNED) > 0")->fetchAll() : [];
$allocationRows = $pdo->query("SELECT * FROM product_requisition WHERE requisition_mode IN ('department','hybrid')"
    . ($hasAllocation ? " AND (allocation_department IS NULL OR allocation_department = '')" : ''))->fetchAll();

out('Data to move:');
out(sprintf('  %-55s %d', 'legacy requisitions with items only on the header', count($legacyItems)));
out(sprintf('  %-55s %d', 'legacy requisitions with beneficiaries only on header', count($legacyBeneficiaries)));
out(sprintf('  %-55s %d', 'items whose requested_qty was never set', count($zeroRequested)));
out(sprintf('  %-55s %d', 'department / hybrid requisitions without allocation', count($allocationRows)));
out();
out('Schema changes:');
$planned = 0;
if (!$hasAllocation) { out('  product_requisition: add allocation_department, allocation_section, allocation_extra_targets'); $planned++; }
if (!is_generated($items, 'quantity')) { out('  requisition_items.quantity -> generated from requested_qty'); $planned++; }
if (!is_generated($items, 'due_qty')) { out('  requisition_items.due_qty -> generated from requested_qty - received_qty'); $planned++; }
if ($presentSummary) {
    out('  product_requisition summary columns still present: ' . implode(', ', $presentSummary)
        . ($dropHeader ? ' -> will be dropped' : ' (kept; add --drop-header-columns to drop)'));
    if ($dropHeader) $planned++;
}
if (!$planned) out('  none – schema is already up to date');
out();

if (!$apply) { out('Dry run only. Take a full mysqldump, then re-run with --apply.'); exit(0); }

// --------------------------------------------------------------------------
// 1. Archive everything that is about to be replaced or dropped
// --------------------------------------------------------------------------
$archive = ['database' => $config['database'], 'created_at' => date(DATE_ATOM)];
if ($presentSummary) {
    $archive['product_requisition_summary_columns'] = $pdo->query('SELECT requisition_id, '
        . implode(', ', array_map(fn($c) => "`$c`", $presentSummary)) . ' FROM product_requisition')->fetchAll();
}
$itemArchiveCols = array_values(array_filter(['quantity', 'due_qty'], fn($c) => isset($items[$c]) && !is_generated($items, $c)));
if ($itemArchiveCols) {
    $archive['requisition_items_columns'] = $pdo->query('SELECT id, requisition_id, requested_qty, received_qty, '
        . implode(', ', $itemArchiveCols) . ' FROM requisition_items')->fetchAll();
}
$dir = $root . '/database/backups';
if (!is_dir($dir)) mkdir($dir, 0700, true);
$file = $dir . '/requisition-phase2-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json';
if (file_put_contents($file, json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
    fwrite(STDERR, 'Could not write the archive; nothing was changed.' . PHP_EOL);
    exit(1);
}
out('Original values archived to ' . substr($file, strlen($root) + 1));

$step = function (string $label, string $sql) use ($pdo) {
    try { $pdo->exec($sql); out("  OK   $label"); }
    catch (Throwable $e) { fwrite(STDERR, "  FAIL $label: " . $e->getMessage() . PHP_EOL . 'Fix the cause and run the tool again; finished steps are skipped.' . PHP_EOL); exit(1); }
};

if (!$hasAllocation) {
    $step('add allocation columns', 'ALTER TABLE product_requisition
        ADD COLUMN allocation_department VARCHAR(255) NULL DEFAULT NULL,
        ADD COLUMN allocation_section VARCHAR(150) NULL DEFAULT NULL,
        ADD COLUMN allocation_extra_targets TEXT NULL DEFAULT NULL');
}

// --------------------------------------------------------------------------
// 2. Data backfill (one transaction)
// --------------------------------------------------------------------------
$unresolvedAllocation = [];
$pdo->beginTransaction();
try {
    $insItem = $pdo->prepare('INSERT INTO requisition_items (requisition_id, item_name, specification, required_for, purpose_reason,
        product_status, serial_no, company_name, requested_qty, received_qty, receiving_status) VALUES (?,?,?,?,?,?,?,?,?,0,?)');
    foreach ($legacyItems as $r) {
        $qty = max(1, (int) $r['quantity']);
        $insItem->execute([$r['requisition_id'], trim($r['item_name']), $r['specification'] ?? '', $r['required_for'] ?? '',
            $r['purpose_reason'] ?? '', $r['product_status'] ?? '', $r['serial_no'] ?? '', $r['company_name'], $qty,
            $r['receiving_status'] === 'Completed' ? 'Completed' : 'Pending']);
    }

    $insBen = $pdo->prepare('INSERT IGNORE INTO requisition_beneficiaries (requisition_id, employee_status, employee_join_date,
        beneficiary_emp_id, beneficiary_name, beneficiary_designation, beneficiary_dept, beneficiary_section) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($legacyBeneficiaries as $r) {
        // Older rows can hold several people joined with ", ". Split only when every field lines up.
        $split = fn($v) => array_map('trim', explode(',', (string) $v));
        $ids = $split($r['beneficiary_emp_id']);
        $names = $split($r['beneficiary_name']);
        $people = count($ids) > 1 && count($names) === count($ids)
            ? array_map(fn($i) => [$ids[$i], $names[$i], '', '', ''], array_keys($ids))
            : [[trim($r['beneficiary_emp_id']), trim((string) $r['beneficiary_name']), $r['beneficiary_designation'] ?? '', $r['beneficiary_dept'] ?? '', $r['beneficiary_section'] ?? '']];
        foreach ($people as [$id, $name, $designation, $dept, $section]) {
            $insBen->execute([$r['requisition_id'], $r['emp_status'] ?: 'Existing', $r['emp_join_date'] ?: null,
                $id, $name !== '' ? $name : $id, $designation, $dept, $section]);
        }
    }

    if ($zeroRequested) {
        $up = $pdo->prepare('UPDATE requisition_items SET requested_qty = ? WHERE id = ?');
        foreach ($zeroRequested as $r) $up->execute([(int) $r['quantity'], $r['id']]);
    }

    $upAlloc = $pdo->prepare('UPDATE product_requisition SET allocation_department = ?, allocation_section = ? WHERE id = ?');
    $deptRow = $pdo->prepare("SELECT beneficiary_dept, beneficiary_section FROM requisition_beneficiaries
        WHERE requisition_id = ? AND UPPER(beneficiary_emp_id) IN ('DEPT','SHARED') ORDER BY id LIMIT 1");
    foreach ($allocationRows as $r) {
        $department = null; $section = null;
        $deptRow->execute([$r['requisition_id']]);
        if ($d = $deptRow->fetch()) { $department = $d['beneficiary_dept']; $section = $d['beneficiary_section']; }
        if (!$department && $r['requisition_mode'] === 'department' && !empty($r['beneficiary_dept'])) {
            $department = trim(explode(',', $r['beneficiary_dept'])[0]);
            $section = $r['beneficiary_section'] ?? null;
        }
        // Hybrid headers were saved as "Alice, Bob & <Department> (Shared)" until an edit overwrote them.
        if (!$department && !empty($r['beneficiary_name']) && preg_match('/&\s*(.+?)\s*\(Shared\)\s*$/', $r['beneficiary_name'], $m)) {
            $department = trim($m[1]);
        }
        if ($department) $upAlloc->execute([$department, $section ?: null, $r['id']]);
        else $unresolvedAllocation[] = $r['requisition_id'];
    }
    $pdo->commit();
    out(sprintf('  OK   moved %d legacy item row(s), %d legacy beneficiary row(s), fixed %d requested_qty, set %d allocation(s)',
        count($legacyItems), count($legacyBeneficiaries), count($zeroRequested), count($allocationRows) - count($unresolvedAllocation)));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Backfill failed and was rolled back: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

// --------------------------------------------------------------------------
// 3. Generated columns and header column drop (DDL)
// --------------------------------------------------------------------------
$items = columns($pdo, 'requisition_items');
$alter = [];
if (!is_generated($items, 'quantity')) {
    if (isset($items['quantity'])) $alter[] = 'DROP COLUMN quantity';
    $alter[] = 'ADD COLUMN quantity INT AS (requested_qty) VIRTUAL AFTER specification';
}
if (!is_generated($items, 'due_qty')) {
    if (isset($items['due_qty'])) $alter[] = 'DROP COLUMN due_qty';
    $alter[] = 'ADD COLUMN due_qty INT AS (GREATEST(0, requested_qty - received_qty)) STORED AFTER received_qty';
}
if ($alter) $step('requisition_items quantity / due_qty -> generated', 'ALTER TABLE requisition_items ' . implode(', ', $alter));

if ($dropHeader && $presentSummary) {
    $step('drop product_requisition summary columns', 'ALTER TABLE product_requisition '
        . implode(', ', array_map(fn($c) => "DROP COLUMN `$c`", $presentSummary)));
}

out();
if ($unresolvedAllocation) {
    out('Department name could not be recovered for ' . count($unresolvedAllocation) . ' hybrid requisition(s) (an earlier edit had overwritten it):');
    out('  ' . implode(', ', $unresolvedAllocation));
    out('  Their prints fall back to the beneficiaries\' department. Set allocation_department by hand if needed.');
    out();
}
out('Phase 2 complete.' . ($presentSummary && !$dropHeader ? ' Check the requisition pages, then run again with --apply --drop-header-columns.' : ''));
