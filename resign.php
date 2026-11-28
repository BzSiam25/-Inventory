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
    header("Location: login.php");
    exit();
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
            if(!$assigned_assets&&$message===''){$message='No active assigned assets found for Employee ID: '.htmlspecialchars($searched_emp_id).'. You can still upload their signed HR resignation / clearance form below.';$alert_type='warning';}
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
            background: #F8FAFC;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            color: #334155;
            margin: 0;
            padding: 0;
        }

        .main-content-resign {
            height: 100vh;
            overflow-y: auto;
            padding: 1.25rem 1.5rem;
        }

        .main-content-resign::-webkit-scrollbar {
            width: 6px;
        }
        .main-content-resign::-webkit-scrollbar-track {
            background: #F1F5F9;
        }
        .main-content-resign::-webkit-scrollbar-thumb {
            background: #CBD5E1;
            border-radius: 4px;
        }
        .main-content-resign::-webkit-scrollbar-thumb:hover {
            background: #94A3B8;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #E2E8F0;
        }

        .header-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-icon-badge {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            box-shadow: 0 3px 8px rgba(37,99,235,0.22);
        }

        .dashboard-title {
            font-size: 1.15rem;
            font-weight: 700;
            color: #0F172A;
            margin: 0;
            letter-spacing: -0.01em;
        }

        .dashboard-subtitle {
            font-size: 0.78rem;
            color: #64748B;
            margin: 0;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .stat-card {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            border-color: #CBD5E1;
        }
        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .stat-icon.blue { background: #EFF6FF; color: #2563EB; }
        .stat-icon.orange { background: #FFF7ED; color: #EA580C; }
        .stat-icon.green { background: #F0FDF4; color: #16A34A; }
        .stat-icon.purple { background: #FAF5FF; color: #9333EA; }
        .stat-icon.teal { background: #ECFEFF; color: #0891B2; }
        .stat-details h4 { margin: 0; font-size: 1.25rem; font-weight: 700; color: #0F172A; line-height: 1.2; }
        .stat-details p { margin: 0; font-size: 0.72rem; color: #64748B; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; }

        /* Card Base */
        .base-card-compact {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 1rem 1.25rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
            margin-bottom: 1rem;
        }

        .section-label {
            background: #F8FAFC;
            padding: 5px 10px;
            border-left: 3px solid #3B82F6;
            font-weight: 700;
            margin-bottom: 10px;
            font-size: 0.78rem;
            color: #0F172A;
            border-radius: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .form-label {
            font-weight: 600 !important;
            color: #475569 !important;
            font-size: 0.74rem !important;
            margin-bottom: 3px !important;
            text-transform: uppercase !important;
            letter-spacing: 0.3px !important;
        }

        .form-control, .form-select {
            height: 35px !important;
            border-radius: 6px !important;
            padding: 0.35rem 0.65rem !important;
            border: 1px solid #CBD5E1 !important;
            background-color: #FFFFFF !important;
            font-size: 0.82rem !important;
            color: #0F172A !important;
        }
        .form-control:focus, .form-select:focus {
            border-color: #3B82F6 !important;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15) !important;
        }

        /* Search Section */
        .search-container {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .search-input {
            flex: 1;
            height: 36px !important;
            border: 1px solid #CBD5E1 !important;
            border-radius: 6px !important;
            font-size: 0.82rem !important;
            padding: 0.35rem 0.75rem !important;
        }
        .btn-search {
            height: 36px;
            padding: 0 16px;
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #FFFFFF;
            border: none;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.82rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.2);
        }
        .btn-search:hover {
            background: linear-gradient(135deg, #2563EB, #1D4ED8);
            color: #FFFFFF;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
        }

        /* Profile Section */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 14px;
            padding-bottom: 0.75rem;
            margin-bottom: 0.75rem;
            border-bottom: 1px solid #F1F5F9;
        }
        .profile-avatar {
            width: 38px;
            height: 38px;
            background: #EEF2FF;
            color: #4F46E5;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        .profile-info h3 {
            margin: 0 0 2px;
            font-size: 0.95rem;
            font-weight: 700;
            color: #0F172A;
        }
        .profile-info .profile-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 0.78rem;
            color: #64748B;
        }
        .profile-chip {
            background: #F1F5F9;
            padding: 2px 8px;
            border-radius: 4px;
            border: 1px solid #E2E8F0;
            font-size: 0.74rem;
            font-weight: 500;
            color: #334155;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        /* Table Styles */
        .table-responsive {
            border-radius: 8px;
            border: 1px solid #E2E8F0;
            max-height: 280px;
            overflow-y: auto;
        }
        .table {
            margin-bottom: 0;
            font-size: 0.82rem;
        }
        .table thead th {
            background: #0F172A;
            color: #FFFFFF;
            position: sticky;
            top: 0;
            z-index: 10;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.72rem;
            letter-spacing: 0.5px;
            padding: 7px 10px;
            border-bottom: none;
        }
        .table tbody td {
            padding: 6px 10px;
            vertical-align: middle;
            color: #334155;
            border-bottom: 1px solid #F1F5F9;
            font-size: 0.82rem;
        }
        .table tbody tr:hover {
            background-color: #F8FAFC;
        }
        
        .badge-cat {
            background: #F1F5F9;
            color: #475569;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.72rem;
            border: 1px solid #E2E8F0;
        }

        .sn-chip {
            font-family: 'Consolas', monospace;
            font-size: 0.78rem;
            font-weight: 600;
            color: #2563EB;
            background: #EFF6FF;
            border: 1px solid #DBEAFE;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
        }
        
        .form-select-sm-compact {
            height: 30px !important;
            padding: 0.15rem 0.5rem !important;
            font-size: 0.78rem !important;
            border-radius: 5px !important;
        }

        .btn-release {
            background: linear-gradient(135deg, #3B82F6, #1D4ED8);
            color: #FFFFFF;
            padding: 7px 18px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.84rem;
            border: none;
            transition: all 0.2s;
            box-shadow: 0 3px 8px rgba(37, 99, 235, 0.22);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-release:hover {
            background: linear-gradient(135deg, #2563EB, #1E40AF);
            transform: translateY(-1px);
            box-shadow: 0 5px 12px rgba(37, 99, 235, 0.32);
            color: #FFFFFF;
        }

        /* Signed HR Clearance Form Upload Module */
        .clearance-docs-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 0.85rem;
        }
        .live-sync-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 600;
            color: #0F766E;
            background: #F0FDFA;
            border: 1px solid #CCFBF1;
            padding: 3px 9px;
            border-radius: 999px;
        }
        .live-sync-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10B981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }
        .clearance-drop-zone {
            border: 2px dashed #CBD5E1;
            border-radius: 10px;
            background: #F8FAFC;
            padding: 1rem 1.25rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .clearance-drop-zone:hover,
        .clearance-drop-zone.is-dragover {
            border-color: #2563EB;
            background: #EFF6FF;
        }
        .clearance-drop-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #DBEAFE;
            color: #2563EB;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            margin-bottom: 6px;
        }
        .doc-queue-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 8px;
            margin-top: 10px;
        }
        .doc-queue-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 8px;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
        }
        .doc-queue-thumb {
            width: 34px;
            height: 34px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
        }
        .doc-thumb-pdf { background: #FEF2F2; color: #DC2626; font-size: 1rem; }
        .doc-thumb-img { background: #EFF6FF; color: #2563EB; }
        .doc-queue-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .doc-queue-meta { min-width: 0; flex: 1; }
        .doc-queue-name {
            font-size: 0.78rem;
            font-weight: 600;
            color: #0F172A;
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
            border-top: 1px solid #E2E8F0;
        }
        .clearance-scope-tabs {
            display: inline-flex;
            gap: 6px;
            flex-wrap: wrap;
        }
        .clearance-scope-btn {
            border: 1px solid #CBD5E1;
            background: #F8FAFC;
            color: #475569;
            font-size: 0.76rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.15s;
        }
        .clearance-scope-btn.active {
            background: #0F172A;
            border-color: #0F172A;
            color: #FFFFFF;
        }
        .clearance-docs-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-height: 400px;
            overflow-y: auto;
        }
        .doc-record-card {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border: 1px solid #E2E8F0;
            border-radius: 9px;
            background: #FFFFFF;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .doc-record-card:hover {
            border-color: #BFDBFE;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.06);
        }
        .doc-card-thumb {
            width: 54px;
            height: 54px;
            border-radius: 8px;
            border: 1px solid #E2E8F0;
            background: #F8FAFC;
            padding: 0;
            overflow: hidden;
            flex-shrink: 0;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .doc-card-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .doc-card-thumb-pdf {
            background: #FEF2F2;
            border-color: #FECACA;
            color: #DC2626;
            font-size: 1.15rem;
            gap: 1px;
        }
        .doc-card-thumb-pdf span {
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.04em;
        }
        .doc-record-info {
            min-width: 0;
            flex: 1;
        }
        .doc-record-title {
            font-size: 0.84rem;
        }
        .doc-record-emp {
            font-size: 0.78rem;
            margin-bottom: 2px;
        }
        .doc-record-meta {
            font-size: 0.73rem;
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .doc-record-remarks {
            margin-top: 3px;
            font-size: 0.74rem;
            color: #475569;
            background: #F8FAFC;
            border-left: 2px solid #CBD5E1;
            padding: 2px 7px;
            border-radius: 3px;
        }
        .doc-record-actions {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-shrink: 0;
        }
        .doc-empty-state {
            text-align: center;
            padding: 2rem 1rem;
            color: #64748B;
            background: #F8FAFC;
            border: 1px dashed #CBD5E1;
            border-radius: 8px;
        }
        .doc-empty-state i {
            font-size: 1.65rem;
            color: #94A3B8;
            margin-bottom: 6px;
            display: block;
        }
        @media (max-width: 768px) {
            .doc-record-card {
                flex-wrap: wrap;
            }
            .doc-record-actions {
                width: 100%;
                justify-content: flex-end;
            }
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
    <div style="max-width: 1050px; margin: 0 auto;">
        
        <!-- Header -->
        <div class="dashboard-header">
            <div class="header-title-group">
                <div class="header-icon-badge">
                    <i class="fa-solid fa-clipboard-user"></i>
                </div>
                <div>
                    <h1 class="dashboard-title">IT Asset Clearance & Release</h1>
                    <p class="dashboard-subtitle">Receive cleared devices into Old Stock In while preserving their original purchaser and user history.</p>
                </div>
            </div>
        </div>

        <!-- STATS CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fa-solid fa-spinner"></i></div>
                <div class="stat-details">
                    <h4><?= $active_clearance ?></h4>
                    <p>Active Clearance</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange"><i class="fa-solid fa-boxes-packing"></i></div>
                <div class="stat-details">
                    <h4><?= $pending_return ?></h4>
                    <p>Pending Return</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fa-solid fa-check-double"></i></div>
                <div class="stat-details">
                    <h4><?= $completed ?></h4>
                    <p>Completed</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple"><i class="fa-solid fa-chart-line"></i></div>
                <div class="stat-details">
                    <h4><?= $total_processed ?></h4>
                    <p>Total Processed</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon teal"><i class="fa-solid fa-file-signature"></i></div>
                <div class="stat-details">
                    <h4 id="statClearanceDocs"><?= (int)$initial_doc_stats['total_docs'] ?></h4>
                    <p>Signed Forms</p>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= $alert_type ?> mb-3 py-2 px-3 shadow-xs rounded-2" style="font-size: 0.82rem;">
                <i class="fa-solid fa-circle-info me-1.5"></i> <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- SEARCH SECTION -->
        <div class="base-card-compact">
            <div class="section-label mb-2"><i class="fa-solid fa-magnifying-glass text-primary"></i> SEARCH RESIGNING EMPLOYEE</div>
            <form action="resign.php" method="POST">
                <input type="hidden" name="action" value="search">
                <div class="search-container">
                    <input type="text" class="form-control search-input" name="emp_id" placeholder="Enter Employee ID (e.g., 18003835 or 2026)" required value="<?= htmlspecialchars($searched_emp_id) ?>">
                    <button type="submit" class="btn-search"><i class="fa-solid fa-magnifying-glass"></i> Find Assets</button>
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
                    <i class="fa-solid fa-file-signature text-primary"></i>
                    HR RESIGNATION / SIGNED CLEARANCE FORM UPLOAD (PDF &amp; IMAGE)
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="live-sync-pill" role="status">
                        <span class="live-sync-dot"></span>
                        <span id="clearanceLiveStatus">Live · Synced <?= htmlspecialchars($initial_server_time) ?></span>
                    </span>
                    <button type="button" class="btn btn-sm btn-light border" id="clearanceDocRefreshBtn" title="Refresh list">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                </div>
            </div>

            <p class="small text-muted mb-3">
                Upload the HR resignation / clearance form signed by department heads as a <strong>PDF</strong> or <strong>photo (JPG, PNG, WEBP)</strong>. Files are saved immediately to the database with real-time preview and company-scoped access control.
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
                    <div class="clearance-drop-icon"><i class="fa-solid fa-cloud-arrow-up"></i></div>
                    <div class="fw-bold text-dark" style="font-size: 0.85rem;">Drag &amp; drop signed HR form here, or click to browse</div>
                    <div class="text-muted" style="font-size: 0.74rem;">Supports PDF, JPG, JPEG, PNG, WEBP · Up to 10 files at once · Max 20 MB each</div>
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