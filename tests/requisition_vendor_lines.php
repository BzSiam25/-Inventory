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
