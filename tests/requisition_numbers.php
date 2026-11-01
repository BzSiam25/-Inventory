<?php
require __DIR__.'/../requisition_number_helper.php';
if(format_requisition_number('HO','Requisition',2026,1)!=='HO-Requisition-2026-01'||format_requisition_number('HO','Email',2027,100)!=='HO-Email-2027-100')throw new RuntimeException('Number formatting failed');
$rows=[['id'=>1,'requisition_id'=>'HO-Requisition-1','company_name'=>'HO','req_date'=>'2026-03-01','created_at'=>'2026-03-01'],['id'=>2,'requisition_id'=>'HO-Requisition-2','company_name'=>'HO','req_date'=>'2027-01-01','created_at'=>'2027-01-01']];$map=plan_requisition_numbers($rows,'Requisition');if($map[$rows[0]['requisition_id']]!=='HO-Requisition-2026-01'||$map[$rows[1]['requisition_id']]!=='HO-Requisition-2027-01')throw new RuntimeException('Year reset mapping failed');
$value='HO-Requisition-1 HO-Requisition-10 file uploads/a.pdf?req_id=HO-Requisition-1';$replaced=replace_requisition_references($value,$map);if(strpos($replaced,'HO-Requisition-10')===false||substr_count($replaced,'HO-Requisition-2026-01')!==2)throw new RuntimeException('Reference boundary replacement failed');
if(replace_requisition_references('uploads/HO-Requisition-1.pdf',$map)!=='uploads/HO-Requisition-1.pdf')throw new RuntimeException('Document path changed');
$canonical=[['id'=>1,'requisition_id'=>'HO-Requisition-2026-01','company_name'=>'HO','req_date'=>'2026-01-01','created_at'=>'2026-01-01']];if(plan_requisition_numbers($canonical,'Requisition')!==[])throw new RuntimeException('Migration not idempotent');
echo "PASS: yearly numbers, zero padding, annual reset, idempotent mapping, safe references and unchanged file paths.\n";
