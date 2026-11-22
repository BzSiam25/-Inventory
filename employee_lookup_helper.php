<?php
// Shared Manage Employees lookup for office and same-office handovers.
function employee_company_code(string $value): string {
    static $codes=null;
    if($codes===null){$codes=[];$names=get_factory_names();foreach($names as $code=>$name){$codes[strtolower(trim($code))]=$code;$codes[strtolower(trim($name))]=$code;}if(isset($names['PLSL']))$codes['life style']='PLSL';}
    return $codes[strtolower(trim($value))]??trim($value);
}
function employee_company_aliases(string $company): array {
    $company=employee_company_code($company);$names=get_factory_names();
    if(!isset($names[$company]))throw new InvalidArgumentException('Select a valid office.');
    // Existing Manage Employees label confirmed by the project owner.
    return array_values(array_unique(array_merge([$company,$names[$company]],$company==='PLSL'?['Life Style']:[])));
}
function find_company_employee($pdo,string $company,string $id,bool $lock=false): array {
    $id=trim($id);if(!preg_match('/^[0-9]{1,10}$/',$id))throw new InvalidArgumentException('Enter a valid employee ID.');
    $names=employee_company_aliases($company);$marks=implode(',',array_fill(0,count($names),'?'));
    $q=$pdo->prepare("SELECT emp_id,name,email,designation,department,section,company,date_of_joining FROM employee_info WHERE emp_id=? AND TRIM(company) IN ($marks) LIMIT 1".($lock?" FOR UPDATE":""));
    $q->execute(array_merge([trim($id)],$names));$employee=$q->fetch(PDO::FETCH_ASSOC);
    if(!$employee)throw new RuntimeException('Employee ID was not found in the selected office. Add or correct the employee in Manage Employees first.');
    if(($employee['date_of_joining']??'')==='0000-00-00')$employee['date_of_joining']=null;
    return $employee;
}

function list_company_employees($pdo,string $company): array {
    $names=employee_company_aliases($company);$marks=implode(',',array_fill(0,count($names),'?'));
    $q=$pdo->prepare("SELECT * FROM employee_info WHERE TRIM(company) IN ($marks) ORDER BY emp_id ASC");$q->execute($names);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
