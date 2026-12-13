<?php
if (PHP_SAPI !== 'cli') exit;

require __DIR__ . '/qa/database.php';
$winner = inventory_qa_connection();
$competitor = inventory_qa_connection();
require __DIR__ . '/../config.php';

$name = 'QA catalog balance ' . bin2hex(random_bytes(6));
$id = stock_catalog_product($winner, $name, 'Laptop', 'Serialized Asset', 1200);
try {
    if (stock_catalog_product($competitor, $name, 'Laptop', 'Serialized Asset') !== $id) {
        throw new RuntimeException('The same catalog product was created twice.');
    }
    $winner->prepare("INSERT INTO branch_stocks (product_id,company_name,current_stock) VALUES (?,'HO',1),(?,'KTL',2)")->execute([$id,$id]);
    $unit = $winner->prepare("INSERT INTO stock_in (product_id,company_code,quantity,prd_serial_number,present_status)
        VALUES (?,'HO',1,?,'In Stock')");
    $unit->execute([$id, $name . ' A']);
    $first = (int)$winner->lastInsertId();
    $unit->execute([$id, $name . ' B']);
    $second = (int)$winner->lastInsertId();

    // Both requests initially see one unit left in HO. Only the first can consume it.
    $competitor->beginTransaction();
    $before = $competitor->prepare('SELECT current_stock FROM branch_stocks WHERE product_id=? AND company_name=?');
    $before->execute([$id, 'HO']);
    if ((int)$before->fetchColumn() !== 1) throw new RuntimeException('Unexpected opening balance.');
    if (!record_stock_out_assignment($winner, $id, 'HO', null, 'QA dispatch', $first)) {
        throw new RuntimeException('The first stock-out failed.');
    }
    if (record_stock_out_assignment($competitor, $id, 'HO', null, 'QA dispatch', $second)) {
        throw new RuntimeException('A stale concurrent request consumed unavailable stock.');
    }
    $competitor->rollBack();

    $balance = $winner->prepare("SELECT company_name,current_stock FROM branch_stocks WHERE product_id=? AND company_name <> '' ORDER BY company_name");
    $balance->execute([$id]);
    if (array_map('intval', $balance->fetchAll(PDO::FETCH_KEY_PAIR)) !== ['HO'=>0,'KTL'=>2]) {
        throw new RuntimeException('Stock-out affected the wrong office balance.');
    }
    $out = $winner->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(catalog_snapshot,'$.tracking')) FROM stock_out WHERE product_id=?");
    $out->execute([$id]);
    if ($out->fetchAll(PDO::FETCH_COLUMN) !== ['Serialized Asset']) throw new RuntimeException('Stock-out history snapshot changed.');
    $in = $winner->prepare('SELECT quantity,prd_serial_number FROM stock_in WHERE id=?');
    $in->execute([$second]);
    $untouched = $in->fetch(PDO::FETCH_ASSOC);
    if ((int)$untouched['quantity'] !== 1 || $untouched['prd_serial_number'] !== $name . ' B') {
        throw new RuntimeException('Failed stock-out did not preserve the source unit.');
    }
    echo "PASS: shared product key, two offices, competing stock-outs and serialized snapshot.\n";
} finally {
    if ($competitor->inTransaction()) $competitor->rollBack();
    foreach (['stock_out','stock_in','branch_stocks'] as $table) {
        $winner->prepare("DELETE FROM $table WHERE product_id=?")->execute([$id]);
    }
}
