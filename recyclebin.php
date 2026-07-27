<?php
// Include the database connection
include('config.php');

session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];
$message = "";


if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_GET['action']) && $_GET['action'] == 'delete_batch') {

  $table_mapping = [
    'SVR' => 'server',
    'LP'  => 'laptop',
    'DC'  => 'desktop_pc',
    'PRNT' => 'printer',
    'SCN' => 'scanner',
    'RT'  => 'router_and_ap',
    'SW'  => 'switch',
    'PHTR' => 'photocopier',
    'DVR' => 'dvr_nvr',
    'NVR' => 'dvr_nvr',
    'CCTV' => 'cctv',
    'PRJ' => 'projector',
    'PBX' => 'pabx',
    'ATT' => 'attendance_device',
    'OTH' => 'accessories_and_others'
  ];

  // ── DELETE ALL PAGES mode ─────────────────────────────────────────────────
  if (isset($_POST['delete_all_pages']) && $_POST['delete_all_pages'] === '1') {
    // Rebuild filter WHERE clause from the hidden POST params
    $d_where  = ['1=1'];
    $d_params = [];
    if (!empty($_POST['f_search'])) {
      $d_where[] = '(serial_no LIKE :search OR serial_number LIKE :search OR brand_model LIKE :search)';
      $d_params[':search'] = '%' . $_POST['f_search'] . '%';
    }
    if (!empty($_POST['f_company'])) {
      $d_where[] = 'company_code = :company';
      $d_params[':company'] = $_POST['f_company'];
    }
    if (!empty($_POST['f_unique_code'])) {
      $d_where[] = 'unique_code = :unique_code';
      $d_params[':unique_code'] = $_POST['f_unique_code'];
    }
    if (!empty($_POST['f_date'])) {
      $d_where[] = 'assign_date LIKE :date';
      $d_params[':date'] = '%' . $_POST['f_date'] . '%';
    }
    $d_where_sql = implode(' AND ', $d_where);

    try {
      $pdo->beginTransaction();

      // 1. Fetch every matching PSN + unique_code from recycle_bin
      $fetch = $pdo->prepare("SELECT purbani_serial_number, unique_code FROM recycle_bin WHERE $d_where_sql");
      foreach ($d_params as $k => $v) $fetch->bindValue($k, $v);
      $fetch->execute();
      $all_rows = $fetch->fetchAll(PDO::FETCH_ASSOC);

      // 2. Group PSNs by unique_code for batch deletes
      $grouped = [];
      foreach ($all_rows as $r) {
        $uc = $r['unique_code'];
        if (!isset($grouped[$uc])) $grouped[$uc] = [];
        $grouped[$uc][] = $r['purbani_serial_number'];
      }

      // 3. Delete from each category table in batches
      foreach ($grouped as $uc => $serials) {
        if (isset($table_mapping[$uc])) {
          $tbl = $table_mapping[$uc];
          $ph  = implode(',', array_fill(0, count($serials), '?'));
          $pdo->prepare("DELETE FROM `$tbl` WHERE purbani_serial_number IN ($ph)")->execute($serials);
        }
      }

      // 4. Delete all matching rows from recycle_bin
      $del_all = $pdo->prepare("DELETE FROM recycle_bin WHERE $d_where_sql");
      foreach ($d_params as $k => $v) $del_all->bindValue($k, $v);
      $del_all->execute();

      $pdo->commit();
      $_SESSION['message']    = 'All ' . count($all_rows) . ' records have been permanently deleted from the system!';
      $_SESSION['alert_type'] = 'success';
      header('Location: recyclebin.php?status=deleted_batch');
      exit;
    } catch (PDOException $e) {
      $pdo->rollBack();
      $_SESSION['message']    = 'Error deleting all records: ' . $e->getMessage();
      $_SESSION['alert_type'] = 'danger';
      header('Location: recyclebin.php?status=error');
      exit;
    }
  }

  // ── DELETE SELECTED (specific items) ─────────────────────────────────────
  if (isset($_POST['selected_items'])) {
    $selected_items = $_POST['selected_items'];
    try {
      $pdo->beginTransaction();
      foreach ($selected_items as $item_val) {
        $parts = explode('|', $item_val);
        if (count($parts) === 2) {
          $p_serial = htmlspecialchars($parts[0]);
          $u_code   = htmlspecialchars($parts[1]);
          if (isset($table_mapping[$u_code])) {
            $tbl = $table_mapping[$u_code];
            $pdo->prepare("DELETE FROM `$tbl` WHERE purbani_serial_number = :ps")->execute([':ps' => $p_serial]);
            $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :ps AND unique_code = :uc")->execute([':ps' => $p_serial, ':uc' => $u_code]);
          }
        }
      }
      $pdo->commit();
      $_SESSION['message']    = 'Selected items have been permanently deleted from the system!';
      $_SESSION['alert_type'] = 'success';
      header('Location: recyclebin.php?status=deleted_batch');
      exit;
    } catch (PDOException $e) {
      $pdo->rollBack();
      $_SESSION['message']    = 'Error in batch deletion: ' . $e->getMessage();
      $_SESSION['alert_type'] = 'danger';
      header('Location: recyclebin.php?status=error');
      exit;
    }
  }
}

if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['purbani_serial_number']) && isset($_GET['unique_code'])) {
  $purbani_serial_number = htmlspecialchars($_GET['purbani_serial_number']);
  $unique_code = htmlspecialchars($_GET['unique_code']);

  $table_mapping = [
    'SVR' => 'server',
    'LP'  => 'laptop',
    'DC'  => 'desktop_pc',
    'PRNT' => 'printer',
    'SCN' => 'scanner',
    'RT'  => 'router_and_ap',
    'SW'  => 'switch',
    'PHTR' => 'photocopier',
    'DVR' => 'dvr_nvr',
    'NVR' => 'dvr_nvr',
    'CCTV' => 'cctv',
    'PRJ' => 'projector',
    'PBX' => 'pabx',
    'ATT' => 'attendance_device',
    'OTH' => 'accessories_and_others'
  ];

  // Check if the unique_code exists in the mapping
  if (isset($table_mapping[$unique_code])) {
    $table_name = $table_mapping[$unique_code]; // Get table name
  } else {
    $_SESSION['message'] = "Invalid unique_code provided.";
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error');
    exit;
  }

  try {
    // Start a transaction to ensure both deletions happen together
    $pdo->beginTransaction();

    // Step 1: Delete the item from the target table (server, laptop, etc.)
    $delete_stmt = $pdo->prepare("DELETE FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
    $delete_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $delete_stmt->execute();

    // Step 2: Delete the item from the recycle_bin table
    $delete_recycle_stmt = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :purbani_serial_number AND unique_code = :unique_code");
    $delete_recycle_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $delete_recycle_stmt->bindValue(':unique_code', $unique_code);
    $delete_recycle_stmt->execute();

    // Commit the transaction if both deletions succeed
    $pdo->commit();

    // Step 3: Set success message and redirect
    $_SESSION['message'] = "Item has been successfully deleted!";
    $_SESSION['alert_type'] = "success";
    header('Location: recyclebin.php?status=deleted');
    exit;
  } catch (PDOException $e) {
    // Rollback in case of an error
    $pdo->rollBack();

    $_SESSION['message'] = "Error: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

if (isset($_GET['action']) && $_GET['action'] == 'restore' && isset($_GET['purbani_serial_number']) && isset($_GET['unique_code'])) {
  $purbani_serial_number = htmlspecialchars($_GET['purbani_serial_number']);
  $unique_code = htmlspecialchars($_GET['unique_code']);

  $table_mapping = [
    'SVR' => 'server',
    'LP'  => 'laptop',
    'DC'  => 'desktop_pc',
    'PRNT' => 'printer',
    'SCN' => 'scanner',
    'RT'  => 'router_and_ap',
    'SW'  => 'switch',
    'PHTR' => 'photocopier',
    'DVR' => 'dvr_nvr',
    'NVR' => 'dvr_nvr',
    'CCTV' => 'cctv',
    'PRJ' => 'projector',
    'PBX' => 'pabx',
    'ATT' => 'attendance_device',
    'OTH' => 'accessories_and_others'
  ];

  // Check if the unique_code exists in the table mapping
  if (isset($table_mapping[$unique_code])) {
    $table_name = $table_mapping[$unique_code]; // Get the table name for the unique_code
  } else {
    $_SESSION['message'] = "Invalid unique_code provided.";
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error'); // Redirect to the recyclebin page with error status
    exit;
  }

  try {
    // Start a transaction to ensure atomic operations
    $pdo->beginTransaction();

    // Step 1: Update delete_flag in the target table
    $update_stmt = $pdo->prepare("UPDATE $table_name SET delete_flag = 0 WHERE purbani_serial_number = :purbani_serial_number");
    $update_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $update_stmt->execute();

    // Step 2: Delete the item from the recycle_bin table
    $delete_stmt = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :purbani_serial_number AND unique_code = :unique_code");
    $delete_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $delete_stmt->bindValue(':unique_code', $unique_code);
    $delete_stmt->execute();

    $pdo->commit();

    // Step 3: Set a success message and redirect to the recycle bin page
    $_SESSION['message'] = "Item has been successfully restored!";
    $_SESSION['alert_type'] = "success"; // Success alert
    header('Location: recyclebin.php?status=restored');
    exit;
  } catch (PDOException $e) {
    // Rollback the transaction in case of any error
    $pdo->rollBack();

    // Handle any errors
    $_SESSION['message'] = "Error: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

// Number of records per page
$records_per_page = 20;

// Get the current page number from the URL, default is 1
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

$factory_names = get_factory_names();

// Fetch all unique codes for the dropdown (master list)
$all_categories = [
    'SVR' => 'Server',
    'LP'  => 'Laptop',
    'DC'  => 'Desktop PC',
    'PRNT' => 'Printer',
    'SCN' => 'Scanner',
    'RT'  => 'Router and AP',
    'SW'  => 'Switch',
    'PHTR' => 'Photocopier',
    'DVR' => 'DVR/NVR',
    'CCTV' => 'CCTV',
    'PRJ' => 'Projector',
    'PBX' => 'PABX',
    'ATT' => 'Attendance Device',
    'OTH' => 'Accessories and Others'
];

// Filters
$search = isset($_GET['search']) ? htmlspecialchars(trim($_GET['search'])) : '';
$company_filter = isset($_GET['company']) ? htmlspecialchars(trim($_GET['company'])) : '';
$unique_code_filter = isset($_GET['unique_code']) ? htmlspecialchars(trim($_GET['unique_code'])) : '';
$date_filter = isset($_GET['date']) ? htmlspecialchars(trim($_GET['date'])) : ''; 
$status_filter = isset($_GET['status']) ? htmlspecialchars(trim($_GET['status'])) : ''; 

$where_clauses = ["1=1"];
$params = [];

if ($search) {
  $where_clauses[] = "(serial_no LIKE :search OR serial_number LIKE :search OR serial_number LIKE :search OR brand_model LIKE :search)";
  $params[':search'] = "%$search%";
}
if ($company_filter) {
  $where_clauses[] = "company_code = :company";
  $params[':company'] = $company_filter;
}
if ($unique_code_filter) {
  $where_clauses[] = "unique_code = :unique_code";
  $params[':unique_code'] = $unique_code_filter;
}
if ($date_filter) {
  // Use assign_date as a proxy if deleted date doesn't exist
  $where_clauses[] = "assign_date LIKE :date";
  $params[':date'] = "%$date_filter%";
}

$where_sql = implode(' AND ', $where_clauses);

// Fetch the total number of rows in the table with filters
$total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM recycle_bin WHERE $where_sql");
foreach ($params as $key => $val) {
  $total_items_stmt->bindValue($key, $val);
}
$total_items_stmt->execute();
$total_items = $total_items_stmt->fetch()['total'];

// Calculate the total number of pages
$total_pages = ceil($total_items / $records_per_page);

// Prepare the SQL query to fetch the current page's data
$stmt = $pdo->prepare("SELECT * FROM recycle_bin WHERE $where_sql LIMIT :offset, :limit");
foreach ($params as $key => $val) {
  $stmt->bindValue($key, $val);
}
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Recycle Bin</title>
  <!-- Bootstrap CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <style>
      @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
      body {
          font-family: 'Inter', sans-serif;
          background-color: #F8FAFC;
          color: #334155;
          font-size: 13px;
      }
      .page-wrapper {
          padding: 1.5rem 2rem;
          background-color: #F8FAFC;
          min-height: 100vh;
      }
      
      /* Header */
      .page-title {
          font-size: 1.5rem;
          font-weight: 700;
          color: #0F172A;
          margin-bottom: 0.25rem;
      }
      .page-subtitle {
          color: #64748B;
          font-size: 0.85rem;
          margin-bottom: 1.5rem;
      }

      /* Summary Cards */
      .summary-card {
          background: #ffffff;
          border-radius: 12px;
          padding: 1.25rem;
          display: flex;
          align-items: center;
          gap: 15px;
          box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
          border: 1px solid #E2E8F0;
          margin-bottom: 1.5rem;
      }
      .icon-box {
          width: 48px;
          height: 48px;
          border-radius: 10px;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 1.5rem;
      }
      .icon-blue { background: #EFF6FF; color: #3B82F6; }
      .icon-green { background: #ECFDF5; color: #10B981; }
      .icon-purple { background: #F5F3FF; color: #8B5CF6; }
      .icon-red { background: #FEF2F2; color: #EF4444; }
      
      .summary-text h6 { font-size: 0.8rem; color: #64748B; margin-bottom: 2px; font-weight: 500; }
      .summary-text h3 { font-size: 1.4rem; color: #0F172A; font-weight: 700; margin-bottom: 2px; }
      .trend-up { color: #10B981; font-size: 0.75rem; font-weight: 500; }
      .trend-down { color: #EF4444; font-size: 0.75rem; font-weight: 500; }

      /* Filter Section */
      .filter-section {
          background: #ffffff;
          border-radius: 12px;
          padding: 1.25rem;
          margin-bottom: 1.5rem;
          border: 1px solid #E2E8F0;
          box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
      }
      .filter-label { font-size: 0.75rem; font-weight: 600; color: #475569; margin-bottom: 0.4rem; display: block; }
      .form-control, .form-select { border-radius: 8px; border-color: #E2E8F0; font-size: 0.85rem; padding: 0.5rem 0.75rem; color: #475569; }
      .form-control:focus, .form-select:focus { border-color: #3B82F6; box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.1); }
      .input-group-text { background: #fff; border-color: #E2E8F0; color: #94A3B8; }
      
      .filter-actions { display: flex; gap: 10px; margin-top: 1rem; justify-content: space-between; align-items: center; }
      .btn-reset { border: 1px solid #E2E8F0; color: #64748B; background: #ffffff; border-radius: 8px; font-size: 0.8rem; font-weight: 600; padding: 0.5rem 1rem; }
      .btn-reset:hover { background: #F8FAFC; }
      
      .btn-outline-primary { color: #3B82F6; border-color: #3B82F6; border-radius: 8px; font-size: 0.8rem; font-weight: 600; padding: 0.5rem 1rem; background: transparent; }
      .btn-outline-primary:hover { background: #EFF6FF; }
      
      .btn-primary-action { background: #3B82F6; color: white; border: none; border-radius: 8px; font-size: 0.8rem; font-weight: 600; padding: 0.5rem 1rem; }
      .btn-primary-action:hover { background: #2563EB; color: white; }

      /* Table */
      .table-card {
          background: #ffffff;
          border-radius: 12px;
          border: 1px solid #E2E8F0;
          box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
          overflow: hidden;
      }
      .table-toolbar {
          padding: 1rem 1.25rem;
          border-bottom: 1px solid #E2E8F0;
          display: flex;
          justify-content: space-between;
          align-items: center;
          font-size: 0.8rem;
          color: #64748B;
      }
      .btn-export { border: 1px solid #E2E8F0; background: #fff; color: #3B82F6; font-size: 0.75rem; font-weight: 600; border-radius: 6px; padding: 0.4rem 0.75rem; }
      
      .table { margin-bottom: 0; }
      .table th { background: #F8FAFC; color: #475569; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; padding: 0.85rem 1rem; border-bottom: 1px solid #E2E8F0; border-top: none; letter-spacing: 0.5px; }
      .table td { padding: 0.85rem 1rem; vertical-align: middle; color: #334155; font-size: 0.8rem; border-bottom: 1px solid #F1F5F9; }
      
      /* Status Pills */
      .status-pill { padding: 0.25rem 0.6rem; border-radius: 20px; font-size: 0.7rem; font-weight: 600; display: inline-block; white-space: nowrap; }
      .pill-warning { background: #FFFBEB; color: #D97706; }
      .pill-success { background: #ECFDF5; color: #10B981; }

      /* Action Buttons */
      .action-group { display: flex; gap: 4px; }
      .btn-icon { width: 28px; height: 28px; border-radius: 6px; border: 1px solid #E2E8F0; display: inline-flex; align-items: center; justify-content: center; background: #ffffff; font-size: 0.75rem; text-decoration: none; cursor: pointer; transition: 0.2s; }
      .btn-icon-view { color: #3B82F6; }
      .btn-icon-restore { color: #10B981; }
      .btn-icon-delete { color: #EF4444; }
      .btn-icon:hover { background: #F8FAFC; border-color: #CBD5E1; }

      /* Checkbox */
      .form-check-input { width: 16px; height: 16px; margin-top: 0; border-color: #CBD5E1; }
      .form-check-input:checked { background-color: #3B82F6; border-color: #3B82F6; }

      /* Footer / Pagination */
      .table-footer { padding: 1rem 1.25rem; display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; color: #64748B; }
      .pagination { margin: 0; gap: 4px; }
      .page-item .page-link { border: 1px solid #E2E8F0; color: #475569; border-radius: 6px; padding: 0.4rem 0.75rem; font-weight: 500; font-size: 0.8rem; }
      .page-item.active .page-link { background: #3B82F6; color: white; border-color: #3B82F6; }
      .page-item.disabled .page-link { color: #94A3B8; background: #F8FAFC; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto;">
  
  <div class="page-wrapper">
    
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h2 class="page-title">Recycle Bin</h2>
        <p class="page-subtitle mb-0">Manage deleted inventory assets and restore them when needed.</p>
      </div>
      
      <?php if (isset($_SESSION['message'])): ?>
        <div class="alert alert-<?= $_SESSION['alert_type'] ?> alert-dismissible fade show py-2 px-3 mb-0" style="font-size: 0.85rem; border-radius: 8px;">
          <?= $_SESSION['message'] ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" style="padding: 0.75rem;"></button>
        </div>
      <?php unset($_SESSION['message']); unset($_SESSION['alert_type']); endif; ?>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
      <form action="recyclebin.php" method="GET" id="filterForm">
        <input type="hidden" name="action" value="view">
        <div class="row g-3">
          <div class="col-md-3">
            <span class="filter-label">Search</span>
            <div class="input-group">
              <span class="input-group-text border-end-0 bg-white"><i class="fas fa-search"></i></span>
              <input type="text" class="form-control border-start-0 ps-0" placeholder="Search by serial no, name, model..." name="search" value="<?= $search ?>" onchange="document.getElementById('filterForm').submit();">
            </div>
          </div>
          <div class="col-md-3">
            <span class="filter-label">Company</span>
            <select class="form-select" name="company" onchange="document.getElementById('filterForm').submit();">
              <option value="">All Companies</option>
              <?php foreach ($factory_names as $code => $name): ?>
                <option value="<?= htmlspecialchars($code) ?>" <?= $company_filter === $code ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <span class="filter-label">Category</span>
            <select class="form-select" name="unique_code" onchange="document.getElementById('filterForm').submit();">
              <option value="">All Categories</option>
              <?php foreach ($all_categories as $code => $name): ?>
                <option value="<?= htmlspecialchars($code) ?>" <?= $unique_code_filter === $code ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <span class="filter-label">Deleted Date</span>
            <div class="input-group">
              <input type="text" class="form-control" name="date" placeholder="YYYY-MM-DD" value="<?= $date_filter ?>" onchange="document.getElementById('filterForm').submit();">
              <span class="input-group-text"><i class="far fa-calendar-alt"></i></span>
            </div>
          </div>
          <div class="col-md-2">
            <span class="filter-label">Status</span>
            <select class="form-select" name="status" onchange="document.getElementById('filterForm').submit();">
              <option value="">All Status</option>
              <option value="In Recycle Bin" <?= $status_filter === 'In Recycle Bin' ? 'selected' : '' ?>>In Recycle Bin</option>
            </select>
          </div>
        </div>
        
        <div class="filter-actions">
          <a href="recyclebin.php" class="btn-reset"><i class="fas fa-sync-alt me-1"></i> Reset Filters</a>
          <div class="d-flex gap-2">
            <button type="button" class="btn-outline-primary"><i class="fas fa-undo me-1"></i> Restore Selected</button>
            <button type="button" class="btn-primary-action"><i class="fas fa-undo-alt me-1"></i> Restore All</button>
          </div>
        </div>
      </form>
    </div>

    <!-- Table Section -->
    <form action="recyclebin.php?action=delete_batch" method="POST" id="batchDeleteForm">
      <!-- Hidden filter values so delete_all_pages can rebuild the WHERE clause -->
      <input type="hidden" name="f_search"      value="<?= htmlspecialchars($search) ?>">
      <input type="hidden" name="f_company"     value="<?= htmlspecialchars($company_filter) ?>">
      <input type="hidden" name="f_unique_code" value="<?= htmlspecialchars($unique_code_filter) ?>">
      <input type="hidden" name="f_date"        value="<?= htmlspecialchars($date_filter) ?>">
      <input type="hidden" name="delete_all_pages" id="deleteAllPagesFlag" value="0">

      <div class="table-card">
        <div class="table-toolbar">
          <div class="d-flex align-items-center">
            <input class="form-check-input me-2" type="checkbox" id="selectAllToolbar" onclick="toggleSelectAll(this)">
            <button type="button" class="btn btn-outline-secondary btn-sm me-2 py-1" id="selectAllBtn" onclick="clickSelectAll()">Select All</button>
            <span id="selectedCountText" class="text-secondary font-weight-bold" style="font-size: 0.8rem;">0 item selected</span>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" id="deleteSelectedBtn" class="btn btn-danger btn-sm py-1 font-weight-bold" style="display: none;" onclick="return submitBatchDelete();"><i class="far fa-trash-alt me-1"></i> <span id="deleteSelectedLabel">Delete Selected</span></button>
            <button type="button" class="btn-export"><i class="fas fa-download me-1"></i> Export</button>
          </div>
        </div>

        <!-- All-pages selection banner -->
        <div id="allPagesBanner" style="display:none; background:#eff6ff; border-bottom:1px solid #bfdbfe; padding:9px 20px; font-size:0.82rem; color:#1e40af; text-align:center;">
          <i class="fas fa-info-circle me-1"></i>
          <strong>All <?= $total_items ?> records</strong> across all <?= $total_pages ?> pages are selected.
          <button type="button" onclick="clearAllPagesMode()" style="background:none;border:none;color:#dc2626;font-weight:600;cursor:pointer;text-decoration:underline;margin-left:8px;">Clear selection</button>
        </div>
        
        <div class="table-responsive">
          <table class="table table-hover">
            <thead>
              <tr>
                <th style="width: 40px; text-align: center;"><input class="form-check-input" type="checkbox" id="selectAllHeader" onclick="toggleSelectAll(this)"></th>
                <th>COMPANY CODE <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>UNIQUE CODE <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>SERIAL NO <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>PURBANI SERIAL NO <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>ITEM NAME <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>BRAND / MODEL <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>DELETED BY <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>DELETED DATE <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th>STATUS <i class="fas fa-sort ms-1 text-muted"></i></th>
                <th class="text-end">ACTIONS</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($items) > 0): ?>
                <?php foreach ($items as $item): ?>
                  <tr>
                    <td class="text-center"><input class="form-check-input row-checkbox" type="checkbox" name="selected_items[]" value="<?= htmlspecialchars($item['purbani_serial_number']) ?>|<?= htmlspecialchars($item['unique_code']) ?>" onclick="updateSelectedCount()"></td>
                    <td>
                      <i class="far fa-building text-primary me-2"></i> 
                      <?= htmlspecialchars($item['company_code'] ?? 'KST-001') ?>
                    </td>
                    <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['type'] ?? 'Asset') ?></td>
                    <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['existing_user_name'] ?? 'Admin User') ?></td>
                    <td><?= htmlspecialchars($item['assign_date'] ?? '06 Jul 2026') ?><br><span class="text-muted" style="font-size: 0.7rem;">11:45 AM</span></td>
                    <td><span class="status-pill pill-warning">In Recycle Bin</span></td>
                    <td class="text-end">
                      <div class="action-group justify-content-end">
                        <button type="button" class="btn-icon btn-icon-view" data-bs-toggle="modal" data-bs-target="#historyModal" data-history="<?= !empty($item['h_w_replace_history']) ? str_replace("\n", '<br>', htmlspecialchars($item['h_w_replace_history'])) : '' ?>" title="View History">
                          <i class="far fa-eye"></i>
                        </button>
                        <button type="button" class="btn-icon btn-icon-restore" onclick="confirmRestore('<?= $item['purbani_serial_number'] ?>', '<?= $item['unique_code'] ?>')" title="Restore">
                          <i class="fas fa-undo"></i>
                        </button>
                        <button type="button" class="btn-icon btn-icon-delete" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>', '<?= $item['unique_code'] ?>')" title="Permanently Delete">
                          <i class="far fa-trash-alt"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="11" class="text-center py-5 text-muted">No deleted items found in the recycle bin.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <!-- Footer / Pagination -->
      <div class="table-footer">
        <div>
          Showing <?= ($total_items > 0) ? $offset + 1 : 0 ?> to <?= min($offset + $records_per_page, $total_items) ?> of <?= $total_items ?> entries
        </div>
        <ul class="pagination">
          <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=view&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>"><i class="fas fa-chevron-left me-1"></i> Previous</a>
          </li>
          
          <?php
          $visible_pages = 3;
          $start = max(1, $page - 1);
          $end = min($total_pages, $start + $visible_pages - 1);

          if ($start > 1) {
            echo '<li class="page-item"><a class="page-link" href="?action=view&page=1&search=' . urlencode($search) . '">1</a></li>';
            if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
          }

          for ($i = $start; $i <= $end; $i++): ?>
            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
              <a class="page-link" href="?action=view&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
            </li>
          <?php endfor;

          if ($end < $total_pages) {
            if ($end < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            echo '<li class="page-item"><a class="page-link" href="?action=view&page=' . $total_pages . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
          }
          ?>

          <li class="page-item <?= ($page >= $total_pages || $total_pages == 0) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=view&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>">Next <i class="fas fa-chevron-right ms-1"></i></a>
          </li>
        </ul>
      </div>
    </form>
  </div> <!-- .page-wrapper -->
</div> <!-- .col-md-9 -->
</div> <!-- .row -->
</div> <!-- .container-fluid -->

<!-- History Modal -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
      <div class="modal-header" style="border-bottom: 1px solid #E2E8F0; padding: 1.25rem;">
        <h6 class="modal-title fw-bold">Hardware Replace History</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4 text-muted" id="modalHistoryContent" style="font-size: 0.85rem;">
        <!-- History loaded here -->
      </div>
      <div class="modal-footer" style="border-top: 1px solid #E2E8F0; padding: 1rem 1.25rem;">
        <button type="button" class="btn btn-reset" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // ─── Constants from PHP ───────────────────────────────────────────────────
  const TOTAL_RECORDS  = <?= (int)$total_items ?>;
  const TOTAL_PAGES    = <?= (int)$total_pages ?>;
  const PAGE_SIZE      = <?= (int)$records_per_page ?>;

  // ─── sessionStorage for cross-page selections ─────────────────────────────
  const STORAGE_KEY = 'recyclebin_selected';
  function loadSelections() {
    try { return JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}'); } catch(e) { return {}; }
  }
  function saveSelections(map) { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(map)); }
  function clearSelections()   { sessionStorage.removeItem(STORAGE_KEY); }

  // ─── All-pages mode flag ──────────────────────────────────────────────────
  // When true, "Delete Selected" will use delete_all_pages=1 (server deletes everything)
  let allPagesMode = false;

  function activateAllPagesMode() {
    allPagesMode = true;
    clearSelections(); // not needed — server handles it all
    document.getElementById('deleteAllPagesFlag').value = '1';
    document.getElementById('allPagesBanner').style.display = 'block';
    document.getElementById('selectedCountText').textContent = `All ${TOTAL_RECORDS} records selected`;
    document.getElementById('deleteSelectedLabel').textContent = `Delete All ${TOTAL_RECORDS} Records`;
    const deleteBtn = document.getElementById('deleteSelectedBtn');
    if (deleteBtn) deleteBtn.style.display = 'inline-block';
    // Mark all visible checkboxes as checked
    document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = true);
    document.getElementById('selectAllToolbar').checked = true;
    const headerCb = document.getElementById('selectAllHeader');
    if (headerCb) headerCb.checked = true;
    const btn = document.getElementById('selectAllBtn');
    if (btn) { btn.textContent = 'Deselect All'; btn.className = 'btn btn-secondary btn-sm me-2 py-1'; }
  }

  function clearAllPagesMode() {
    allPagesMode = false;
    clearSelections();
    document.getElementById('deleteAllPagesFlag').value = '0';
    document.getElementById('allPagesBanner').style.display = 'none';
    document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
    document.getElementById('selectAllToolbar').checked = false;
    const headerCb = document.getElementById('selectAllHeader');
    if (headerCb) headerCb.checked = false;
    document.getElementById('selectedCountText').textContent = '0 items selected';
    document.getElementById('deleteSelectedLabel').textContent = 'Delete Selected';
    const deleteBtn = document.getElementById('deleteSelectedBtn');
    if (deleteBtn) deleteBtn.style.display = 'none';
    const btn = document.getElementById('selectAllBtn');
    if (btn) { btn.textContent = 'Select All'; btn.className = 'btn btn-outline-secondary btn-sm me-2 py-1'; }
  }

  // ─── On page load: restore state ──────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', function() {
    // If we were in all-pages mode before navigating, restore it
    if (sessionStorage.getItem('recyclebin_allpages') === '1') {
      activateAllPagesMode();
    } else {
      const stored = loadSelections();
      document.querySelectorAll('.row-checkbox').forEach(cb => {
        if (stored[cb.value]) cb.checked = true;
      });
      syncCount();
    }

    // History modal
    const historyModal = document.getElementById('historyModal');
    if (historyModal) {
      const modalHistoryContent = document.getElementById('modalHistoryContent');
      historyModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        const history = button.getAttribute('data-history');
        modalHistoryContent.innerHTML = (!history || history.trim() === '')
          ? 'No Hardware item changed yet'
          : history.replace(/\n/g, '<br>');
      });
    }
  });

  // ─── Per-checkbox change → update sessionStorage ──────────────────────────
  document.addEventListener('change', function(e) {
    if (!e.target.classList.contains('row-checkbox')) return;
    if (allPagesMode) { clearAllPagesMode(); return; } // unchecking exits all-pages mode
    const stored = loadSelections();
    if (e.target.checked) stored[e.target.value] = true;
    else delete stored[e.target.value];
    saveSelections(stored);
    syncCount();
  });

  // ─── syncCount: update badge + delete button from sessionStorage ──────────
  function syncCount() {
    if (allPagesMode) return; // managed by activateAllPagesMode
    const stored = loadSelections();
    const total  = Object.keys(stored).length;
    document.getElementById('selectedCountText').textContent = `${total} item${total === 1 ? '' : 's'} selected`;
    document.getElementById('deleteSelectedLabel').textContent = 'Delete Selected';
    const deleteBtn = document.getElementById('deleteSelectedBtn');
    if (deleteBtn) deleteBtn.style.display = total > 0 ? 'inline-block' : 'none';

    const checkboxes = document.querySelectorAll('.row-checkbox');
    const allOnPage  = checkboxes.length > 0 && Array.from(checkboxes).every(cb => stored[cb.value]);
    document.getElementById('selectAllToolbar').checked = allOnPage;
    const headerCb = document.getElementById('selectAllHeader');
    if (headerCb) headerCb.checked = allOnPage;
    const btn = document.getElementById('selectAllBtn');
    if (btn) {
      btn.textContent = allOnPage ? 'Deselect All' : 'Select All';
      btn.className   = allOnPage ? 'btn btn-secondary btn-sm me-2 py-1' : 'btn btn-outline-secondary btn-sm me-2 py-1';
    }
  }

  // ─── toggleSelectAll (header/toolbar checkbox) ────────────────────────────
  function toggleSelectAll(master) {
    if (!master.checked && allPagesMode) { clearAllPagesMode(); return; }
    if (master.checked && !allPagesMode) {
      // First check all on this page; if TOTAL_PAGES > 1, activate all-pages mode
      if (TOTAL_PAGES > 1) { activateAllPagesMode(); sessionStorage.setItem('recyclebin_allpages','1'); return; }
    }
    const stored = loadSelections();
    document.querySelectorAll('.row-checkbox').forEach(cb => {
      cb.checked = master.checked;
      if (master.checked) stored[cb.value] = true; else delete stored[cb.value];
    });
    saveSelections(stored);
    document.getElementById('selectAllToolbar').checked = master.checked;
    const headerCb = document.getElementById('selectAllHeader');
    if (headerCb) headerCb.checked = master.checked;
    const btn = document.getElementById('selectAllBtn');
    if (btn) {
      btn.textContent = master.checked ? 'Deselect All' : 'Select All';
      btn.className   = master.checked ? 'btn btn-secondary btn-sm me-2 py-1' : 'btn btn-outline-secondary btn-sm me-2 py-1';
    }
    syncCount();
  }

  // ─── clickSelectAll ("Select All" button) ────────────────────────────────
  // If multiple pages exist → immediately selects ALL records across all pages.
  // Second click → clears everything.
  function clickSelectAll() {
    if (allPagesMode) { clearAllPagesMode(); sessionStorage.removeItem('recyclebin_allpages'); return; }

    if (TOTAL_PAGES > 1) {
      // Multi-page: enter all-pages mode directly
      activateAllPagesMode();
      sessionStorage.setItem('recyclebin_allpages', '1');
    } else {
      // Single page: normal select/deselect
      const checkboxes = document.querySelectorAll('.row-checkbox');
      if (checkboxes.length === 0) return;
      const stored = loadSelections();
      const isAllChecked = Array.from(checkboxes).every(cb => stored[cb.value]);
      checkboxes.forEach(cb => {
        cb.checked = !isAllChecked;
        if (!isAllChecked) stored[cb.value] = true; else delete stored[cb.value];
      });
      saveSelections(stored);
      syncCount();
    }
  }

  function updateSelectedCount() { syncCount(); }

  // ─── Submit handler ───────────────────────────────────────────────────────
  function submitBatchDelete() {
    if (allPagesMode) {
      // Server-side delete all matching current filters
      if (!confirm(`Are you sure you want to permanently delete ALL ${TOTAL_RECORDS} records across all ${TOTAL_PAGES} pages? This action CANNOT be undone.`)) return false;
      document.getElementById('deleteAllPagesFlag').value = '1';
      sessionStorage.removeItem('recyclebin_allpages');
      clearSelections();
      return true;
    }
    // Manual selection (cross-page via sessionStorage)
    const stored = loadSelections();
    const keys   = Object.keys(stored);
    if (keys.length === 0) return false;
    if (!confirm(`Are you sure you want to permanently delete the ${keys.length} selected item(s)? This action cannot be undone.`)) return false;
    const form = document.getElementById('batchDeleteForm');
    form.querySelectorAll('input[data-cross-page]').forEach(el => el.remove());
    keys.forEach(val => {
      const input = document.createElement('input');
      input.type  = 'hidden';
      input.name  = 'selected_items[]';
      input.value = val;
      input.setAttribute('data-cross-page', '1');
      form.appendChild(input);
    });
    clearSelections();
    return true;
  }

  function confirmRestore(purbaniSerialNumber, uniqueCode) {
    if (confirm('Are you sure you want to restore this item?')) {
      window.location.href = `recyclebin.php?action=restore&purbani_serial_number=${encodeURIComponent(purbaniSerialNumber)}&unique_code=${encodeURIComponent(uniqueCode)}`;
    }
  }

  function confirmDelete(purbaniSerialNumber, uniqueCode) {
    if (confirm('Are you sure you want to permanently delete this item? This action cannot be undone.')) {
      window.location.href = 'recyclebin.php?action=delete&purbani_serial_number=' + encodeURIComponent(purbaniSerialNumber) + '&unique_code=' + encodeURIComponent(uniqueCode);
    }
  }
</script>

  // On page load: restore checkbox states from storage and sync count
  document.addEventListener('DOMContentLoaded', function() {
    const stored = loadSelections();
    document.querySelectorAll('.row-checkbox').forEach(cb => {
      if (stored[cb.value]) cb.checked = true;
    });
    syncCount();

    // History modal
    const historyModal = document.getElementById('historyModal');
    if (historyModal) {
      const modalHistoryContent = document.getElementById('modalHistoryContent');
      historyModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        const history = button.getAttribute('data-history');
        modalHistoryContent.innerHTML = (!history || history.trim() === '')
          ? 'No Hardware item changed yet'
          : history.replace(/\n/g, '<br>');
      });
    }
  });

  // Whenever a row checkbox changes, update storage
  document.addEventListener('change', function(e) {
    if (!e.target.classList.contains('row-checkbox')) return;
    const stored = loadSelections();
    if (e.target.checked) {
      stored[e.target.value] = true;
    } else {
      delete stored[e.target.value];
    }
    saveSelections(stored);
    syncCount();
  });

  // Sync the count badge and Delete button visibility from storage
  function syncCount() {
    const stored = loadSelections();
    const total = Object.keys(stored).length;
    document.getElementById('selectedCountText').textContent =
      `${total} item${total === 1 ? '' : 's'} selected`;

    const deleteBtn = document.getElementById('deleteSelectedBtn');
    if (deleteBtn) deleteBtn.style.display = total > 0 ? 'inline-block' : 'none';

    // Sync current-page checkboxes vs. stored state
    const checkboxes = document.querySelectorAll('.row-checkbox');
    const allOnPageChecked = checkboxes.length > 0 &&
      Array.from(checkboxes).every(cb => stored[cb.value]);
    document.getElementById('selectAllToolbar').checked = allOnPageChecked;
    const headerCb = document.getElementById('selectAllHeader');
    if (headerCb) headerCb.checked = allOnPageChecked;

    const btn = document.getElementById('selectAllBtn');
    if (btn) {
      btn.textContent = allOnPageChecked ? 'Deselect All' : 'Select All';
      btn.className = allOnPageChecked
        ? 'btn btn-secondary btn-sm me-2 py-1'
        : 'btn btn-outline-secondary btn-sm me-2 py-1';
    }
  }

  // Select/deselect all visible rows AND update storage
  function toggleSelectAll(master) {
    const stored = loadSelections();
    document.querySelectorAll('.row-checkbox').forEach(cb => {
      cb.checked = master.checked;
      if (master.checked) stored[cb.value] = true;
      else delete stored[cb.value];
    });
    saveSelections(stored);

    document.getElementById('selectAllToolbar').checked = master.checked;
    const headerCb = document.getElementById('selectAllHeader');
    if (headerCb) headerCb.checked = master.checked;

    const btn = document.getElementById('selectAllBtn');
    if (btn) {
      btn.textContent = master.checked ? 'Deselect All' : 'Select All';
      btn.className = master.checked
        ? 'btn btn-secondary btn-sm me-2 py-1'
        : 'btn btn-outline-secondary btn-sm me-2 py-1';
    }
    syncCount();
  }

  function clickSelectAll() {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    if (checkboxes.length === 0) return;
    const stored = loadSelections();
    const isAllChecked = Array.from(checkboxes).every(cb => stored[cb.value]);
    checkboxes.forEach(cb => {
      cb.checked = !isAllChecked;
      if (!isAllChecked) stored[cb.value] = true;
      else delete stored[cb.value];
    });
    saveSelections(stored);
    syncCount();
  }

  // Keep legacy function name in case anything else calls it
  function updateSelectedCount() { syncCount(); }

  // Submit: inject ALL stored selections as hidden inputs, then confirm
  function submitBatchDelete() {
    const stored = loadSelections();
    const keys = Object.keys(stored);
    if (keys.length === 0) return false;
    if (!confirm(`Are you sure you want to permanently delete all ${keys.length} selected item(s) across ALL pages? This action cannot be undone.`)) {
      return false;
    }
    const form = document.getElementById('batchDeleteForm');
    // Remove any previously injected hidden inputs
    form.querySelectorAll('input[data-cross-page]').forEach(el => el.remove());
    // Inject one hidden input per selected item
    keys.forEach(val => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'selected_items[]';
      input.value = val;
      input.setAttribute('data-cross-page', '1');
      form.appendChild(input);
    });
    // Clear storage after successful submission
    clearSelections();
    return true; // allow form to submit
  }

  function confirmRestore(purbaniSerialNumber, uniqueCode) {
    if (confirm('Are you sure you want to restore this item?')) {
      window.location.href = `recyclebin.php?action=restore&purbani_serial_number=${encodeURIComponent(purbaniSerialNumber)}&unique_code=${encodeURIComponent(uniqueCode)}`;
    }
  }

  function confirmDelete(purbaniSerialNumber, uniqueCode) {
    if (confirm("Are you sure you want to permanently delete this item? This action cannot be undone.")) {
      window.location.href = "recyclebin.php?action=delete&purbani_serial_number=" + encodeURIComponent(purbaniSerialNumber) + "&unique_code=" + encodeURIComponent(uniqueCode);
    }
  }
</script>
</body>
</html>
