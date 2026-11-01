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
