<?php
if (PHP_SAPI !== 'cli') exit;

require __DIR__ . '/qa/database.php';
$writer = inventory_qa_connection();
$competitor = inventory_qa_connection();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../service_requisition_helper.php';
ensure_service_requisition_schema($pdo);

$company = 'NUMBER_TEST_' . strtoupper(bin2hex(random_bytes(4)));
$otherCompany = $company . '_OTHER';
$save = static function (PDO $db, string $company, string $type, string $date): string {
    $table = requisition_number_tables()[$type];
    if ($type === 'Service') {
        $insert = $db->prepare("INSERT INTO service_requisitions (requisition_id,company_code,req_date,emp_status,requested_by,required_type,submission_token,items_json,receipts_json)
            VALUES (?,?,?,'Old','QA Numbering','Hardware',?,'[]','[]')");
        $values = [$company, $date, bin2hex(random_bytes(32))];
    } else {
        $insert = $db->prepare("INSERT INTO $table (requisition_id,company_name,req_date) VALUES (?,?,?)");
        $values = [$company, $date];
    }
    return insert_numbered_requisition($db, $company, $type, $date, $insert, $values);
};

try {
    foreach (requisition_number_tables() as $type => $table) {
        $competitor->beginTransaction();
        // Both writers start from the same snapshot. The second must retry the collided number.
        if (last_requisition_number($competitor, $company, $type, 2026) !== 0) throw new RuntimeException('Expected an empty bucket.');
        $writer->beginTransaction();
        $first = $save($writer, $company, $type, '2026-12-31');
        $writer->commit();
        $second = $save($competitor, $company, $type, '2026-12-31');
        $competitor->commit();
        if ($first !== "$company-$type-2026-01" || $second !== "$company-$type-2026-02") {
            throw new RuntimeException("Concurrent $type numbering failed.");
        }

        $writer->prepare("UPDATE $table SET archived_at=CURRENT_TIMESTAMP WHERE requisition_id=?")->execute([$second]);
        $visible = $pdo->prepare("SELECT requisition_id FROM $table WHERE requisition_id=?");
        $visible->execute([$second]);
        if ($visible->fetchColumn() !== false) throw new RuntimeException("Archived $type remained visible.");
        $officeColumn = $type === 'Service' ? 'company_code' : 'company_name';
        $writer->prepare("UPDATE $table SET $officeColumn=? WHERE requisition_id=?")->execute([$otherCompany, $second]);
        InventoryCompanyScope::$aliases = [$company];
        InventoryCompanyScope::$active = true;
        try {
            if (last_requisition_number($pdo, $company, $type, 2026) !== 2) throw new RuntimeException("Moved $type number was lost.");
        } finally {
            InventoryCompanyScope::$active = false;
        }
        $writer->beginTransaction();
        $third = $save($writer, $company, $type, '2026-12-31');
        $otherYear = $save($writer, $company, $type, '2027-01-01');
        $otherOffice = $save($writer, $otherCompany, $type, '2026-12-31');
        $writer->rollBack();
        if ($third !== "$company-$type-2026-03" || $otherYear !== "$company-$type-2027-01" || $otherOffice !== "$otherCompany-$type-2026-01"
            || last_requisition_number($writer, $company, $type, 2026) !== 2) {
            throw new RuntimeException("Archive, company, year or rollback check failed for $type.");
        }
        $alias = "$company-$type-1";
        $writer->prepare('INSERT INTO requisition_number_aliases (old_id,new_id) VALUES (?,?)')->execute([$alias, $first]);
        try {
            if (resolve_requisition_number($pdo, $alias) !== $first) throw new RuntimeException('Legacy URL resolution failed.');
        } finally {
            $writer->prepare('DELETE FROM requisition_number_aliases WHERE old_id=?')->execute([$alias]);
        }
    }
    echo "PASS: concurrent numbering, archived numbers, office/year/type isolation, rollback and legacy URLs.\n";
} finally {
    if ($competitor->inTransaction()) $competitor->rollBack();
    if ($writer->inTransaction()) $writer->rollBack();
    foreach (requisition_number_tables() as $type => $table) {
        $writer->prepare("DELETE FROM $table WHERE requisition_id IN (?,?)")
            ->execute(["$company-$type-2026-01", "$company-$type-2026-02"]);
    }
}
