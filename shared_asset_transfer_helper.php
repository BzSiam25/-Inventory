<?php
function ensure_shared_transfer_schema($pdo): void {
    $columns=$pdo->query('SHOW COLUMNS FROM transfer_history')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('shared_transfer_details',$columns,true))$pdo->exec('ALTER TABLE transfer_history ADD COLUMN shared_transfer_details LONGTEXT NULL');
}
function transfer_shared_asset($pdo,int $id,string $company,array $target,string $expected): void {
    if(!check_company_access($company))throw new RuntimeException('Company access denied.');
    $scope=$target['scope']??'';$dept=trim($target['department']??'');$section=trim($target['section']??'');$room=trim($target['room']??'');
    $destination_company=trim($target['target_company']??$company);
    if(!isset(get_factory_names()[$destination_company]))throw new InvalidArgumentException('Select a registered destination office.');
    if($destination_company!==$company&&!is_super_admin())throw new RuntimeException('Only a super administrator can transfer shared assets between companies.');
    if(!in_array($scope,['department','office'],true)||($scope==='department'&&!$dept))throw new InvalidArgumentException('Select the destination department or office.');
    foreach([$dept,$section,$room] as $value)if(strlen($value)>150)throw new InvalidArgumentException('Destination values must be within 150 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT a.*,c.slug FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=? AND a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 FOR UPDATE');$q->execute([$id,$company]);$asset=$q->fetch(PDO::FETCH_ASSOC);
        if(!$asset)throw new RuntimeException('Asset is unavailable. Refresh the list.');
        $fields=json_decode($asset['custom_fields']??'{}',true)?:[];
        if(!in_array($fields['allocation_scope']??'',['department','office'],true))throw new RuntimeException('This is not a department / office asset.');
        if(!hash_equals(hash('sha256',$asset['custom_fields']??''),$expected))throw new RuntimeException('Asset allocation changed. Refresh and try again.');
        $before=['company'=>$company,'scope'=>$fields['allocation_scope'],'department'=>$fields['allocation_department']??'','section'=>$fields['allocation_section']??'','room'=>$fields['allocation_room']??''];
        $after=['company'=>$destination_company,'scope'=>$scope,'department'=>$scope==='department'?$dept:'','section'=>$scope==='department'?$section:'','room'=>$room];
        if($before===$after)throw new RuntimeException('Choose a different destination.');
        $label=$scope==='office'?($destination_company==='HO'?'Head Office All':get_factory_names()[$destination_company].' All'):$dept;
        $fields=array_merge($fields,['allocation_scope'=>$scope,'allocation_department'=>$after['department'],'allocation_section'=>$after['section'],'allocation_room'=>$room,'existing_user'=>$label,'existing_user_name'=>$label,'existing_user_id'=>'','existing_dept'=>$after['department'],'existing_section'=>$after['section'],'existing_company'=>$company,'purchase_for'=>$label,'purchased_for_user'=>$label,'purchased_for_user_id'=>'','purchased_for_dept'=>$after['department'],'installed_location'=>$room]);
        $fields['existing_company']=$destination_company;
        $fields['purchased_for_user_company']=$destination_company;
        // The asset tag is a permanent identifier; moving offices does not replace it.
        $pdo->prepare('UPDATE assets SET company_code=?,location=?,custom_fields=?,updated_at=NOW() WHERE id=?')->execute([$destination_company,$destination_company,json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$id]);
        $details=json_encode(['asset_id'=>$id,'from'=>$before,'to'=>$after],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $pdo->prepare('INSERT INTO transfer_history (transfer_date,transfer_datetime,from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id,shared_transfer_details) VALUES (NOW(),NOW(),?,?,?,?,?,?,?)')->execute([$company,$destination_company,$asset['slug'],$asset['purbani_serial_number'],(int)($asset['serial_no']??0),$_SESSION['emp_id']??'0',$details]);
        if($own)$pdo->commit();
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
