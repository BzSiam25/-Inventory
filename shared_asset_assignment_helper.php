<?php
require_once __DIR__.'/requisition_allocation_helper.php';
require_once __DIR__.'/custom_columns_helper.php';
// Reuse assets.custom_fields for allocation metadata: no per-department tables.
function assign_stock_to_shared_target($pdo, array $ids, array $target): int {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);
    if (!$ids || count($ids) > 100 || min($ids) < 1) throw new InvalidArgumentException('Select between 1 and 100 stock units.');
    $scope = $target['scope'] ?? '';
    $company = trim($target['company'] ?? '');
    $department = trim($target['department'] ?? '');
    $section = trim($target['section'] ?? '');
    $room = trim($target['room'] ?? '');
    if (!in_array($scope, ['department','office'], true) || !$company || ($scope === 'department' && !$department)) throw new InvalidArgumentException('Select an allocation scope, company and department.');
    if (!isset(get_factory_names()[$company]) || !check_company_access($company)) throw new RuntimeException('You do not have access to this company.');
    if (strlen($department)>150 || strlen($section)>150 || strlen($room)>150) throw new InvalidArgumentException('Allocation details must be within 150 characters.');
    $label = $scope === 'office' ? ($company === 'HO' ? 'Head Office All' : get_factory_names()[$company] . ' All') : $department;
    $column_definitions = get_custom_columns($pdo,'shared_asset_assignment',$company);
    $own_transaction = !$pdo->inTransaction();
    if ($own_transaction) $pdo->beginTransaction();
    try {
        $stock_query = $pdo->prepare('SELECT s.*, p.product_name, p.category FROM stock_in s JOIN products p ON p.id=s.product_id WHERE s.id=? FOR UPDATE');
        foreach ($ids as $id) {
            $stock_query->execute([$id]);
            $stock = $stock_query->fetch(PDO::FETCH_ASSOC);
            if(!empty($stock['returned_asset_id']))throw new RuntimeException('Use Employee Returns in Internal Device Transfer to reassign this device.');
            if (!$stock || $stock['company_code'] !== $company || !check_company_access($stock['company_code'])) throw new RuntimeException('Stock unit is unavailable or belongs to another company.');
            $allocation_query = $pdo->prepare('SELECT required_for FROM requisition_items WHERE id=? AND requisition_id=?');
            $allocation_query->execute([$stock['requisition_item_id'] ?? 0,$stock['requisition_id'] ?? '']);
            $source_target = $allocation_query->fetchColumn();
            if (!requisition_is_shared_target($source_target)) throw new RuntimeException('Only stock purchased for a department or office can be assigned here.');
            $destination = requisition_shared_destination($source_target);
            if ($destination['scope'] !== $scope || ($scope==='department' && strcasecmp($destination['department'],$department)!==0)) throw new RuntimeException('Selected units must match the department / office they were purchased for.');
            if ((int)$stock['quantity'] !== 1 || !in_array(strtolower($stock['present_status'] ?? ''), ['in stock','available',''], true)) throw new RuntimeException('Select available individual stock units only.');
            if (($stock['details_status'] ?? '') !== 'completed' || empty($stock['purbani_serial_number']) || empty($stock['prd_serial_number'])) throw new RuntimeException('Complete hardware and Purbani serial details before assigning stock.');
            $cat_query = $pdo->prepare('SELECT id, short_name FROM categories WHERE LOWER(name)=LOWER(?) OR slug=? LIMIT 1');
            $cat_query->execute([$stock['category'], $stock['category']]);
            $category = $cat_query->fetch(PDO::FETCH_ASSOC);
            if (!$category) throw new RuntimeException('Product category is not registered.');
            $duplicate = $pdo->prepare('SELECT id FROM assets WHERE company_code=? AND (purbani_serial_number=? OR prd_serial_number=?) AND delete_flag=0 AND scrap_flag=0 LIMIT 1');
            $duplicate->execute([$company,$stock['purbani_serial_number'],$stock['prd_serial_number']]);
            if ($duplicate->fetchColumn()) throw new RuntimeException('An active asset already uses this serial number.');
            $extra = [
                'allocation_scope'=>$scope,'allocation_department'=>$scope==='department'?$department:'',
                'allocation_section'=>$scope==='department'?$section:'','allocation_room'=>$room,
                'existing_user'=>$label,'existing_user_name'=>$label,'existing_user_id'=>'',
                'existing_dept'=>$scope==='department'?$department:'','existing_section'=>$scope==='department'?$section:'',
                'existing_company'=>$company,'purchase_for'=>$label,'purchased_for_user'=>$label,
                'purchased_for_user_id'=>'','purchased_for_dept'=>$department,'installed_location'=>$room,
                'specification'=>$stock['specification']??'','service_warranty'=>$stock['service_warranty']??'',
                'source_stock_in_id'=>$id,'requisition_id'=>$stock['requisition_id']??'',
                'requisition_item_id'=>$stock['requisition_item_id']??null,'vendor_receipt_id'=>$stock['vendor_receipt_id']??null
            ];
            $extra['shared_assignment_fields'] = [];
            foreach ($column_definitions as $definition) {
                $key=$definition['column_name'];
                $value=trim((string)($target['custom_values'][$id][$key]??''));
                if(strlen($value)>2000)throw new InvalidArgumentException('Custom field values must be within 2000 characters.');
                if($value!=='' && $definition['data_type']==='number' && !is_numeric($value))throw new InvalidArgumentException('Enter a valid number for '.$definition['label']);
                if($value!=='' && $definition['data_type']==='date' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value) || date('Y-m-d',strtotime($value))!==$value))throw new InvalidArgumentException('Enter a valid date for '.$definition['label']);
                if($value!=='')$extra['shared_assignment_fields'][$key]=$value;
            }
            $asset = $pdo->prepare('INSERT INTO assets (category_id,company_code,unique_code,serial_no,purbani_serial_number,prd_serial_number,item_name,brand_model,purchase_from,purchase_date,warranty_period,present_condition,comments,location,date_and_time,custom_fields,unit_price) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)');
            $warRep = trim((string)($stock['replacement_warranty'] ?? ''));
            $warSvc = trim((string)($stock['service_warranty'] ?? ''));
            $warVal = ($warRep !== '' && $warSvc !== '') ? (($warRep === $warSvc) ? $warRep : ($warRep . ' (Replacement) | ' . $warSvc . ' (Service)')) : ($warRep ?: $warSvc);
            $asset->execute([$category['id'],$company,$stock['unique_id'] ?: $category['short_name'],is_numeric($stock['sl_no'])?(int)$stock['sl_no']:null,$stock['purbani_serial_number'],$stock['prd_serial_number'],$stock['product_name'],$stock['brand_model'],$stock['purchase_from'],$stock['sr_date'] ?: null,$warVal,'Running',$stock['comments'],$company,json_encode($extra,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$stock['unit_price']]);
            $asset_id = (int)$pdo->lastInsertId();
            $remarks = 'Shared assignment: ' . $label . ($section ? ' / '.$section : '') . ($room ? ' / '.$room : '') . ' | Asset #'.$asset_id.' | S/N: '.$stock['purbani_serial_number'];
            $pdo->prepare("INSERT INTO stock_out (product_id,quantity,out_date,emp_id,remarks,company_code) VALUES (?,1,CURDATE(),'N/A',?,?)")->execute([$stock['product_id'],$remarks,$company]);
            // Keep the source unit for invoice/vendor provenance; it is no longer available stock.
            $pdo->prepare("UPDATE stock_in SET quantity=0,present_status='Assigned',purchase_for_user=?,purchased_for_user_id=NULL,assigned_employee_id=NULL,purchased_user_dept=?,purchased_user_section=? WHERE id=?")->execute([$label,$scope==='department'?$department:'',$scope==='department'?$section:'',$id]);
            $pdo->prepare('UPDATE products SET current_stock=GREATEST(0,current_stock-1) WHERE id=?')->execute([$stock['product_id']]);
            $pdo->prepare('UPDATE branch_stocks SET current_stock=GREATEST(0,current_stock-1) WHERE product_id=? AND company_name=?')->execute([$stock['product_id'],$company]);
        }
        if ($own_transaction) $pdo->commit();
        return count($ids);
    } catch (Throwable $e) {
        if ($own_transaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
