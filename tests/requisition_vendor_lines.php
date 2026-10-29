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
