<?php
if(PHP_SAPI!=='cli')exit;
function get_custom_columns($pdo,$table,$company){return [['column_name'=>'test_location','label'=>'Location','data_type'=>'text']];}
function render_custom_view_th($pdo,$table,$company){return '<th>Location</th>';}
function fmt_date($value){return $value;}
$pdo=null;$company_code='HO';$category='accessories_and_others';$table_name=$category;$total_items=1;$total_pages=1;$page=1;$search='';$_SERVER['PHP_SELF']='accessories_and_others.php';
$EDIT_COLUMNS=include __DIR__.'/../partials/cfg_accessories_and_others.php';$EDIT_HW=false;$EDIT_ACTIONS_FIRST=!in_array('--legacy',$argv,true);$EDIT_PREMIUM=$EDIT_ACTIONS_FIRST;
$items=[['company_code'=>'HO','unique_code'=>'OTH','serial_no'=>1,'purbani_serial_number'=>'TEST-OTH-1','item_name'=>'Test Mouse','brand_model'=>'Fixture Model','specification'=>'USB mouse','prd_serial_number'=>'TEST-SERIAL','quantity'=>1,'purchase_date'=>'2026-10-01','purchase_from'=>'Test Vendor','present_condition'=>'Running','comments'=>'Synthetic fixture only','test_location'=>'Test room']];
echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
include __DIR__.'/../partials/edit_table.php';echo '</body></html>';
