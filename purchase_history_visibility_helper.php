<?php
function ensure_purchase_history_visibility_schema(PDO $pdo):void {
    $tables = static fn(): array => $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('purchase_history_hidden', 'purchase_history_delete')")
        ->fetchAll(PDO::FETCH_COLUMN);
    $existing = $tables();
    if (in_array('purchase_history_hidden', $existing, true)) {
        if (in_array('purchase_history_delete', $existing, true)) {
            throw new RuntimeException('Both purchase history visibility tables exist. Resolve them before proceeding.');
        }
        try {
            $pdo->exec('RENAME TABLE purchase_history_hidden TO purchase_history_delete');
        } catch (PDOException $error) {
            // Another request may have completed the rename after our table check.
            if ($tables() !== ['purchase_history_delete']) throw $error;
        }
        return;
    }
    if ($existing) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_history_delete (
        source_type VARCHAR(16) NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
        deleted_by VARCHAR(100) NOT NULL, deleted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY(source_type,source_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function change_purchase_history_visibility(PDO $pdo,string $source,int $id,bool $restore):void {
    if(!(is_super_admin()||is_company_admin()))throw new RuntimeException('Only administrators can delete or restore purchase history.');
    $table=['asset'=>'assets','stock_in'=>'stock_in'][$source]??null;
    if(!$table||$id<1)throw new InvalidArgumentException('Invalid purchase record.');
    $query=$pdo->prepare('SELECT company_code'.($source==='stock_in'?',consignee_company':'').' FROM '.$table.' WHERE id=?');$query->execute([$id]);$row=$query->fetch(PDO::FETCH_ASSOC);
    if(!$row)throw new RuntimeException('Purchase record not found.');
    $company=$row['company_code']?:($row['consignee_company']??'');
    if(!$company||!check_company_access($company))throw new RuntimeException('Access denied for this company.');
    if($restore){$q=$pdo->prepare('DELETE FROM purchase_history_delete WHERE source_type=? AND source_id=?');$q->execute([$source,$id]);}
    else{$q=$pdo->prepare('INSERT INTO purchase_history_delete(source_type,source_id,deleted_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE source_id=VALUES(source_id)');$q->execute([$source,$id,(string)($_SESSION['emp_id']??'admin')]);}
}
