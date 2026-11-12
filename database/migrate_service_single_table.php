<?php
// CLI-only, repeatable migration. Keep a full backup before retiring the child tables.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/config.php';
try {
    $tables=[];
    foreach(['service_requisitions','service_requisition_items','service_requisition_receipts'] as $table) {
        $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'); $q->execute([$table]);
        if($q->fetchColumn()) $tables[]=$table;
    }
    if(!in_array('service_requisitions',$tables,true)) throw new RuntimeException('No service requisition table to migrate.');
    $backup="-- Service requisition storage backup\nSET FOREIGN_KEY_CHECKS=0;\n";
    foreach($tables as $table) {
        $ddl=$pdo->query('SHOW CREATE TABLE '.$table)->fetch(PDO::FETCH_NUM)[1];
        $backup.="DROP TABLE IF EXISTS `$table`;\n$ddl;\n";
        foreach($pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $backup.='INSERT INTO `'.$table.'` (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_map(static fn($v)=>$v===null?'NULL':$pdo->quote((string)$v),array_values($row))).");\n";
        }
    }
    $backup.="SET FOREIGN_KEY_CHECKS=1;\n";
    $path=__DIR__.'/backups/service-single-table-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql';
    if(file_put_contents($path,$backup,LOCK_EX)!==strlen($backup)) throw new RuntimeException('Backup failed. No old table removed.');
    $columns=$pdo->query('SHOW COLUMNS FROM service_requisitions')->fetchAll(PDO::FETCH_COLUMN);
    foreach(['items_json'=>'LONGTEXT NULL','receipts_json'=>'LONGTEXT NULL','next_item_id'=>'INT UNSIGNED NOT NULL DEFAULT 1','next_receipt_id'=>'INT UNSIGNED NOT NULL DEFAULT 1'] as $column=>$definition) {
        if(!in_array($column,$columns,true)) $pdo->exec('ALTER TABLE service_requisitions ADD COLUMN '.$column.' '.$definition);
    }
    $pdo->beginTransaction();
    $requests=$pdo->query('SELECT * FROM service_requisitions FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    foreach($requests as $request) {
        if(in_array('service_requisition_items',$tables,true)) {
            $q=$pdo->prepare('SELECT * FROM service_requisition_items WHERE service_requisition_id=? ORDER BY line_no'); $q->execute([$request['id']]); $items=$q->fetchAll(PDO::FETCH_ASSOC);
            $receipts=[];
            if(in_array('service_requisition_receipts',$tables,true)) {
                $q=$pdo->prepare('SELECT t.* FROM service_requisition_receipts t JOIN service_requisition_items i ON i.id=t.service_item_id WHERE i.service_requisition_id=? ORDER BY t.id'); $q->execute([$request['id']]); $receipts=$q->fetchAll(PDO::FETCH_ASSOC);
            }
            foreach($items as &$item) foreach(['beneficiary_designation','beneficiary_department','beneficiary_section'] as $key) $item[$key]??=''; unset($item);
            $itemsJson=json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); $receiptsJson=json_encode($receipts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if($request['items_json']!==null && (json_decode($request['items_json'],true)!=$items || json_decode($request['receipts_json'],true)!=$receipts)) throw new RuntimeException('Storage differs. Old tables retained for review.');
            $nextItem=$items?max(array_column($items,'id'))+1:1; $nextReceipt=$receipts?max(array_column($receipts,'id'))+1:1;
            $pdo->prepare('UPDATE service_requisitions SET items_json=?,receipts_json=?,next_item_id=?,next_receipt_id=? WHERE id=?')->execute([$itemsJson,$receiptsJson,$nextItem,$nextReceipt,$request['id']]);
            $q=$pdo->prepare('SELECT items_json,receipts_json FROM service_requisitions WHERE id=?');$q->execute([$request['id']]);$saved=$q->fetch(PDO::FETCH_ASSOC);
            if(json_decode($saved['items_json'],true)!=$items || json_decode($saved['receipts_json'],true)!=$receipts) throw new RuntimeException('Verification failed. Old tables retained.');
        }
    }
    // Orphans cannot be silently discarded.
    if(in_array('service_requisition_items',$tables,true) && $pdo->query('SELECT COUNT(*) FROM service_requisition_items i LEFT JOIN service_requisitions r ON r.id=i.service_requisition_id WHERE r.id IS NULL')->fetchColumn()) throw new RuntimeException('Orphan service items found. Old tables retained.');
    if(in_array('service_requisition_receipts',$tables,true) && $pdo->query('SELECT COUNT(*) FROM service_requisition_receipts t LEFT JOIN service_requisition_items i ON i.id=t.service_item_id WHERE i.id IS NULL')->fetchColumn()) throw new RuntimeException('Orphan service receipts found. Old tables retained.');
    $pdo->commit();
    if(in_array('service_requisition_receipts',$tables,true)) $pdo->exec('DROP TABLE service_requisition_receipts');
    if(in_array('service_requisition_items',$tables,true)) $pdo->exec('DROP TABLE service_requisition_items');
    echo 'Migrated '.count($requests)." service requisitions to one table; items and receipts verified. Backup: ".basename($path)."\n";
} catch(Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    fwrite(STDERR,($e instanceof PDOException?'Database migration failed; inspect configuration and migration state.':$e->getMessage())."\n"); exit(1);
}
