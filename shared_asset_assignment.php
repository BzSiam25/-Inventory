<?php
// This module has been retired at the user's request.
require __DIR__.'/retired_shared_module.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) { require_once __DIR__ . '/login_required.php'; inventory_login_required(); }
require __DIR__.'/config.php';
require __DIR__.'/shared_asset_assignment_helper.php';
$companies=get_factory_names();
$super=is_super_admin();
$company=$super?trim($_GET['company']??($_POST['company']??'HO')):get_user_company();
if (!isset($companies[$company]) || !check_company_access($company)) { http_response_code(403); exit('Company access denied.'); }
$_SESSION['shared_assignment_csrf'] ??= bin2hex(random_bytes(32));
$error='';
$custom_columns=get_custom_columns($pdo,'shared_asset_assignment',$company);
$base_columns=['select'=>'Select','product'=>'Product','category'=>'Category','target'=>'Purchased for','tag'=>'Purbani serial','hardware'=>'Hardware serial','requisition'=>'Requisition','details'=>'Details'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!hash_equals($_SESSION['shared_assignment_csrf'],$_POST['csrf']??'')) throw new RuntimeException('Session expired. Refresh and try again.');
        if (isset($_POST['column_action'])) {
            if (!$super && !is_company_admin()) throw new RuntimeException('Only company administrators can manage columns.');
            if ($_POST['column_action']==='add') {
                $label=trim($_POST['column_label']??'');$type=$_POST['column_type']??'text';$after=$_POST['column_after']??'';
                $anchors=array_merge(['__first__'],array_keys($base_columns),array_column($custom_columns,'column_name'));
                if(!$label || strlen($label)>100 || !in_array($type,['text','number','date'],true) || !in_array($after,$anchors,true))throw new RuntimeException('Enter a label, type and valid column position.');
                $key='sa_'.trim(preg_replace('/[^a-z0-9]+/','_',strtolower($label)),'_');
                if($key==='sa_')throw new RuntimeException('Use letters or numbers in the column label.');
                foreach($custom_columns as $column)if($column['column_name']===$key)throw new RuntimeException('This column already exists.');
                $pdo->prepare('INSERT INTO custom_columns (category_slug,company_code,column_name,label,data_type,position_after) VALUES (?,?,?,?,?,?)')->execute(['shared_asset_assignment',$company,$key,$label,$type,$after]);
            } elseif($_POST['column_action']==='delete') {
                $key=$_POST['column_key']??'';$found=null;foreach($custom_columns as $column)if($column['column_name']===$key)$found=$column;
                if(!$found)throw new RuntimeException('Column not found.');
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE custom_columns SET position_after=? WHERE category_slug=? AND company_code=? AND position_after=?')->execute([$found['position_after'],'shared_asset_assignment',$company,$key]);
                    $pdo->prepare('DELETE FROM custom_columns WHERE category_slug=? AND company_code=? AND column_name=?')->execute(['shared_asset_assignment',$company,$key]);
                    $pdo->prepare('UPDATE assets SET custom_fields=JSON_REMOVE(custom_fields,?) WHERE company_code=? AND JSON_VALID(custom_fields)')->execute(['$.shared_assignment_fields.'.$key,$company]);
                    $pdo->commit();
                }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
            } else throw new RuntimeException('Unknown column action.');
            $_SESSION['shared_assignment_message']='Column updated.';
            header('Location: shared_asset_assignment.php?company='.urlencode($company));exit;
        }
        $count=assign_stock_to_shared_target($pdo,$_POST['stock_ids']??[],['scope'=>$_POST['scope']??'','company'=>$company,'department'=>$_POST['department']??'','section'=>$_POST['section']??'','room'=>$_POST['room']??'','custom_values'=>$_POST['custom_values']??[]]);
        $_SESSION['shared_assignment_message']=$count.' unit(s) assigned successfully.';
        header('Location: shared_asset_assignment.php?company='.urlencode($company)); exit;
    } catch (Throwable $e) { $error=$e->getMessage(); }
}
$stmt=$pdo->prepare("SELECT s.id,s.brand_model,s.purbani_serial_number,s.prd_serial_number,s.requisition_id,s.details_status,p.product_name,p.category,ri.required_for FROM stock_in s JOIN stock_catalog p ON p.id=s.product_id JOIN requisition_items ri ON ri.id=s.requisition_item_id AND ri.requisition_id=s.requisition_id WHERE s.company_code=? AND s.quantity=1 AND s.details_status='completed' AND TRIM(COALESCE(s.purbani_serial_number,''))<>'' AND TRIM(COALESCE(s.prd_serial_number,''))<>'' AND (s.present_status IN ('In Stock','Available') OR s.present_status IS NULL OR s.present_status='') ORDER BY s.id DESC");
$stmt->execute([$company]);$stock=array_values(array_filter($stmt->fetchAll(PDO::FETCH_ASSOC),function($unit){return requisition_is_shared_target($unit['required_for']);}));
$mapping=[];
$dept_query=$pdo->prepare("SELECT DISTINCT department,section FROM employee_info WHERE (company=? OR company=?) AND TRIM(COALESCE(department,''))<>'' ORDER BY department,section");
$dept_query->execute([$company,$companies[$company]]);
foreach($dept_query->fetchAll(PDO::FETCH_ASSOC) as $record){$mapping[trim($record['department'])][] = trim($record['section']??'');}
function shared_h($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
$display_columns=apply_custom_column_positions(array_merge(array_keys($base_columns),array_column($custom_columns,'column_name')),$custom_columns);
$custom_by_key=[];foreach($custom_columns as $column)$custom_by_key[$column['column_name']]=$column;
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Assign Assets</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet"><link href="css/shared_asset_assignment.css?v=20261029-1" rel="stylesheet"></head><body>
<div class="container-fluid p-0"><div class="row g-0"><?php include 'sidebar.php'; ?><main class="col-md-9 col-lg-10 shared-assignment-page">
<header class="assignment-page-header"><div><nav aria-label="Breadcrumb"><a href="dashboard.php">Companies</a><span>/</span><a href="view_details.php?company=<?=urlencode($company)?>"><?=shared_h($companies[$company])?></a></nav><h1>Assign to Department / Office</h1><p>Select ready devices and assign them for shared use.</p></div><a href="view_details.php?company=<?=urlencode($company)?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Inventory</a></header>
<?php if($error):?><div class="alert alert-danger" role="alert"><?=shared_h($error)?></div><?php endif;?>
<?php if(!empty($_SESSION['shared_assignment_message'])):?><div class="alert alert-success" role="status"><?=shared_h($_SESSION['shared_assignment_message'])?></div><?php unset($_SESSION['shared_assignment_message']);endif;?>
<section class="assignment-context" aria-label="Assignment overview"><div class="assignment-context-office"><span class="assignment-context-icon"><i class="fas fa-building" aria-hidden="true"></i></span><div><small>OFFICE</small><strong><?=shared_h($companies[$company])?> <span><?=shared_h($company)?></span></strong></div></div><div class="assignment-ready"><strong><?=count($stock)?></strong><div><b>Ready to Assign</b><small>Devices with complete details</small></div></div><a href="shared_assets.php?company=<?=urlencode($company)?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-list-check" aria-hidden="true"></i> View Assigned Assets <span aria-hidden="true">→</span></a></section>
<?php if($super||is_company_admin()):?>
<details class="assignment-column-manager mb-3"><summary><span><i class="fas fa-table-columns" aria-hidden="true"></i> Customize Table Columns</span><small>Add, reorder or remove extra fields</small></summary>
<form method="post" class="row g-2 mt-1"><input type="hidden" name="csrf" value="<?=shared_h($_SESSION['shared_assignment_csrf'])?>"><input type="hidden" name="company" value="<?=shared_h($company)?>"><input type="hidden" name="column_action" value="add">
<div class="col-md-4"><label>Column name<input name="column_label" class="form-control" maxlength="100" required></label></div>
<div class="col-md-2"><label>Type<select name="column_type" class="form-select"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option></select></label></div>
<div class="col-md-4"><label>Position<select name="column_after" class="form-select"><option value="__first__">Before first column</option><?php foreach($display_columns as $key):?><option value="<?=shared_h($key)?>">After <?=shared_h($base_columns[$key]??$custom_by_key[$key]['label'])?></option><?php endforeach;?></select></label></div><div class="col-md-2 align-self-end"><button class="btn btn-primary btn-sm">Add column</button></div></form>
<?php if($custom_columns):?><form method="post" class="d-flex gap-2 mt-3" onsubmit="return confirm('Delete this custom column and its saved assignment values?')"><input type="hidden" name="csrf" value="<?=shared_h($_SESSION['shared_assignment_csrf'])?>"><input type="hidden" name="company" value="<?=shared_h($company)?>"><input type="hidden" name="column_action" value="delete"><select name="column_key" class="form-select" aria-label="Column to delete"><?php foreach($custom_columns as $column):?><option value="<?=shared_h($column['column_name'])?>"><?=shared_h($column['label'])?></option><?php endforeach;?></select><button class="btn btn-outline-danger btn-sm">Delete column</button></form><?php endif;?></details><?php endif;?>
<form method="post" id="sharedAssignmentForm"><input type="hidden" name="csrf" value="<?=shared_h($_SESSION['shared_assignment_csrf'])?>"><input type="hidden" name="company" value="<?=shared_h($company)?>">
<div class="assignment-section-title"><span>01</span><strong>Choose the destination</strong><small>Where will these assets be used?</small></div>
<p id="assignmentAutofillStatus" role="status" class="assignment-autofill-status">Select a stock unit below to fill its original purchase destination automatically.</p>
<section class="assignment-target row g-2 mb-3"><div class="col-md-3"><label for="scope">Assign to</label><select id="scope" name="scope" class="form-select"><option value="department">Department</option><option value="office"><?=$company==='HO'?'Head Office All':'Whole Office / Company'?></option></select></div>
<div class="col-md-3"><label for="department">Department</label><select id="department" name="department" class="form-select" required><option value="">Select department</option><?php foreach($mapping as $name=>$sections):?><option><?=shared_h($name)?></option><?php endforeach;?></select></div>
<div class="col-md-3"><label for="section">Section (optional)</label><select id="section" name="section" class="form-select"><option value="">Select department first</option></select></div>
<div class="col-md-3"><label for="room">Location / Room (optional)</label><input id="room" name="room" class="form-control" maxlength="150"></div></section>
<div class="assignment-stock-tools d-flex justify-content-between gap-2 mb-2"><div class="assignment-section-title"><span>02</span><strong>Choose stock units</strong></div><label class="assignment-search" for="stockFilter"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="stockFilter" class="form-control" placeholder="Filter name, category or serial…"></label></div>
<?php include __DIR__.'/shared_assignment_table.php'; ?>
<footer class="assignment-footer d-flex justify-content-between align-items-center mt-3"><div><strong id="assignmentSelectedCount" role="status">0 units selected</strong><a href="pending_details.php">Complete pending details</a></div><button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-arrow-right me-1" aria-hidden="true"></i> Assign selected units</button></footer></form>
<p class="mt-3 text-secondary">Only department / office requisition stock is listed. Assigned assets appear in the company’s product view; Stock Out records the shared destination.</p>
</main></div></div>
<script>const sectionMap=<?=json_encode($mapping,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const scope=document.getElementById('scope'),dept=document.getElementById('department'),sec=document.getElementById('section');
dept.addEventListener('change',()=>{sec.replaceChildren(new Option('Select section',''));const values=[...new Set(sectionMap[dept.value]||[])].filter(Boolean);values.forEach(v=>sec.add(new Option(v,v)));if(values.length===1)sec.value=values[0];});
scope.addEventListener('change',()=>{const office=scope.value==='office';dept.disabled=office;dept.required=!office;sec.disabled=office;});
document.getElementById('stockFilter').addEventListener('input',function(){document.querySelectorAll('tbody tr').forEach(row=>row.hidden=!row.textContent.toLowerCase().includes(this.value.toLowerCase()));});
document.getElementById('sharedAssignmentForm').addEventListener('submit',e=>{if(!document.querySelector('[name="stock_ids[]"]:checked')){e.preventDefault();alert('Select at least one available stock unit.');}});
document.getElementById('sharedAssignmentForm').addEventListener('change',()=>{const count=document.querySelectorAll('[name="stock_ids[]"]:checked').length;document.getElementById('assignmentSelectedCount').textContent=count+' unit'+(count===1?'':'s')+' selected';});
document.getElementById('sharedAssignmentForm').addEventListener('change',event=>{
if(event.target.name!=='stock_ids[]'||!event.target.checked)return;
const selected=event.target.closest('tr'),destination=JSON.parse(selected.dataset.destination);
const signature=JSON.stringify(destination);let removed=0;
document.querySelectorAll('[name="stock_ids[]"]:checked').forEach(box=>{if(JSON.stringify(JSON.parse(box.closest('tr').dataset.destination))!==signature){box.checked=false;removed++;}});
scope.value=destination.scope;scope.dispatchEvent(new Event('change'));
if(destination.department&&!Array.from(dept.options).some(o=>o.value===destination.department))dept.add(new Option(destination.department,destination.department));
dept.value=destination.department;dept.dispatchEvent(new Event('change'));
if(destination.section&&!Array.from(sec.options).some(o=>o.value===destination.section))sec.add(new Option(destination.section,destination.section));
sec.value=destination.section;document.getElementById('room').value=destination.room;
document.getElementById('assignmentAutofillStatus').textContent='Purchase destination filled automatically.'+(removed?' Units for a different destination were deselected. Assign each destination separately.':'');
const count=document.querySelectorAll('[name="stock_ids[]"]:checked').length;document.getElementById('assignmentSelectedCount').textContent=count+' unit'+(count===1?'':'s')+' selected';
});
</script><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script></body></html>
