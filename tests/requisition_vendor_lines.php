<?php
require __DIR__ . '/../requisition_vendor_helper.php';
$defaults = ['vendor'=>'Default vendor','invoice'=>'INV-1','unit_price'=>10,'serial'=>''];
$lines = normalize_requisition_vendor_lines([
    ['vendor'=>'Ryans','quantity'=>3,'unit_price'=>20,'invoice'=>'R-1'],
    ['vendor'=>'Star Tech','quantity'=>2,'unit_price'=>25,'invoice'=>'S-1']
], 5, $defaults);
if (array_sum(array_column($lines,'quantity')) !== 5 || $lines[1]['invoice'] !== 'S-1') throw new Exception('Split failed');
foreach ([
    [['vendor'=>'A','quantity'=>6]],
    [['vendor'=>'','quantity'=>5]],
    [['vendor'=>'A','quantity'=>'2.5']],
    [['vendor'=>'A','quantity'=>5,'unit_price'=>-1]]
] as $invalid) {
    try { normalize_requisition_vendor_lines($invalid,5,$defaults); throw new Exception('Invalid allocation accepted'); }
    catch (InvalidArgumentException $e) {}
}
if (normalize_requisition_vendor_lines([],5,$defaults)[0]['vendor'] !== 'Default vendor') throw new Exception('Legacy receipt failed');
echo "PASS: multiple vendors, quantities, invoice/price isolation, invalid splits and legacy single vendor.\n";

if(requisition_unit_serials('11,22',2)!==['11','22'])throw new Exception('Serial order lost');
if(requisition_unit_serials("SN.A; SN.B\nSN.C",3)!==['SN.A','SN.B','SN.C'])throw new Exception('Delimiter or dotted serial broken');
if(requisition_unit_serials('',3)!==['','',''])throw new Exception('Blank serials must remain blank');
foreach([['11,22',3],['11,11',2],['11,22,33',2],['1w1a, 34er. 54tre',3]] as [$text,$qty]){$rejected=false;try{requisition_unit_serials($text,$qty);}catch(InvalidArgumentException $e){$rejected=true;}if(!$rejected)throw new Exception('Malformed serial list accepted');}
echo "PASS: serials map one-to-one in order; missing, excess and duplicate lists reject; dots preserved; blank lists supported.\n";

$split=normalize_requisition_vendor_lines([
  2=>['vendor'=>'Shop A','quantity'=>2,'invoice'=>'A-1','unit_serials'=>['MOUSE-11','MOUSE-22']],
  7=>['vendor'=>'Shop B','quantity'=>3,'invoice'=>'B-1','unit_serials'=>['MOUSE-33','MOUSE-44','MOUSE-55']]
],5,$defaults);
if($split[0]['upload_index']!=='2'||$split[1]['upload_index']!=='7'||$split[0]['serial']!=='MOUSE-11, MOUSE-22'||$split[1]['serial']!=='MOUSE-33, MOUSE-44, MOUSE-55')throw new RuntimeException('Unit serials or stable vendor document keys mixed');
foreach([[['11',''],2],[['11','11'],2],[['11'],2]] as [$serials,$qty]){try{requisition_serial_entries($serials,$qty);throw new LogicException('Invalid unit serial entries accepted');}catch(InvalidArgumentException $e){}}
if(requisition_serial_entries(['',''],2)!=='')throw new RuntimeException('Blank pending details no longer supported');
echo "PASS: five units split across shops retain per-unit serials and document keys; incomplete/duplicate serial entry rejected.\n";
