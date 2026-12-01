<?php
/**
 * Requisition schema integrity – Phase 3 (allocation table, employee links)
 *
 *   php tools/maintenance/requisition_integrity_phase3.php                          # dry run
 *   php tools/maintenance/requisition_integrity_phase3.php --apply                  # table, backfill, links, FKs
 *   php tools/maintenance/requisition_integrity_phase3.php --apply --drop-header-columns
 *
 * Run Phase 1 first. If Phase 2 has not dropped the header beneficiary columns yet, this tool
 * can still recover hybrid departments from them, so running it before Phase 2's drop is fine.
 *
 * What it does:
 *   1. Creates requisition_allocations (one row per shared-asset target) and copies each
 *      requisition's allocation from the old header columns
 *   2. Adds requisition_beneficiaries.employee_ref and fills it, and requisition_allocations.custodian_ref,
 *      where the typed employee ID exists in employee_info
 *   3. Foreign keys from both to employee_info (ON DELETE SET NULL, ON UPDATE CASCADE)
 *   4. With --drop-header-columns: archives and drops location_room, allocation_scope, custodian_*,
 *      allocation_department / _section / _extra_targets from product_requisition
 *
 * Safe to run more than once.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$config = require $root . '/config/database.php';
require_once $root . '/requisition_allocations_helper.php';
$apply = in_array('--apply', $argv, true);
$dropHeader = in_array('--drop-header-columns', $argv, true);

$pdo = new PDO(
    'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $config['database'] . ';charset=utf8mb4',
    $config['username'], $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

function out(string $line = ''): void { echo $line, PHP_EOL; }
function table_exists(PDO $pdo, string $t): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $s->execute([$t]); return (bool) $s->fetchColumn();
}
function column_exists(PDO $pdo, string $t, string $c): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
    $s->execute([$t, $c]); return (bool) $s->fetchColumn();
}
function fk_exists(PDO $pdo, string $t, string $c, string $parent): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name=? AND column_name=? AND referenced_table_name=?');
    $s->execute([$t, $c, $parent]); return (bool) $s->fetchColumn();
}

const HEADER_ALLOCATION_COLUMNS = ['location_room', 'allocation_scope', 'custodian_emp_id', 'custodian_name', 'custodian_designation',
    'allocation_department', 'allocation_section', 'allocation_extra_targets'];
$foreignKeys = [
    ['fk_req_beneficiaries_employee', 'requisition_beneficiaries', 'employee_ref'],
    ['fk_req_allocations_custodian', 'requisition_allocations', 'custodian_ref'],
];

out('== Requisition integrity – Phase 3 ' . ($apply ? '(APPLY)' : '(dry run)') . ' ==');
out('Database: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . ' on ' . $pdo->query('SELECT VERSION()')->fetchColumn());
out();

$phase1 = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.key_column_usage WHERE table_schema=DATABASE()
    AND table_name='requisition_items' AND column_name='requisition_id' AND referenced_table_name='product_requisition'")->fetchColumn();
if (!$phase1) {
    fwrite(STDERR, 'Phase 1 has not been applied. Run tools/maintenance/requisition_integrity_phase1.php --apply first.' . PHP_EOL);
    exit(1);
}
if (!table_exists($pdo, 'employee_info') || strcasecmp((string) $pdo->query("SELECT engine FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='employee_info'")->fetchColumn(), 'InnoDB') !== 0) {
    fwrite(STDERR, 'employee_info must exist and use InnoDB for the employee foreign keys.' . PHP_EOL);
    exit(1);
}

$presentHeader = array_values(array_filter(HEADER_ALLOCATION_COLUMNS, fn($c) => column_exists($pdo, 'product_requisition', $c)));
$hasTable = table_exists($pdo, 'requisition_allocations');
$missingAllocations = (int) $pdo->query("SELECT COUNT(*) FROM product_requisition pr WHERE pr.requisition_mode IN ('department','hybrid')"
    . ($hasTable ? ' AND NOT EXISTS (SELECT 1 FROM requisition_allocations ra WHERE ra.requisition_id = pr.requisition_id)' : ''))->fetchColumn();
$linkable = (int) $pdo->query("SELECT COUNT(*) FROM requisition_beneficiaries rb JOIN employee_info e ON e.emp_id = CAST(rb.beneficiary_emp_id AS UNSIGNED)
    WHERE rb.beneficiary_emp_id REGEXP '^[0-9]{1,9}$'"
    . (column_exists($pdo, 'requisition_beneficiaries', 'employee_ref') ? ' AND NOT (rb.employee_ref <=> e.emp_id)' : ''))->fetchColumn();

out('Data:');
out(sprintf('  %-55s %d', 'department / hybrid requisitions without allocation rows', $missingAllocations));
out(sprintf('  %-55s %d', 'beneficiaries that can be linked to employee_info', $linkable));
out();
out('Schema changes:');
$planned = 0;
if (!$hasTable) { out('  create requisition_allocations'); $planned++; }
if (!column_exists($pdo, 'requisition_beneficiaries', 'employee_ref')) { out('  requisition_beneficiaries: add employee_ref'); $planned++; }
foreach ($foreignKeys as [$name, $t, $c]) if (!fk_exists($pdo, $t, $c, 'employee_info')) { out("  add FK $name: $t.$c -> employee_info.emp_id"); $planned++; }
if ($presentHeader) {
    out('  product_requisition allocation columns still present: ' . implode(', ', $presentHeader)
        . ($dropHeader ? ' -> will be dropped' : ' (kept; add --drop-header-columns to drop)'));
    if ($dropHeader) $planned++;
}
if (!$planned) out('  none – schema is already up to date');
out();

if (!$apply) { out('Dry run only. Take a full mysqldump, then re-run with --apply.'); exit(0); }

$step = function (string $label, callable|string $work) use ($pdo) {
    try { is_string($work) ? $pdo->exec($work) : $work(); out("  OK   $label"); }
    catch (Throwable $e) { fwrite(STDERR, "  FAIL $label: " . $e->getMessage() . PHP_EOL . 'Fix the cause and run the tool again; finished steps are skipped.' . PHP_EOL); exit(1); }
};

if ($presentHeader) {
    $dir = $root . '/database/backups';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $file = $dir . '/requisition-phase3-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json';
    $rows = $pdo->query('SELECT requisition_id, requisition_mode, ' . implode(', ', array_map(fn($c) => "`$c`", $presentHeader)) . ' FROM product_requisition')->fetchAll();
    if (file_put_contents($file, json_encode(['database' => $config['database'], 'created_at' => date(DATE_ATOM), 'product_requisition_allocation_columns' => $rows],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
        fwrite(STDERR, 'Could not write the archive; nothing was changed.' . PHP_EOL);
        exit(1);
    }
    out('Header allocation values archived to ' . substr($file, strlen($root) + 1));
}

out('Applying:');
$step('requisition_allocations table and employee_ref column', fn() => ensure_requisition_allocations_schema($pdo));
$step('copy header allocations', fn() => requisition_allocations_backfill_from_header($pdo));
$step('link beneficiaries and custodians to employee_info', function () use ($pdo) {
    $pdo->beginTransaction();
    try { link_requisition_employees($pdo, null); $pdo->commit(); }
    catch (Throwable $e) { $pdo->rollBack(); throw $e; }
});
foreach ($foreignKeys as [$name, $t, $c]) {
    if (fk_exists($pdo, $t, $c, 'employee_info')) { out("  skip $name (already present)"); continue; }
    $step("FK $name", "ALTER TABLE `$t` ADD CONSTRAINT `$name` FOREIGN KEY (`$c`) REFERENCES employee_info (emp_id) ON DELETE SET NULL ON UPDATE CASCADE");
}
if ($dropHeader && $presentHeader) {
    $step('drop product_requisition allocation columns', 'ALTER TABLE product_requisition ' . implode(', ', array_map(fn($c) => "DROP COLUMN `$c`", $presentHeader)));
}

out();
$unresolved = requisition_allocations_unresolved($pdo);
if ($unresolved) {
    out('Department unknown for ' . count($unresolved) . ' department / hybrid requisition(s): ' . implode(', ', $unresolved));
    out('  Set requisition_allocations.department (position 0) by hand if needed.');
}
$unlinked = (int) $pdo->query("SELECT COUNT(*) FROM requisition_beneficiaries WHERE employee_ref IS NULL AND UPPER(beneficiary_emp_id) NOT IN ('DEPT','SHARED')")->fetchColumn();
if ($unlinked) out("$unlinked beneficiary row(s) have an employee ID that is not in employee_info; they keep their saved name and stay unlinked.");
out('Phase 3 complete.' . ($presentHeader && !$dropHeader ? ' Check the requisition pages, then run again with --apply --drop-header-columns.' : ''));
