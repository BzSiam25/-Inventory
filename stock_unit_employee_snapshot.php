<?php
require_once __DIR__.'/employee_lookup_helper.php';

/** Keep received-unit values; fill only missing employee details from the same office. */
function stock_unit_employee_snapshot($pdo,array $row,?array $specification=null,bool $fillFromDirectory=true): array {
    $sources=[$row,$specification??[]];
    $pick=static function(array $keys)use($sources):string{foreach($sources as $source)foreach($keys as $key)if(isset($source[$key])&&is_scalar($source[$key])&&trim((string)$source[$key])!=='')return trim((string)$source[$key]);return '';};
    $result=[
        'name'=>$pick(['purchase_for_user','purchased_for_user','purchase_for','existing_user','existing_user_name']),
        'emp_id'=>$pick(['purchased_for_user_id','purchase_for_user_id','purchased_user_id','user_id','existing_user_id']),
        'designation'=>$pick(['purchased_user_designation','purchased_for_user_designation','purchase_for_user_designation','user_designation','existing_user_designation']),
        'department'=>$pick(['purchased_user_dept','purchased_for_dept','purchased_for_user_department','purchase_for_user_department','user_dept','existing_dept']),
        'section'=>$pick(['purchased_user_section','purchased_for_user_section','purchase_for_user_section','existing_section']),
        'company'=>$pick(['existing_user_company','purchased_for_user_company','purchase_for_user_company','existing_company']),
    ];
    $office=trim((string)(($row['company_code']??'')?:($row['consignee_company']??'')));
    if($fillFromDirectory&&$result['emp_id']!==''&&preg_match('/^[0-9]{1,10}$/D',$result['emp_id'])&&$office!==''){
        try{
            $employee=find_company_employee($pdo,$office,$result['emp_id']);
            foreach(['name','designation','department','section','company'] as $key)if($result[$key]===''&&!empty($employee[$key]))$result[$key]=(string)$employee[$key];
        }catch(InvalidArgumentException|RuntimeException $e){/* A missing/foreign employee must not replace receipt data. */}
    }
    return $result;
}
