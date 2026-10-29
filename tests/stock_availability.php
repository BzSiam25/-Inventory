<?php
require __DIR__.'/../stock_availability_helper.php';
$base=['quantity'=>1,'present_status'=>'In Stock','details_status'=>'completed'];
$cases=[[$base+['returned_asset_id'=>123],0],[$base,1],[$base+['purchase_for_user'=>'Employee'],1],[$base+['assigned_employee_id'=>'123'],0],[array_replace($base,['details_status'=>'pending','purchase_for_user'=>'Beneficiary']),0],[array_replace($base,['quantity'=>0]),0],[array_replace($base,['present_status'=>'Assigned']),0],[array_replace($base,['present_status'=>'Under Repair']),0],[array_replace($base,['present_status'=>'Available']),1]];
foreach($cases as [$row,$expected])if(stock_unit_availability($row)['available']!==$expected)throw new RuntimeException('Availability mismatch');
echo "PASS: unassigned, assigned, pending beneficiary, zero quantity, repair and available stock.\n";
