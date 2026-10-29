<?php
function requisition_print_person(array $person,int $number):string {
    $h=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
    $html='<div class="user-req-card print-person"><div class="user-req-name">'.$number.'. '.$h($person['beneficiary_name']??'').'</div>';
    foreach(['beneficiary_emp_id'=>'ID - ','beneficiary_designation'=>'Designation – ','beneficiary_dept'=>'Department: ','beneficiary_section'=>'Section: '] as $key=>$label){$value=trim((string)($person[$key]??''));if($value!==''&&!($key==='beneficiary_emp_id'&&in_array(strtoupper($value),['DEPT','SHARED'],true)))$html.='<div class="print-person-field">'.$h($label).$h($value).'</div>';}
    return $html.'</div>';
}
