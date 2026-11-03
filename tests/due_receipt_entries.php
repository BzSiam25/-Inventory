<?php
require __DIR__.'/../due_receipt_entries_helper.php';
$base=['date'=>date('Y-m-d'),'invoice'=>'INV-A','vendor'=>'Shop A','company'=>'HO','quantity'=>'2','serial'=>'SN11, SN22','unit_price'=>'20'];
$second=array_merge($base,['date'=>date('Y-m-d',strtotime('-1 day')),'invoice'=>'INV-B','vendor'=>'Shop B','company'=>'KTL','quantity'=>'3','serial'=>'SN33,SN44,SN55','unit_price'=>'25']);
$entries=[0=>$base,3=>$second];$files=['name'=>[0=>['a.pdf'],3=>['b.pdf']],'tmp_name'=>[0=>['a'],3=>['b']],'error'=>[0=>[0],3=>[0]],'size'=>[0=>[10],3=>[10]]];$companies=['HO'=>'Head Office','KTL'=>'Karim Textile'];
$result=build_due_receipt_entries($entries,7,5,$files,$companies,fn($c)=>true);
if($result['receiving_now'][7]!==5||$result['metadata']['vendor_lines'][7][3]['company_code']!=='KTL'||$result['metadata']['vendor_lines'][7][3]['receiving_date']!==$second['date']||$result['vendor_files']['name'][7][3][0]!=='b.pdf')throw new RuntimeException('Entry fields or document indices mixed');
foreach(array_keys($base) as $field){$bad=$base;$bad[$field]='';try{build_due_receipt_entries([0=>$bad],7,5,$files,$companies,fn($c)=>true);throw new LogicException('Missing required field accepted: '.$field);}catch(InvalidArgumentException $e){}}
foreach([
 fn()=>build_due_receipt_entries($entries,7,4,$files,$companies,fn($c)=>true),
 fn()=>build_due_receipt_entries($entries,7,5,[],$companies,fn($c)=>true),
 fn()=>build_due_receipt_entries($entries,7,5,$files,$companies,fn($c)=>$c==='HO'),
 fn()=>build_due_receipt_entries([0=>$base,3=>array_merge($second,['serial'=>'SN11,SN44,SN55'])],7,5,$files,$companies,fn($c)=>true),
 fn()=>build_due_receipt_entries([0=>array_merge($base,['date'=>date('Y-m-d',strtotime('+1 day'))])],7,5,$files,$companies,fn($c)=>true)
] as $invalid){try{$invalid();throw new LogicException('Invalid receipt accepted');}catch(InvalidArgumentException $e){}}
echo "PASS: repeat entries retain date/branch/vendor/invoice/price/serial/document identity; every required field, missing documents, due totals, company access and duplicate serials validated.\n";
$saved=[['id'=>91,'vendor_name'=>'Saved Shop','invoice_no'=>'SAVED-1','items'=>[7=>['remaining'=>1,'last_receipt'=>['unit_price'=>'30.00']]]]];
$reuse=['date'=>date('Y-m-d'),'invoice_id'=>91,'invoice'=>'','vendor'=>'','company'=>'HO','quantity'=>1,'serial'=>'LAST-SERIAL','unit_price'=>''];
$result=build_due_receipt_entries([0=>$reuse],7,1,[],$companies,fn($c)=>true,$saved);
if($result['metadata']['vendor_lines'][7][0]['vendor']!=='Saved Shop'||$result['metadata']['vendor_lines'][7][0]['unit_price']!==30.0||$result['metadata']['vendor_lines'][7][0]['invoice_id']!==91)throw new RuntimeException('Saved invoice details not restored');
try{build_due_receipt_entries([0=>array_merge($reuse,['invoice_id'=>999])],7,1,[],$companies,fn($c)=>true,$saved);throw new LogicException('Foreign invoice accepted');}catch(InvalidArgumentException $e){}
echo "PASS: saved invoices restore supplier, invoice and price without upload; invalid invoice IDs rejected.\n";
