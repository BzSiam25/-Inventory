<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/it_clearance_helper.php';
require_once __DIR__.'/it_clearance_documents_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) {
    if (isset($_GET['doc_action']) || isset($_POST['doc_action'])) {
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Session expired. Please sign in again.']);
        exit();
    }
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

ensure_clearance_documents_schema($pdo);
$_SESSION['it_clearance_csrf']??=bin2hex(random_bytes(32));

// Real-time AJAX endpoints for HR Resignation / IT Clearance Form PDF & Image uploads
$docAction = (string)($_POST['doc_action'] ?? $_GET['doc_action'] ?? '');
if ($docAction !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $serverTime = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('h:i:s A');
    try {
        if ($docAction === 'emp_lookup') {
            $emp = clearance_employee($pdo, (string)($_GET['emp_id'] ?? ''));
            $stats = clearance_documents_stats($pdo, (string)$emp['emp_id']);
            echo json_encode([
                'success' => true,
                'employee' => [
                    'emp_id' => (string)$emp['emp_id'],
                    'name' => (string)($emp['name'] ?? ''),
                    'department' => (string)($emp['department'] ?? ''),
                    'designation' => (string)($emp['designation'] ?? ''),
                    'office' => (string)($emp['office'] ?? ''),
                ],
                'stats' => $stats,
                'server_time' => $serverTime,
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }
        if ($docAction === 'list') {
            $filterEmp = trim((string)($_GET['emp_id'] ?? ''));
            $statsEmp = $filterEmp !== '' ? $filterEmp : trim((string)($_GET['stats_emp_id'] ?? ''));
            $searchQ = trim((string)($_GET['q'] ?? ''));
            echo json_encode([
                'success' => true,
                'documents' => clearance_documents_list($pdo, $filterEmp, $searchQ, 100),
                'stats' => clearance_documents_stats($pdo, $statsEmp),
                'server_time' => $serverTime,
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }
        if ($docAction === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!hash_equals($_SESSION['it_clearance_csrf'], (string)($_POST['csrf'] ?? ''))) {
                http_response_code(403);
                throw new RuntimeException('Session expired. Refresh the page and try again.');
            }
            $empId = trim((string)($_POST['emp_id'] ?? ''));
            $title = (string)($_POST['document_title'] ?? '');
            $remarks = (string)($_POST['remarks'] ?? '');
            $uploaded = clearance_document_store($pdo, $empId, $_FILES['clearance_files'] ?? [], $title, $remarks);
            $filterEmp = trim((string)($_POST['filter_emp_id'] ?? ''));
            $searchQ = trim((string)($_POST['q'] ?? ''));
            echo json_encode([
                'success' => true,
                'message' => count($uploaded) . ' clearance form file(s) uploaded successfully.',
                'uploaded' => $uploaded,
                'documents' => clearance_documents_list($pdo, $filterEmp, $searchQ, 100),
                'stats' => clearance_documents_stats($pdo, $empId),
                'server_time' => $serverTime,
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }
        if ($docAction === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!hash_equals($_SESSION['it_clearance_csrf'], (string)($_POST['csrf'] ?? ''))) {
                http_response_code(403);
                throw new RuntimeException('Session expired. Refresh the page and try again.');
            }
            $deleted = clearance_document_delete($pdo, (int)($_POST['doc_id'] ?? 0));
            $filterEmp = trim((string)($_POST['filter_emp_id'] ?? ''));
            $searchQ = trim((string)($_POST['q'] ?? ''));
            echo json_encode([
                'success' => true,
                'message' => 'Removed "' . ($deleted['original_file_name'] ?? 'document') . '".',
                'documents' => clearance_documents_list($pdo, $filterEmp, $searchQ, 100),
                'stats' => clearance_documents_stats($pdo, $filterEmp !== '' ? $filterEmp : (string)($deleted['emp_id'] ?? '')),
                'server_time' => $serverTime,
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported clearance document action.']);
        exit();
    } catch (Throwable $e) {
        if (http_response_code() < 400) {
            http_response_code(422);
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit();
    }
}

$message = "";
$alert_type = "";
$assigned_assets = [];
$searched_emp_id = "";
$emp_details = null;
$searched_employee_obj = null;

if($_SERVER['REQUEST_METHOD']==='POST'){
    $searched_emp_id=trim($_POST['emp_id']??'');
    try{
        if(($_POST['action']??'')==='release'){
            if(!hash_equals($_SESSION['it_clearance_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Session expired. Search the employee again.');
            foreach(['asset_ids','asset_versions','return_status','item_condition'] as $key)if(!is_array($_POST[$key]??null))throw new InvalidArgumentException('Invalid clearance device selection. Search the employee again.');
            $entries=[];foreach(($_POST['asset_ids']??[]) as $tag=>$id)$entries[]=['asset_id'=>(int)$id,'version'=>$_POST['asset_versions'][$tag]??'','return_status'=>$_POST['return_status'][$tag]??'','item_condition'=>$_POST['item_condition'][$tag]??''];
            $result=process_it_clearance($pdo,$searched_emp_id,$entries,$_POST);
            $message='Clearance saved: '.$result['returned'].' device(s) received into Old Stock In, '.$result['pending'].' pending, '.$result['missing'].' missing. Original purchase details and user history are preserved.';$alert_type='success';
            if($result['returned']>0){$clearanceOffice=clearance_employee($pdo,$searched_emp_id)['office'];$message.=' <a href="old_stock_in.php?company='.urlencode($clearanceOffice).'">Open Old Stock In</a>';}
        }
        if(in_array($_POST['action']??'',['search','release'],true)){
            $employee=clearance_employee($pdo,$searched_emp_id);
            $emp_details=['name'=>$employee['name'],'dept'=>$employee['department']??'','desig'=>$employee['designation']??'','office'=>$employee['office']??''];
            $searched_employee_obj=['emp_id'=>(string)$employee['emp_id'],'name'=>(string)($employee['name']??''),'department'=>(string)($employee['department']??''),'designation'=>(string)($employee['designation']??''),'office'=>(string)($employee['office']??'')];
            foreach(clearance_assets_for_employee($pdo,$employee) as $row)$assigned_assets[]=['id'=>(int)$row['id'],'version'=>internal_asset_version($row),'table'=>$row['category_display'],'purbani_serial_number'=>$row['purbani_serial_number'],'item_name'=>$row['item_name'],'brand_model'=>$row['brand_model'],'pending'=>json_decode($row['custom_fields']??'{}',true)['clearance_pending']??[]];
            if(!$assigned_assets&&$message===''){$message='No active assets are assigned to Employee ID: '.htmlspecialchars($searched_emp_id).'. You can still upload the signed HR resignation or clearance form below.';$alert_type='warning';}
        }
    }catch(Throwable $e){$message=htmlspecialchars($e->getMessage());$alert_type='danger';}
}
$initial_doc_stats = clearance_documents_stats($pdo, $searched_employee_obj['emp_id'] ?? '');
$initial_docs = clearance_documents_list($pdo, $searched_employee_obj['emp_id'] ?? '', '', 100);
$initial_server_time = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('h:i:s A');
// Calculate Stats
$total_processed = 0;
$pending_return = 0;
$completed = 0;
$active_clearance = count($assigned_assets);

try {
    $stmt_stats = $pdo->query("SELECT return_status FROM user_history");
    while ($row = $stmt_stats->fetch(PDO::FETCH_ASSOC)) {
        $total_processed++;
        if ($row['return_status'] === 'Returned to IT') {
            $completed++;
        } else {
            $pending_return++;
        }
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT Asset Clearance - Purbani IT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

        html, body {
            height: 100vh;
            overflow: hidden;
            background: #f3f6fa;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 12px;
            color: #263e5b;
            margin: 0;
            padding: 0;
            -webkit-font-smoothing: antialiased;
        }

        .clearance-notice-warning {
            position: fixed;
            top: 16px;
            right: 20px;
            z-index: 1090;
            width: min(350px, calc(100vw - 32px));
            margin: 0;
            padding: 11px 38px 11px 13px;
            border: 1px solid #b9cce7;
            border-left: 4px solid #2459ba;
            border-radius: 8px;
            background: linear-gradient(120deg, #f7faff, #eaf1fd);
            color: #193454;
            box-shadow: 0 8px 22px #19345420;
            font-size: 11.5px;
            line-height: 1.55;
        }
        .clearance-notice-warning>i { color: #2459ba; }
        .clearance-notice-warning .btn-close {
            position: absolute;
            top: 50%;
            right: 9px;
            padding: 7px;
            transform: translateY(-50%);
        }

        .main-content-resign {
            height: 100vh;
            overflow-y: auto;
            padding: 16px 20px;
            scrollbar-width: thin;
            scrollbar-color: #b4c3d7 transparent;
        }

        .main-content-resign::-webkit-scrollbar { width: 6px; }
        .main-content-resign::-webkit-scrollbar-track { background: transparent; }
        .main-content-resign::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }

        .workspace-breadcrumb {
            font-size: 10px;
            color: #62758d;
            margin-bottom: 4px;
            font-weight: 500;
        }
        .workspace-breadcrumb a {
            color: #2459ba;
            text-decoration: none;
        }
        .workspace-breadcrumb a:hover { text-decoration: underline; }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #dce4ef;
        }

        .header-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-icon-badge {
            width: 32px;
            height: 32px;
            border-radius: 7px;
            background: #e8f0fb;
            border: 1px solid #d2e0f3;
            color: #193454;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            flex-shrink: 0;
        }

        .dashboard-title {
            font-size: 19px;
            font-weight: 700;
            color: #193454;
            margin: 0 0 2px;
            letter-spacing: -0.035em;
            line-height: 1.3;
        }

        .dashboard-subtitle {
            font-size: 11px;
            color: #62758d;
            margin: 0;
            line-height: 1.45;
        }

        /* Unified Metric Strip */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            background: #ffffff;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            margin-bottom: 12px;
            overflow: hidden;
        }

        @media (max-width: 1100px) {
            .stats-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .clearance-notice-warning { top: 12px; right: 12px; }
        }

        .stat-card {
            padding: 10px 14px;
            border-right: 1px solid #e6edf5;
            display: flex;
            align-items: center;
            gap: 10px;
            background: #ffffff;
        }
        .stat-card:last-child { border-right: 0; }

        .stat-icon {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background: #eef3fa;
            border: 1px solid #dce6f2;
            color: #2c4f7c;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            flex-shrink: 0;
        }

        .stat-details h4 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: #193454;
            line-height: 1.2;
            font-variant-numeric: tabular-nums;
        }
        .stat-details p {
            margin: 1px 0 0;
            font-size: 10px;
            color: #62758d;
            font-weight: 500;
        }

        /* Card Base */
        .base-card-compact {
            background: #ffffff;
            border-radius: 8px;
            padding: 12px 14px;
            border: 1px solid #dce4ef;
            margin-bottom: 12px;
        }

        .section-label {
            padding: 0 0 8px;
            margin-bottom: 10px;
            border-bottom: 1px solid #e8eef5;
            font-weight: 600;
            font-size: 12px;
            color: #193454;
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .section-label i {
            color: #2459ba;
            font-size: 12px;
        }

        .form-label {
            font-weight: 600 !important;
            color: #4a627d !important;
            font-size: 10.5px !important;
            margin-bottom: 4px !important;
            letter-spacing: 0.01em !important;
        }

        .form-control, .form-select {
            height: 32px !important;
            border-radius: 6px !important;
            padding: 4px 10px !important;
            border: 1px solid #cfdbe8 !important;
            background-color: #fcfdff !important;
            font-size: 11.5px !important;
            color: #193454 !important;
            box-shadow: none !important;
        }
        .form-control:focus, .form-select:focus {
            border-color: #2459ba !important;
            background-color: #ffffff !important;
            box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.12) !important;
        }

        /* Search Section */
        .search-container {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .search-input {
            flex: 1;
            height: 32px !important;
        }
        .btn-search, .btn-release {
            height: 32px;
            padding: 0 14px;
            background: #2459ba;
            color: #ffffff;
            border: 1px solid #2459ba;
            border-radius: 6px;
            font-weight: 600;
            font-size: 11.5px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.15s ease, border-color 0.15s ease;
            white-space: nowrap;
        }
        .btn-search:hover, .btn-release:hover {
            background: #1b4696;
            border-color: #1b4696;
            color: #ffffff;
        }
        .btn-release:disabled {
            background: #94a3b8;
            border-color: #94a3b8;
            cursor: not-allowed;
        }

        /* Profile Section */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 10px;
            margin-bottom: 10px;
            background: #f8fafd;
            border: 1px solid #e2eaf4;
            border-radius: 7px;
        }
        .profile-avatar {
            width: 34px;
            height: 34px;
            background: #193454;
            color: #ffffff;
            border-radius: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 600;
            flex-shrink: 0;
        }
        .profile-info h3 {
            margin: 0 0 3px;
            font-size: 13px;
            font-weight: 700;
            color: #193454;
        }
        .profile-info .profile-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            font-size: 11px;
            color: #5c718a;
        }
        .profile-chip {
            background: #ffffff;
            padding: 2px 8px;
            border-radius: 4px;
            border: 1px solid #d8e2ee;
            font-size: 10.5px;
            font-weight: 500;
            color: #263e5b;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Table Styles */
        .table-responsive {
            border-radius: 7px;
            border: 1px solid #dce4ef;
            max-height: 290px;
            overflow-y: auto;
        }
        .table {
            margin-bottom: 0;
            font-size: 11.5px;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table thead th {
            background: #193454;
            color: #f4f7fc;
            position: sticky;
            top: 0;
            z-index: 10;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 9.5px;
            letter-spacing: 0.05em;
            padding: 9px 12px;
            border: 0;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
        }
        .table tbody td {
            padding: 8px 12px;
            vertical-align: middle;
            color: #263e5b;
            border-bottom: 1px solid #e9eff6;
            font-size: 11.5px;
            background: #ffffff;
        }
        .table tbody tr:nth-child(even) > td { background: #f8fafd; }
        .table tbody tr:hover > td { background-color: #edf3fc; }

        .badge-cat {
            background: #f1f5f9;
            color: #334e68;
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 10px;
            border: 1px solid #dce4ef;
        }

        .sn-chip {
            font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
            font-size: 10.5px;
            font-weight: 600;
            color: #2459ba;
            background: #edf3ff;
            border: 1px solid #d6e3fa;
            padding: 2px 7px;
            border-radius: 4px;
            display: inline-block;
        }

        .form-select-sm-compact {
            height: 29px !important;
            padding: 2px 8px !important;
            font-size: 11px !important;
            border-radius: 5px !important;
        }

        /* Signed HR Clearance Form Upload Module */
        .clearance-docs-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 8px;
            padding-bottom: 8px;
            border-bottom: 1px solid #e8eef5;
        }
        .clearance-docs-header .section-label {
            border-bottom: 0;
            padding-bottom: 0;
            margin-bottom: 0;
        }
        .live-sync-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 10.5px;
            font-weight: 500;
            color: #335c8d;
            background: #f1f6fc;
            border: 1px solid #d7e3f2;
            padding: 3px 9px;
            border-radius: 5px;
        }
        .live-sync-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #16a34a;
        }
        .clearance-drop-zone {
            border: 1px dashed #9fb3c8;
            border-radius: 7px;
            background: #f8fafd;
            padding: 14px 16px;
            text-align: center;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .clearance-drop-zone:hover,
        .clearance-drop-zone.is-dragover {
            border-color: #2459ba;
            background: #f0f6ff;
        }
        .clearance-drop-icon {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            background: #e8f0fb;
            border: 1px solid #d2e0f3;
            color: #193454;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            margin-bottom: 5px;
        }
        .doc-queue-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 8px;
            margin-top: 8px;
        }
        .doc-queue-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 8px;
            background: #ffffff;
            border: 1px solid #dce4ef;
            border-radius: 6px;
        }
        .doc-queue-thumb {
            width: 32px;
            height: 32px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
        }
        .doc-thumb-pdf { background: #fef2f2; color: #b91c1c; font-size: 13px; }
        .doc-thumb-img { background: #edf3ff; color: #2459ba; }
        .doc-queue-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .doc-queue-meta { min-width: 0; flex: 1; }
        .doc-queue-name {
            font-size: 11px;
            font-weight: 600;
            color: #193454;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .clearance-repo-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
            padding-top: 10px;
            border-top: 1px solid #e8eef5;
        }
        .clearance-scope-tabs {
            display: inline-flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        .clearance-scope-btn {
            border: 1px solid #cfdbe8;
            background: #ffffff;
            color: #4a627d;
            font-size: 11px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .clearance-scope-btn.active {
            background: #193454;
            border-color: #193454;
            color: #ffffff;
        }
        .clearance-docs-list {
            display: flex;
            flex-direction: column;
            gap: 7px;
            max-height: 380px;
            overflow-y: auto;
        }
        .doc-record-card {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 10px;
            border: 1px solid #dce4ef;
            border-radius: 7px;
            background: #ffffff;
        }
        .doc-record-card:hover {
            border-color: #b7cde8;
            background: #fafcff;
        }
        .doc-card-thumb {
            width: 46px;
            height: 46px;
            border-radius: 6px;
            border: 1px solid #dce4ef;
            background: #f8fafd;
            padding: 0;
            overflow: hidden;
            flex-shrink: 0;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .doc-card-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .doc-card-thumb-pdf {
            background: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
            font-size: 14px;
            gap: 1px;
        }
        .doc-card-thumb-pdf span {
            font-size: 9px;
            font-weight: 700;
        }
        .doc-record-info { min-width: 0; flex: 1; }
        .doc-record-title { font-size: 12px; color: #193454; }
        .doc-record-emp { font-size: 11px; margin-bottom: 2px; }
        .doc-record-meta { font-size: 10.5px; display: flex; flex-wrap: wrap; gap: 6px; }
        .doc-record-remarks {
            margin-top: 3px;
            font-size: 10.5px;
            color: #4a627d;
            background: #f8fafd;
            border-left: 2px solid #cbd5e1;
            padding: 2px 7px;
        }
        .doc-record-actions {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-shrink: 0;
        }
        .doc-empty-state {
            text-align: center;
            padding: 24px 14px;
            color: #62758d;
            background: #f8fafd;
            border: 1px dashed #cbd5e1;
            border-radius: 7px;
            font-size: 11.5px;
        }
        .doc-empty-state i {
            font-size: 20px;
            color: #94a3b8;
            margin-bottom: 5px;
            display: block;
        }
        @media (max-width: 768px) {
            .doc-record-card { flex-wrap: wrap; }
            .doc-record-actions { width: 100%; justify-content: flex-end; }
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR -->
<?php include 'sidebar.php'; ?>

<!-- MAIN CONTENT -->
<div class="col-md-9 col-lg-10 main-content-resign">
    <div>
        
        <!-- Header -->
        <div class="dashboard-header">
            <div class="header-title-group">
                <div class="header-icon-badge">
                    <i class="fa-solid fa-user-check"></i>
                </div>
                <div>
                    <div class="workspace-breadcrumb"><a href="dashboard.php">Dashboard</a> / IT Clearance</div>
                    <h1 class="dashboard-title">IT Asset Clearance</h1>
                    <p class="dashboard-subtitle">Receive cleared devices into Old Stock In while preserving original purchase details and user history.</p>
                </div>
            </div>
            <a href="user_history.php" class="btn btn-sm btn-light border" style="font-size: 11px; font-weight: 600; color: #263e5b;">
                <i class="fa-solid fa-list me-1"></i> Clearance Directory
            </a>
        </div>

        <!-- STATS CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-user-clock"></i></div>
                <div class="stat-details">
                    <h4><?= $active_clearance ?></h4>
                    <p>Loaded Devices</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-clock"></i></div>
                <div class="stat-details">
                    <h4><?= $pending_return ?></h4>
                    <p>Pending Return</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-check"></i></div>
                <div class="stat-details">
                    <h4><?= $completed ?></h4>
                    <p>Returned to IT</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-clipboard-list"></i></div>
                <div class="stat-details">
                    <h4><?= $total_processed ?></h4>
                    <p>Total Processed</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-regular fa-file-lines"></i></div>
                <div class="stat-details">
                    <h4 id="statClearanceDocs"><?= (int)$initial_doc_stats['total_docs'] ?></h4>
                    <p>Signed Forms</p>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <?php if ($alert_type === 'warning'): ?>
            <div class="alert clearance-notice-warning" role="status">
                <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i> <?= $message ?>
                <button type="button" class="btn-close" aria-label="Dismiss notification" onclick="this.parentElement.remove()"></button>
            </div>
            <?php else: ?>
            <div class="alert alert-<?= $alert_type ?> mb-3 py-2 px-3 rounded-2" style="font-size: 11.5px;">
                <i class="fa-solid fa-circle-info me-1"></i> <?= $message ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- SEARCH SECTION -->
        <div class="base-card-compact">
            <div class="section-label"><i class="fa-solid fa-magnifying-glass"></i> Employee Lookup</div>
            <form action="resign.php" method="POST">
                <input type="hidden" name="action" value="search">
                <div class="search-container">
                    <input type="text" class="form-control search-input" name="emp_id" placeholder="Enter Employee ID (e.g., 18003835)" required value="<?= htmlspecialchars($searched_emp_id) ?>">
                    <button type="submit" class="btn-search"><i class="fa-solid fa-magnifying-glass"></i> Find Assigned Assets</button>
                </div>
            </form>
        </div>

        <?php if (!empty($assigned_assets)): ?>
            <!-- EMPLOYEE PROFILE & ASSETS -->
            <div class="base-card-compact">
                <div class="profile-header">
                    <div class="profile-avatar"><i class="fa-regular fa-user"></i></div>
                    <div class="profile-info">
                        <h3><?= htmlspecialchars($emp_details['name'] ?? 'Unknown Employee') ?></h3>
                        <div class="profile-meta">
                            <span class="profile-chip"><i class="fa-regular fa-id-badge text-primary"></i> ID: <strong><?= htmlspecialchars($searched_emp_id) ?></strong></span>
                            <span class="profile-chip"><i class="fa-solid fa-building text-info"></i> Dept: <?= htmlspecialchars($emp_details['dept'] ?? 'N/A') ?></span>
                            <span class="profile-chip"><i class="fa-solid fa-briefcase text-secondary"></i> Desig: <?= htmlspecialchars($emp_details['desig'] ?? 'N/A') ?></span>
                        </div>
                    </div>
                </div>

                <form action="resign.php" method="POST" id="releaseForm">
                    <input type="hidden" name="action" value="release"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['it_clearance_csrf'])?>">
                    <input type="hidden" name="emp_id" value="<?= htmlspecialchars($searched_emp_id) ?>">
                    
                    <div class="section-label d-flex justify-content-between align-items-center mb-2">
                        <span><i class="fa-solid fa-boxes-stacked text-primary"></i> Assigned Assets</span>
                        <span class="badge bg-primary px-2 py-0.5 rounded-pill" style="font-size: 0.72rem; font-weight: 600;"><?= count($assigned_assets) ?> Items</span>
                    </div>
                    
                    <div class="table-responsive mb-3">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 12%;">Category</th>
                                    <th style="width: 20%;">Purbani Serial No</th>
                                    <th style="width: 38%;">Item Details</th>
                                    <th style="width: 15%;">Return Status</th>
                                    <th style="width: 15%;">Condition</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assigned_assets as $asset): ?>
                                    <tr>
                                        <td><span class="badge-cat"><?= strtoupper(htmlspecialchars($asset['table'])) ?></span></td>
                                        <td><span class="sn-chip"><?= htmlspecialchars($asset['purbani_serial_number']) ?></span></td>
                                        <td>
                                            <div class="fw-bold text-dark" style="font-size: 0.82rem;"><?= htmlspecialchars($asset['item_name']) ?></div>
                                            <small class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($asset['brand_model']) ?></small>
                                        </td>
                                        <td>
                                            <select name="return_status[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm-compact">
                                                <option value="Returned to IT" <?=($asset['pending']['return_status']??'')==='Returned to IT'?'selected':''?>>Returned to IT</option>
                                                <option value="Missing" <?=($asset['pending']['return_status']??'')==='Missing'?'selected':''?>>Missing</option>
                                                <option value="Pending" <?=($asset['pending']['return_status']??'')==='Pending'?'selected':''?>>Pending</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="item_condition[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm-compact">
                                                <option value="Good" <?=($asset['pending']['item_condition']??'')==='Good'?'selected':''?>>Good</option>
                                                <option value="Minor Wear" <?=($asset['pending']['item_condition']??'')==='Minor Wear'?'selected':''?>>Minor Wear</option>
                                                <option value="Damaged" <?=($asset['pending']['item_condition']??'')==='Damaged'?'selected':''?>>Damaged</option>
                                                <option value="Scrap" <?=($asset['pending']['item_condition']??'')==='Scrap'?'selected':''?>>Scrap</option>
                                            </select>
                                        </td>
                                        <input type="hidden" name="asset_ids[<?=htmlspecialchars($asset['purbani_serial_number'])?>]" value="<?=(int)$asset['id']?>"><input type="hidden" name="asset_versions[<?=htmlspecialchars($asset['purbani_serial_number'])?>]" value="<?=htmlspecialchars($asset['version'])?>">
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Resign Date</label>
                            <input type="date" name="resign_date" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Last Working Date</label>
                            <input type="date" name="last_working_date" class="form-control" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-3"><div class="col-md-6"><label class="form-label">IT receiving date</label><input type="date" name="received_date" class="form-control" value="<?=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d')?>" max="<?=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d')?>" required></div><div class="col-md-6"><label class="form-label">Old Stock location</label><input name="stock_location" class="form-control" maxlength="150" value="IT Store" required></div></div>
                    <p class="small text-muted">Only <strong>Returned to IT</strong> devices enter Old Stock In with an <strong>IT Clearance</strong> tag. Pending/Missing devices stay with their current user. Damaged/Scrap devices are held Under Repair.</p>
                    <div class="text-end border-top pt-2">
                        <button type="submit" class="btn-release" onclick="return confirm('Save clearance? Only devices marked Returned to IT will move to Old Stock In.');">
                            <i class="fa-solid fa-clipboard-check"></i> Save Clearance &amp; Receive Returns
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- REAL-TIME HR RESIGNATION / SIGNED CLEARANCE FORM UPLOAD MODULE -->
        <div class="base-card-compact" id="clearanceDocsModule">
            <div class="clearance-docs-header">
                <div class="section-label m-0 flex-grow-1">
                    <i class="fa-regular fa-file-pdf"></i>
                    Signed HR Resignation &amp; Clearance Forms
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="live-sync-pill" role="status">
                        <span class="live-sync-dot"></span>
                        <span id="clearanceLiveStatus">Synced <?= htmlspecialchars($initial_server_time) ?></span>
                    </span>
                    <button type="button" class="btn btn-sm btn-light border" id="clearanceDocRefreshBtn" title="Refresh list" style="height:28px;padding:0 8px;font-size:11px;">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                </div>
            </div>

            <p class="text-muted mb-2" style="font-size: 11px;">
                Attach the signed HR resignation or clearance sheet (PDF, JPG, PNG, WEBP) against the employee ID for permanent audit storage.
            </p>

            <div id="clearanceDocFeedback" class="d-none" role="alert"></div>

            <form id="clearanceDocUploadForm" enctype="multipart/form-data" novalidate>
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label" for="clearanceDocEmpId">Employee ID <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <input type="text" inputmode="numeric" class="form-control" id="clearanceDocEmpId" name="emp_id" placeholder="e.g., 12000130" value="<?= htmlspecialchars($searched_employee_obj['emp_id'] ?? '') ?>" autocomplete="off" required>
                            <button type="button" class="btn btn-outline-primary" id="clearanceDocLookupBtn">
                                <i class="fa-solid fa-user-check"></i> Verify
                            </button>
                        </div>
                        <div id="clearanceDocEmpStatus" class="form-text text-muted">Enter Employee ID to attach signed clearance form(s).</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="clearanceDocTitle">Document Title</label>
                        <input type="text" class="form-control" id="clearanceDocTitle" name="document_title" maxlength="200" value="HR Resignation / Clearance Form" placeholder="e.g., HR Signed Clearance Form">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="clearanceDocRemarks">Signatures / Remarks <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="text" class="form-control" id="clearanceDocRemarks" name="remarks" maxlength="1000" placeholder="e.g., Signed by HR, Accounts, Admin &amp; IT">
                    </div>
                </div>

                <div id="clearanceDocEmpPreview" class="p-2 px-3 rounded-2 bg-light border mb-2" hidden></div>

                <div id="clearanceDropZone" class="clearance-drop-zone mb-2" role="button" tabindex="0" aria-label="Upload signed clearance form PDF or images">
                    <input type="file" id="clearanceFileInput" name="clearance_files[]" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" multiple hidden>
                    <div class="clearance-drop-icon"><i class="fa-solid fa-upload"></i></div>
                    <div class="fw-semibold" style="font-size: 12px; color: #193454;">Drop signed clearance file(s) here or click to select</div>
                    <div class="text-muted" style="font-size: 10.5px;">PDF, JPG, PNG, WEBP · Up to 10 files · Max 20 MB per file</div>
                </div>

                <div id="clearanceFileQueue" class="doc-queue-grid mb-2" hidden></div>

                <div id="clearanceUploadProgressWrap" class="mb-2" hidden>
                    <div class="d-flex justify-content-between small text-primary fw-semibold mb-1">
                        <span id="clearanceUploadProgressLabel">Uploading…</span>
                    </div>
                    <div class="progress" style="height: 7px;">
                        <div id="clearanceUploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mb-2">
                    <button type="submit" id="clearanceUploadBtn" class="btn-release" disabled>
                        <i class="fa-solid fa-upload"></i> Upload Signed Form
                    </button>
                </div>
            </form>

            <!-- Live Uploaded Clearance Forms List -->
            <div class="clearance-repo-toolbar">
                <div class="clearance-scope-tabs" role="tablist" aria-label="Filter clearance forms">
                    <button type="button" class="clearance-scope-btn" id="clearanceTabEmployee" hidden aria-pressed="false">
                        <i class="fa-regular fa-user"></i>
                        <span class="tab-emp-label">Selected Employee</span>
                        <span class="badge bg-primary rounded-pill" id="clearanceEmpTabCount"><?= (int)$initial_doc_stats['employee_doc_count'] ?></span>
                    </button>
                    <button type="button" class="clearance-scope-btn active" id="clearanceTabAll" aria-pressed="true">
                        <i class="fa-solid fa-folder-open"></i>
                        <span>All Signed Forms</span>
                        <span class="badge bg-secondary rounded-pill" id="clearanceAllTabCount"><?= (int)$initial_doc_stats['total_docs'] ?></span>
                    </button>
                </div>
                <div style="min-width: 220px; flex: 0 1 280px;">
                    <input type="search" id="clearanceDocSearch" class="form-control" placeholder="Filter by Emp ID, name, file, remarks...">
                </div>
            </div>

            <div id="clearanceDocsList" class="clearance-docs-list"></div>
        </div>
    </div>
</div>
</div>
</div>

<!-- Inline PDF & Image Preview Modal -->
<div class="modal fade" id="clearancePreviewModal" tabindex="-1" aria-labelledby="clearancePreviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-2 px-3 bg-light">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="clearancePreviewTitle" style="font-size: 0.95rem;">Clearance Form Preview</h5>
                    <div id="clearancePreviewMeta" class="small text-muted" style="font-size: 0.74rem;"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="clearancePreviewBody"></div>
            <div class="modal-footer py-2 px-3 bg-light">
                <a href="#" id="clearancePreviewOpenBtn" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Open in New Tab
                </a>
                <a href="#" id="clearancePreviewDownloadBtn" class="btn btn-sm btn-primary">
                    <i class="fa-solid fa-download me-1"></i> Download File
                </a>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.itClearanceDocsConfig = <?= json_encode([
    'csrf' => $_SESSION['it_clearance_csrf'],
    'initialEmployee' => $searched_employee_obj,
    'initialDocs' => $initial_docs,
    'initialStats' => $initial_doc_stats,
    'serverTime' => $initial_server_time,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="js/it_clearance_docs.js?v=<?= filemtime(__DIR__ . '/js/it_clearance_docs.js') ?>"></script>
</body>
</html>