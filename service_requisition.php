<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) { require_once __DIR__ . '/login_required.php'; inventory_login_required(); }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/service_requisition_helper.php';
ensure_service_requisition_schema($pdo);
$_SESSION['service_requisition_csrf'] ??= bin2hex(random_bytes(32));
$companies = get_factory_names();
$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$company = trim((string) ($_GET['company'] ?? get_user_company() ?: 'HO'));
$message = '';

if (isset($_GET['lookup'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        service_requisition_company($company);
        $term = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($term) > 150) throw new InvalidArgumentException('Search within 150 characters.');
        if ($_GET['lookup'] === 'assets') {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
            $query = $pdo->prepare("SELECT a.id,a.item_name,a.brand_model,a.purbani_serial_number,a.prd_serial_number,a.emp_id,
                (SELECT e.name FROM employee_info e WHERE e.emp_id=a.emp_id LIMIT 1) employee_name
                FROM assets a WHERE a.company_code=? AND COALESCE(a.delete_flag,0)=0 AND COALESCE(a.scrap_flag,0)=0
                AND (a.item_name LIKE ? ESCAPE '!' OR a.brand_model LIKE ? ESCAPE '!' OR a.purbani_serial_number LIKE ? ESCAPE '!' OR a.prd_serial_number LIKE ? ESCAPE '!')
                ORDER BY a.id DESC LIMIT 50");
            $query->execute([$company, $like, $like, $like, $like]);
            echo json_encode(['success'=>true,'assets'=>$query->fetchAll(PDO::FETCH_ASSOC)], JSON_HEX_TAG | JSON_HEX_AMP);
        } elseif (in_array($_GET['lookup'], ['employee','employee_assets'], true)) {
            if ($term === '') throw new InvalidArgumentException('Enter an employee ID.');
            $query = $pdo->prepare('SELECT emp_id,name,designation,department,section,date_of_joining FROM employee_info WHERE emp_id=? AND (company=? OR company=?) LIMIT 1');
            $query->execute([$term, $company, $companies[$company]]);
            $employee = $query->fetch(PDO::FETCH_ASSOC);
            if (!$employee) throw new InvalidArgumentException('Employee not found in this company. You can enter the requester details manually.');
            $response = ['success'=>true,'employee'=>$employee];
            if ($_GET['lookup'] === 'employee_assets') {
                $response['assets'] = service_requisition_employee_assets($pdo, $term, $company);
            }
            echo json_encode($response, JSON_HEX_TAG | JSON_HEX_AMP);
        } else throw new InvalidArgumentException('Unknown lookup.');
    } catch (Throwable $error) {
        http_response_code(422);
        echo json_encode(['success'=>false,'message'=>$error instanceof PDOException ? 'Could not load records. Please try again.' : $error->getMessage()]);
    }
    exit;
}

$request = [
    'company_code'=>$company,'req_date'=>date('Y-m-d'),'emp_join_date'=>'','emp_status'=>'Old',
    'requested_by'=>$_SESSION['name'] ?? '', 'emp_id'=>(string) ($_SESSION['emp_id'] ?? ''),
    'designation'=>'','department'=>'','section'=>'','required_type'=>'Hardware','other_type'=>'',
    'submission_token'=>bin2hex(random_bytes(32)),'version'=>1,'items'=>[]
];
try {
    if (!empty($_GET['req_id'])) {
        $request = get_service_requisition($pdo, trim((string) $_GET['req_id']));
        if (!can_edit_service_requisition($request)) throw new RuntimeException('You do not have permission to edit this request.');
        $company = $request['company_code'];
    }
    service_requisition_company($company);
} catch (Throwable $error) {
    http_response_code(403);
    exit(htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['service_requisition_csrf'], (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Session expired. Reload before saving.');
        if (($_POST['action'] ?? '') === 'delete') {
            $pdo->beginTransaction();
            $saved = get_service_requisition($pdo, trim((string) ($_POST['requisition_id'] ?? '')), true);
            if (!can_edit_service_requisition($saved)) throw new RuntimeException('You cannot delete this request.');
            $pdo->prepare('UPDATE service_requisitions SET archived_at=CURRENT_TIMESTAMP WHERE id=? AND archived_at IS NULL')->execute([$saved['id']]);
            $pdo->commit();
            $_SESSION['flash_success'] = 'Service requisition archived.';
            header('Location: requisition_history.php?category=service'); exit;
        }
        $number = save_service_requisition($pdo, $_POST);
        header('Location: print_service_req.php?req_id=' . urlencode($number), true, 303); exit;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = $error instanceof PDOException ? 'Could not save this request. Please try again.' : $error->getMessage();
        $request = array_merge($request, $_POST);
    }
}
$h = static fn($value) => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Service Requisition | IT Workspace</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="css/dashboard.css"><link rel="stylesheet" href="css/service_requisition.css?v=20261230-2">
</head><body class="service-requisition-page"><div class="container-fluid p-0"><div class="row g-0 service-layout">
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10 service-main"><div class="service-workspace">
<header class="service-heading"><button type="button" class="btn btn-sm btn-outline-primary service-mobile-menu" id="sidebarToggle" aria-label="Open menu">☰</button><div><h1><i class="fas fa-screwdriver-wrench"></i> Service Requisition</h1><p>Request device servicing, repair or replacement work.</p></div><a class="btn btn-sm btn-outline-primary" href="requisition_history.php">Requisition History</a></header>
<?php if ($message): ?><div class="alert alert-danger" role="alert"><?= $h($message) ?></div><?php endif; ?>
<form method="post" id="serviceRequestForm">
<input type="hidden" name="csrf" value="<?= $h($_SESSION['service_requisition_csrf']) ?>">
<input type="hidden" name="submission_token" value="<?= $h($request['submission_token']) ?>">
<input type="hidden" name="requisition_id" value="<?= $h($request['requisition_id'] ?? '') ?>">
<input type="hidden" name="version" value="<?= $h($request['version']) ?>">
<section class="service-panel"><h2>Section 1 — Requester Details</h2>
<?php if (!empty($request['requisition_id'])): ?><p class="service-number"><?= $h($request['requisition_id']) ?></p><?php endif; ?>
<div class="service-fields">
<label>Company <span>*</span><select name="company_code" id="serviceCompany" required <?= !empty($request['requisition_id']) ? 'disabled' : '' ?>><?php foreach ($companies as $code=>$name): if (!check_company_access($code)) continue; ?><option value="<?= $h($code) ?>" <?= $request['company_code'] === $code ? 'selected' : '' ?>><?= $h($name . ' (' . $code . ')') ?></option><?php endforeach; ?></select></label>
<?php if (!empty($request['requisition_id'])): ?><input type="hidden" name="company_code" value="<?= $h($request['company_code']) ?>"><?php endif; ?>
<label>Requisition date <span>*</span><input type="date" name="req_date" required max="<?= date('Y-m-d') ?>" value="<?= $h($request['req_date']) ?>"></label>
<label>Join date<input type="date" name="emp_join_date" value="<?= $h($request['emp_join_date']) ?>"></label>
<label>Employee status <span>*</span><select name="emp_status" required><?php foreach (['New','Old'] as $value): ?><option <?= $request['emp_status'] === $value ? 'selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label>
<label>Employee ID<div class="service-inline"><input name="emp_id" maxlength="50" value="<?= $h($request['emp_id']) ?>"><button type="button" id="serviceFindEmployee" class="btn btn-sm btn-outline-primary">Find</button></div></label>
<?php foreach (['requested_by'=>'Requested by','designation'=>'Designation','department'=>'Department','section'=>'Section'] as $key=>$label): ?><label><?= $label ?><?= in_array($key,['requested_by','department'],true) ? ' <span>*</span>' : '' ?><input name="<?= $key ?>" maxlength="150" value="<?= $h($request[$key]) ?>" <?= in_array($key,['requested_by','department'],true) ? 'required' : '' ?>></label><?php endforeach; ?>
<label>Required type <span>*</span><select name="required_type" id="serviceRequiredType" required><?php foreach (['Hardware','Computer','Laptop','CCTV','Email','Internet','Software','Others'] as $value): ?><option <?= $request['required_type'] === $value ? 'selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label>
<label id="serviceOtherType">Other type<input name="other_type" maxlength="150" value="<?= $h($request['other_type']) ?>"></label>
</div><p id="serviceLookupMessage" class="service-hint" role="status"></p></section>
<section class="service-panel"><div class="service-section-heading"><h2>Section 2 — Service Details</h2><button class="btn btn-sm btn-outline-primary" type="button" id="serviceAddItem">+ Add Item</button></div><p class="service-hint">Enter the device user’s employee ID to choose from their assigned devices, or search by name or serial. Describe the service needed in Purpose / Reason.</p><div id="serviceItems"></div></section>
<footer class="service-footer"><a href="requisition_history.php" class="btn btn-sm btn-outline-secondary">Cancel</a><button class="btn btn-sm btn-primary" type="submit">Save &amp; Print</button></footer>
</form></div></main></div></div>
<script id="serviceInitialItems" type="application/json"><?= json_encode(array_values(is_array($request['items'] ?? null) ? $request['items'] : []), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script><script src="js/service_requisition.js?v=20261230-7"></script>
</body></html>
