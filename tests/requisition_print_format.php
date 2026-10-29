<?php
require __DIR__.'/../requisition_print_person_helper.php';
$html=requisition_print_person(['beneficiary_name'=>'Test <User>','beneficiary_emp_id'=>'123','beneficiary_designation'=>'Officer','beneficiary_dept'=>'IT','beneficiary_section'=>'Support'],1);
foreach(['1. Test &lt;User&gt;','ID - 123','Designation – Officer','Department: IT','Section: Support'] as $expected)if(strpos($html,$expected)===false)throw new RuntimeException('Missing print field');
if(strpos($html,'(123)')!==false)throw new RuntimeException('Old inline ID format remains');
echo "PASS: separate name, ID, designation, department, section and escaped content.\n";
