<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/it_clearance_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit();
}

$message = "";
$alert_type = "";
$assigned_assets = [];
$searched_emp_id = "";
$emp_details = null;

$_SESSION['it_clearance_csrf']??=bin2hex(random_bytes(32));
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
            $employee=clearance_employee($pdo,$searched_emp_id);$emp_details=['name'=>$employee['name'],'dept'=>$employee['department']??'','desig'=>$employee['designation']??''];
            foreach(clearance_assets_for_employee($pdo,$employee) as $row)$assigned_assets[]=['id'=>(int)$row['id'],'version'=>internal_asset_version($row),'table'=>$row['category_display'],'purbani_serial_number'=>$row['purbani_serial_number'],'item_name'=>$row['item_name'],'brand_model'=>$row['brand_model'],'pending'=>json_decode($row['custom_fields']??'{}',true)['clearance_pending']??[]];
            if(!$assigned_assets&&$message===''){$message='No active assigned assets found for Employee ID: '.htmlspecialchars($searched_emp_id);$alert_type='warning';}
        }
    }catch(Throwable $e){$message=htmlspecialchars($e->getMessage());$alert_type='danger';}
}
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
            grid-template-columns: repeat(4, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 992px) {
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
    </div>
</div>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>