<?php
function inventory_asset_registration_receipt(PDO $pdo, int $stockId, string $tag, string $hardware = '', string $company = '', bool $requireUnique = false): ?array {
    $columns = 'SELECT * FROM stock_in';
    $officeCondition = $company === '' ? '' : ' AND company_code = ?';
    $officeParams = $company === '' ? [] : [$company];
    $hardware = trim($hardware);
    $knownHardware = $hardware !== '' && !in_array(strtolower($hardware), ['n/a', 'na', '0', '-', 'unknown'], true);
    try {
        if ($stockId > 0) {
            $query = $pdo->prepare($columns . ' WHERE id = ?' . $officeCondition);
            $query->execute([$stockId, ...$officeParams]);
            if ($receipt = $query->fetch(PDO::FETCH_ASSOC)) {
                return $receipt;
            }
        }
        if ($tag !== '') {
            $sql = $columns . ' WHERE purbani_serial_number = ?' . $officeCondition;
            $params = [$tag, ...$officeParams];
            if ($knownHardware) {
                $sql .= " AND (prd_serial_number = ? OR product_serial_number = ?
                    OR (LOWER(TRIM(COALESCE(prd_serial_number, ''))) IN ('', 'n/a', 'na', '0', '-', 'unknown')
                        AND LOWER(TRIM(COALESCE(product_serial_number, ''))) IN ('', 'n/a', 'na', '0', '-', 'unknown')))";
                $params[] = $hardware;
                $params[] = $hardware;
            }
            $query = $pdo->prepare($sql . ' ORDER BY id ASC LIMIT ' . ($requireUnique ? '2' : '1'));
            $query->execute($params);
            $matches = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($matches) === 1) {
                return $matches[0];
            }
        }
        if ($knownHardware) {
            $query = $pdo->prepare($columns . ' WHERE (prd_serial_number = ? OR product_serial_number = ?)' . $officeCondition . ' LIMIT 2');
            $query->execute([$hardware, $hardware, ...$officeParams]);
            $matches = $query->fetchAll(PDO::FETCH_ASSOC);
            return count($matches) === 1 ? $matches[0] : null;
        }
    } catch (PDOException $e) {
        return null;
    }
    return null;
}

function preserve_assigned_stock_purchase($pdo,array $stock,string $company,string $assetTag,string $hardware): void {
    $where=[];$params=[$company];
    if($assetTag!==''){$where[]='purbani_serial_number=?';$params[]=$assetTag;}
    if($hardware!==''&&!in_array(strtolower($hardware),['n/a','na','0','-'])){$where[]='prd_serial_number=?';$params[]=$hardware;}
    if(!$where)return;
    $q=$pdo->prepare('SELECT id,custom_fields,unit_price FROM assets WHERE company_code=? AND delete_flag=0 AND ('.implode(' OR ',$where).') ORDER BY id DESC LIMIT 2');$q->execute($params);$assets=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($assets)!==1)throw new RuntimeException('Cannot uniquely link the assigned asset to its purchase record.');
    $asset=$assets[0];$custom=json_decode($asset['custom_fields']??'{}',true)?:[];$custom['stock_in_id']=(int)$stock['id'];
    $stockOffice = trim((string)($stock['company_code'] ?? ''));
    if (empty($custom['registration_stock_office']) && $stockOffice !== '') {
        $custom['registration_stock_office'] = $stockOffice;
    }
    if(!empty($stock['vendor_receipt_id']))$custom['purchase_receipt_id']=(int)$stock['vendor_receipt_id'];
    if(!empty($stock['requisition_id']))$custom['requisition_id']=(string)$stock['requisition_id'];
    if(!empty($stock['requisition_item_id']))$custom['requisition_item_id']=(int)$stock['requisition_item_id'];
    $price=(float)($stock['unit_price']??0);if($price<=0&&(float)($stock['total_cost']??0)>0&&$stock['quantity']>0)$price=(float)$stock['total_cost']/(int)$stock['quantity'];
    $pdo->prepare('UPDATE assets SET custom_fields=?,unit_price=CASE WHEN unit_price IS NULL OR unit_price=0 THEN ? ELSE unit_price END WHERE id=?')->execute([json_encode($custom,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$price,$asset['id']]);
}
