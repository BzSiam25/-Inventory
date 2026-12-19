<?php
// Include the database connection
include('config.php');
require_once __DIR__.'/recycle_asset_safety.php';

if(session_status()===PHP_SESSION_NONE)session_start();
if (!isset($_SESSION['emp_id'])) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}
$emp_id = $_SESSION['emp_id'];
$is_super_admin = is_super_admin();
$user_company = get_user_company();
$message = "";

// =========================================================================
// 1. DYNAMIC BATCH DELETE (SELECTED ITEMS OR ALL MATCHING FILTERED PAGES)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_GET['action']) && $_GET['action'] == 'delete_batch') {

  // Case A: Delete All Matching Filtered Pages
  if (isset($_POST['delete_all_pages']) && $_POST['delete_all_pages'] === '1') {
    $d_where  = ['1=1'];
    $d_params = [];
    if (!empty($_POST['f_search'])) {
      $d_where[] = '(serial_no LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search)';
      $d_params[':search'] = '%' . $_POST['f_search'] . '%';
    }
    if (!$is_super_admin) {
      $d_where[] = 'company_code = :company';
      $d_params[':company'] = $user_company;
    } elseif (!empty($_POST['f_company'])) {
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

      // Fetch matching serial numbers from recycle_bin
      $fetch = $pdo->prepare("SELECT purbani_serial_number FROM recycle_bin WHERE $d_where_sql");
      foreach ($d_params as $k => $v) $fetch->bindValue($k, $v);
      $fetch->execute();
      $serials = $fetch->fetchAll(PDO::FETCH_COLUMN);

      if (!empty($serials)) {
        // Permanently delete from central assets table in chunks
        $chunks = array_chunk($serials, 200);
        foreach ($chunks as $chunk) {
          $ph = implode(',', array_fill(0, count($chunk), '?'));
          $del_assets = $pdo->prepare("DELETE FROM assets WHERE delete_flag = 1 AND purbani_serial_number IN ($ph)");
          $del_assets->execute($chunk);
        }
      }

      // Delete from recycle_bin table
      $del_all = $pdo->prepare("DELETE FROM recycle_bin WHERE $d_where_sql");
      foreach ($d_params as $k => $v) $del_all->bindValue($k, $v);
      $del_all->execute();

      $pdo->commit();
      $_SESSION['message']    = 'All ' . count($serials) . ' matching records have been permanently deleted from both the database and recycle bin!';
      $_SESSION['alert_type'] = 'success';
      header('Location: recyclebin.php?status=deleted_batch');
      exit;
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $_SESSION['message']    = 'Error deleting all records: ' . $e->getMessage();
      $_SESSION['alert_type'] = 'danger';
      header('Location: recyclebin.php?status=error');
      exit;
    }
  }

  // Case B: Delete Selected Specific Items
  if (isset($_POST['selected_items']) && !empty($_POST['selected_items'])) {
    $selected_items = $_POST['selected_items'];
    try {
      $pdo->beginTransaction();
      $serials = [];
      foreach ($selected_items as $item_val) {
        $parts = explode('|', $item_val);
        $ps = trim($parts[0] ?? '');
        if (!empty($ps)) {
          $serials[] = $ps;
        }
      }

      if (!empty($serials)) {
        if (!$is_super_admin) {
          $ph_chk = implode(',', array_fill(0, count($serials), '?'));
          $chk_stmt = $pdo->prepare("SELECT purbani_serial_number FROM recycle_bin WHERE company_code = ? AND purbani_serial_number IN ($ph_chk)");
          $chk_stmt->execute(array_merge([$user_company], $serials));
          $serials = $chk_stmt->fetchAll(PDO::FETCH_COLUMN);
        }
      }

      if (!empty($serials)) {
        $chunks = array_chunk($serials, 200);
        foreach ($chunks as $chunk) {
          $ph = implode(',', array_fill(0, count($chunk), '?'));
          // 1. Delete permanently from central assets table
          $del_assets = $pdo->prepare("DELETE FROM assets WHERE delete_flag = 1 AND purbani_serial_number IN ($ph)");
          $del_assets->execute($chunk);

          // 2. Delete from recycle_bin table
          $del_rc = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number IN ($ph)");
          $del_rc->execute($chunk);
        }
      }

      $pdo->commit();
      $_SESSION['message']    = count($serials) . ' item(s) have been permanently deleted from both the database and recycle bin!';
      $_SESSION['alert_type'] = 'success';
      header('Location: recyclebin.php?status=deleted_batch');
      exit;
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $_SESSION['message']    = 'Error in batch deletion: ' . $e->getMessage();
      $_SESSION['alert_type'] = 'danger';
      header('Location: recyclebin.php?status=error');
      exit;
    }
  }
}

// =========================================================================
// 2. DYNAMIC EMPTY RECYCLE BIN (DELETE ALL RECORDS PERMANENTLY)
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] == 'delete_all') {
  try {
    $pdo->beginTransaction();

    if (!$is_super_admin) {
      $fetch = $pdo->prepare("SELECT purbani_serial_number FROM recycle_bin WHERE company_code = ?");
      $fetch->execute([$user_company]);
      $serials = $fetch->fetchAll(PDO::FETCH_COLUMN);
    } else {
      // Fetch all serials in recycle_bin
      $serials = $pdo->query("SELECT purbani_serial_number FROM recycle_bin")->fetchAll(PDO::FETCH_COLUMN);
    }

    if (!empty($serials)) {
      $chunks = array_chunk($serials, 200);
      foreach ($chunks as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $del_assets = $pdo->prepare("DELETE FROM assets WHERE delete_flag = 1 AND purbani_serial_number IN ($ph)");
        $del_assets->execute($chunk);
      }
    }

    // Completely empty recycle_bin table (company-scoped if not super admin)
    if (!$is_super_admin) {
      $del_rc = $pdo->prepare("DELETE FROM recycle_bin WHERE company_code = ?");
      $del_rc->execute([$user_company]);
    } else {
      $pdo->exec("DELETE FROM recycle_bin");
    }

    $pdo->commit();
    $_SESSION['message']    = 'Recycle Bin has been completely emptied! All ' . count($serials) . ' records were permanently removed from the database.';
    $_SESSION['alert_type'] = 'success';
    header('Location: recyclebin.php?status=emptied');
    exit;
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['message']    = 'Error emptying recycle bin: ' . $e->getMessage();
    $_SESSION['alert_type'] = 'danger';
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

// =========================================================================
// 3. DYNAMIC RESTORE BATCH (SELECTED ITEMS)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_GET['action']) && $_GET['action'] == 'restore_batch') {
  if (isset($_POST['selected_items']) && !empty($_POST['selected_items'])) {
    $selected_items = $_POST['selected_items'];
    try {
      $pdo->beginTransaction();
      $serials = [];
      foreach ($selected_items as $item_val) {
        $parts = explode('|', $item_val);
        $ps = trim($parts[0] ?? '');
        if (!empty($ps)) {
          $serials[] = $ps;
        }
      }

      if (!empty($serials)) {
        if (!$is_super_admin) {
          $ph_chk = implode(',', array_fill(0, count($serials), '?'));
          $chk_stmt = $pdo->prepare("SELECT purbani_serial_number FROM recycle_bin WHERE company_code = ? AND purbani_serial_number IN ($ph_chk)");
          $chk_stmt->execute(array_merge([$user_company], $serials));
          $serials = $chk_stmt->fetchAll(PDO::FETCH_COLUMN);
        }
      }

      if (!empty($serials)) {
        $chunks = array_chunk($serials, 200);
        foreach ($chunks as $chunk) {
          $ph = implode(',', array_fill(0, count($chunk), '?'));
          // Restore in assets table
          assert_recycle_restore_has_no_active_conflict($pdo,$chunk);
          $pdo->prepare("UPDATE assets SET delete_flag = 0 WHERE delete_flag = 1 AND purbani_serial_number IN ($ph)")->execute($chunk);
          // Delete from recycle_bin table
          $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number IN ($ph)")->execute($chunk);
        }
      }

      $pdo->commit();
      $_SESSION['message']    = 'Selected ' . count($serials) . ' item(s) have been successfully restored!';
      $_SESSION['alert_type'] = 'success';
      header('Location: recyclebin.php?status=restored');
      exit;
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $_SESSION['message']    = 'Error in batch restore: ' . $e->getMessage();
      $_SESSION['alert_type'] = 'danger';
      header('Location: recyclebin.php?status=error');
      exit;
    }
  }
}

// =========================================================================
// 4. DYNAMIC RESTORE ALL
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] == 'restore_all') {
  try {
    $pdo->beginTransaction();

    if (!$is_super_admin) {
      $fetch = $pdo->prepare("SELECT purbani_serial_number FROM recycle_bin WHERE company_code = ?");
      $fetch->execute([$user_company]);
      $serials = $fetch->fetchAll(PDO::FETCH_COLUMN);
    } else {
      $serials = $pdo->query("SELECT purbani_serial_number FROM recycle_bin")->fetchAll(PDO::FETCH_COLUMN);
    }

    if (!empty($serials)) {
      $chunks = array_chunk($serials, 200);
      foreach ($chunks as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        assert_recycle_restore_has_no_active_conflict($pdo,$chunk);
          $pdo->prepare("UPDATE assets SET delete_flag = 0 WHERE delete_flag = 1 AND purbani_serial_number IN ($ph)")->execute($chunk);
      }
      if (!$is_super_admin) {
        $del_rc = $pdo->prepare("DELETE FROM recycle_bin WHERE company_code = ?");
        $del_rc->execute([$user_company]);
      } else {
        $pdo->exec("DELETE FROM recycle_bin");
      }
    }

    $pdo->commit();
    $_SESSION['message']    = 'All ' . count($serials) . ' items have been successfully restored!';
    $_SESSION['alert_type'] = 'success';
    header('Location: recyclebin.php?status=restored');
    exit;
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['message']    = 'Error restoring items: ' . $e->getMessage();
    $_SESSION['alert_type'] = 'danger';
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

// =========================================================================
// 5. DYNAMIC SINGLE DELETE (PERMANENT)
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['purbani_serial_number'])) {
  $purbani_serial_number = trim($_GET['purbani_serial_number']);

  try {
    $pdo->beginTransaction();

    if (!$is_super_admin) {
      $chk = $pdo->prepare("SELECT COUNT(*) FROM recycle_bin WHERE purbani_serial_number = ? AND company_code = ?");
      $chk->execute([$purbani_serial_number, $user_company]);
      if ($chk->fetchColumn() == 0) {
        $_SESSION['message'] = "Permission denied: You can only delete items from your assigned company.";
        $_SESSION['alert_type'] = "danger";
        header('Location: recyclebin.php?status=error');
        exit;
      }
    }

    // 1. Delete permanently from central assets table
    $delete_stmt = $pdo->prepare("DELETE FROM assets WHERE delete_flag = 1 AND purbani_serial_number = :purbani_serial_number");
    $delete_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);

    // 2. Delete from recycle_bin table
    $delete_recycle_stmt = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :purbani_serial_number");
    $delete_recycle_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);

    $pdo->commit();
    $_SESSION['message']    = "Item '{$purbani_serial_number}' has been permanently deleted from both the database and recycle bin!";
    $_SESSION['alert_type'] = "success";
    header('Location: recyclebin.php?status=deleted');
    exit;
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['message']    = "Error: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger";
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

// =========================================================================
// 6. DYNAMIC SINGLE RESTORE
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] == 'restore' && isset($_GET['purbani_serial_number'])) {
  $purbani_serial_number = trim($_GET['purbani_serial_number']);

  try {
    $pdo->beginTransaction();

    if (!$is_super_admin) {
      $chk = $pdo->prepare("SELECT COUNT(*) FROM recycle_bin WHERE purbani_serial_number = ? AND company_code = ?");
      $chk->execute([$purbani_serial_number, $user_company]);
      if ($chk->fetchColumn() == 0) {
        $_SESSION['message'] = "Permission denied: You can only restore items from your assigned company.";
        $_SESSION['alert_type'] = "danger";
        header('Location: recyclebin.php?status=error');
        exit;
      }
    }

    // 1. Update delete_flag in assets table
    assert_recycle_restore_has_no_active_conflict($pdo,[$purbani_serial_number]);
    $update_stmt = $pdo->prepare("UPDATE assets SET delete_flag = 0 WHERE delete_flag = 1 AND purbani_serial_number = :purbani_serial_number");
    $update_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);

    // 2. Delete item from recycle_bin table
    $delete_stmt = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :purbani_serial_number");
    $delete_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);

    $pdo->commit();
    $_SESSION['message']    = "Item '{$purbani_serial_number}' has been successfully restored!";
    $_SESSION['alert_type'] = "success";
    header('Location: recyclebin.php?status=restored');
    exit;
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['message']    = "Error: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger";
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

// =========================================================================
// PAGINATION, DYNAMIC CATEGORIES & FILTERS
// =========================================================================
$records_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

$factory_names = get_factory_names();

// Fetch all dynamic categories for dropdown filter
$all_categories = [];
try {
    $cat_stmt = $pdo->query("SELECT short_name, name FROM categories WHERE short_name IS NOT NULL AND short_name != '' ORDER BY name ASC");
    while ($cr = $cat_stmt->fetch(PDO::FETCH_ASSOC)) {
        $all_categories[$cr['short_name']] = str_replace('_', ' ', $cr['name']);
    }
} catch (Exception $e) {}
if (empty($all_categories)) {
    $all_categories = [
        'SVR' => 'Server', 'LP' => 'Laptop', 'DC' => 'Desktop PC', 'PNTR' => 'Printer',
        'SCN' => 'Scanner', 'RT' => 'Router and AP', 'SW' => 'Switch', 'PHTR' => 'Photocopier',
        'DVR' => 'DVR/NVR', 'CCTV' => 'CCTV', 'PRJ' => 'Projector', 'PBX' => 'PABX',
        'ATT' => 'Attendance Device', 'OTH' => 'Accessories and Others'
    ];
}

// Filters
$search = isset($_GET['search']) ? htmlspecialchars(trim($_GET['search'])) : '';
$company_filter = $is_super_admin ? (isset($_GET['company']) ? htmlspecialchars(trim($_GET['company'])) : '') : $user_company;
$unique_code_filter = isset($_GET['unique_code']) ? htmlspecialchars(trim($_GET['unique_code'])) : '';
$date_filter = isset($_GET['date']) ? htmlspecialchars(trim($_GET['date'])) : ''; 
$status_filter = isset($_GET['status']) ? htmlspecialchars(trim($_GET['status'])) : ''; 

$where_clauses = ["1=1"];
$params = [];

if ($search) {
  $where_clauses[] = "(serial_no LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search)";
  $params[':search'] = "%$search%";
}
if (!$is_super_admin) {
  $where_clauses[] = "company_code = :user_company_lock";
  $params[':user_company_lock'] = $user_company;
} elseif ($company_filter) {
  $where_clauses[] = "company_code = :company";
  $params[':company'] = $company_filter;
}
if ($unique_code_filter) {
  $where_clauses[] = "unique_code = :unique_code";
  $params[':unique_code'] = $unique_code_filter;
}
if ($date_filter) {
  $where_clauses[] = "assign_date LIKE :date";
  $params[':date'] = "%$date_filter%";
}

$where_sql = implode(' AND ', $where_clauses);

// Fetch total count
$total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM recycle_bin WHERE $where_sql");
foreach ($params as $key => $val) {
  $total_items_stmt->bindValue($key, $val);
}
$total_items_stmt->execute();
$total_items = (int)$total_items_stmt->fetch()['total'];

$total_pages = ceil($total_items / $records_per_page);

// Fetch current page data
$stmt = $pdo->prepare("SELECT recycle_bin.*, EXISTS(SELECT 1 FROM assets active_asset WHERE active_asset.purbani_serial_number COLLATE utf8mb4_unicode_ci=recycle_bin.purbani_serial_number COLLATE utf8mb4_unicode_ci AND active_asset.delete_flag=0) AS active_serial_conflict FROM recycle_bin WHERE $where_sql ORDER BY created_at DESC, purbani_serial_number DESC LIMIT :offset, :limit");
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
  <title>Recycle Bin - Inventory System</title>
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
      
      .status-pill { padding: 0.25rem 0.6rem; border-radius: 20px; font-size: 0.7rem; font-weight: 600; display: inline-block; white-space: nowrap; }
      .pill-warning { background: #FFFBEB; color: #D97706; }
      .pill-success { background: #ECFDF5; color: #10B981; }

      .action-group { display: flex; gap: 4px; }
      .btn-icon { width: 28px; height: 28px; border-radius: 6px; border: 1px solid #E2E8F0; display: inline-flex; align-items: center; justify-content: center; background: #ffffff; font-size: 0.75rem; text-decoration: none; cursor: pointer; transition: 0.2s; }
      .btn-icon-view { color: #3B82F6; }
      .btn-icon-restore { color: #10B981; }
      .btn-icon-delete { color: #EF4444; }
      .btn-icon:hover { background: #F8FAFC; border-color: #CBD5E1; }

      .form-check-input { width: 16px; height: 16px; margin-top: 0; border-color: #CBD5E1; }
      .form-check-input:checked { background-color: #3B82F6; border-color: #3B82F6; }

      .table-footer { padding: 1rem 1.25rem; display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; color: #64748B; }
      .pagination { margin: 0; gap: 4px; }
      .page-item .page-link { border: 1px solid #E2E8F0; color: #475569; border-radius: 6px; padding: 0.4rem 0.75rem; font-weight: 500; font-size: 0.8rem; }
      .page-item.active .page-link { background: #3B82F6; color: white; border-color: #3B82F6; }
      .page-item.disabled .page-link { color: #94A3B8; background: #F8FAFC; }
  </style>
  <link rel="stylesheet" href="css/recyclebin_page.css?v=20261027-2">
</head>
<body class="recyclebin-page">
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto;">
  
  <div class="page-wrapper">
    
    <!-- Header -->
    <div class="recycle-page-heading">
      <div>
        <h2 class="page-title"><i class="fas fa-trash-restore text-primary"></i> Recycle Bin</h2>
        <p class="page-subtitle mb-0">Manage deleted inventory assets and restore or permanently remove them.</p>
      </div>
      <span class="recycle-record-count"><strong><?= number_format($total_items) ?></strong> matching items</span>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
      <div class="recycle-section-label"><i class="fas fa-sliders" aria-hidden="true"></i> Find deleted assets</div>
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
            <?php if ($is_super_admin): ?>
            <select class="form-select" name="company" onchange="document.getElementById('filterForm').submit();">
              <option value="">All Companies</option>
              <?php foreach ($factory_names as $code => $name): ?>
                <option value="<?= htmlspecialchars($code) ?>" <?= $company_filter === $code ? 'selected' : '' ?>><?= htmlspecialchars($name) ?> (<?= htmlspecialchars($code) ?>)</option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
            <input type="text" class="form-control" value="<?= htmlspecialchars($factory_names[$user_company] ?? $user_company) ?> (<?= htmlspecialchars($user_company) ?>)" readonly style="background:#f8fafc; color:#8898aa;">
            <?php endif; ?>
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
        
        <div class="d-flex justify-content-between align-items-center mt-3">
          <div>
            <a href="recyclebin.php" class="btn btn-outline-secondary btn-sm font-weight-bold"><i class="fas fa-sync-alt me-1"></i> Reset Filters</a>
          </div>
        </div>
      </form>
    </div>

    <!-- Table Section -->
    <form action="recyclebin.php?action=delete_batch" method="POST" id="batchDeleteForm">
      <!-- Hidden filter values so delete_all_pages can rebuild the WHERE clause -->
      <input type="hidden" name="f_search"      value="<?= htmlspecialchars($search) ?>">
      <input type="hidden" name="f_company"     value="<?= htmlspecialchars($is_super_admin ? $company_filter : $user_company) ?>">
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
            <?php if ($total_items > 0): ?>
            <button type="button" class="btn btn-outline-danger btn-sm py-1 font-weight-bold" onclick="confirmEmptyRecycleBin();"><i class="fas fa-trash-alt me-1"></i> Empty Recycle Bin</button>
            <button type="button" class="btn btn-success btn-sm py-1 font-weight-bold" onclick="confirmRestoreAll();"><i class="fas fa-undo-alt me-1"></i> Restore All</button>
            <?php endif; ?>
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
                      <?= htmlspecialchars($item['company_code'] ?? 'HO') ?>
                    </td>
                    <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                    <td><strong><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></strong></td>
                    <td><?= htmlspecialchars($item['type'] ?? $item['item_name'] ?? 'Asset') ?></td>
                    <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['existing_user_name'] ?? 'Admin User') ?></td>
                    <td><?= htmlspecialchars($item['assign_date'] ?? date('Y-m-d')) ?></td>
                    <td><span class="status-pill pill-warning">Archived record</span><?php if(!empty($item['active_serial_conflict'])):?><small class="d-block text-danger mt-1">Serial also used by a current device</small><?php endif;?></td>
                    <td class="text-end">
                      <div class="action-group justify-content-end">
                        <button type="button" class="btn-icon btn-icon-view" data-bs-toggle="modal" data-bs-target="#historyModal" data-history="<?= !empty($item['h_w_replace_history']) ? str_replace("\n", '<br>', htmlspecialchars($item['h_w_replace_history'])) : '' ?>" title="View History">
                          <i class="far fa-eye"></i>
                        </button>
                        <button type="button" class="btn-icon btn-icon-restore" <?= !empty($item['active_serial_conflict']) ? 'disabled aria-label="Restore blocked: serial used by current device"' : '' ?> onclick="confirmRestore('<?= $item['purbani_serial_number'] ?>')" title="Restore">
                          <i class="fas fa-undo"></i>
                        </button>
                        <button type="button" class="btn-icon btn-icon-delete" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>')" title="Permanently Delete">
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
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  const TOTAL_RECORDS  = <?= (int)$total_items ?>;
  const TOTAL_PAGES    = <?= (int)$total_pages ?>;
  const PAGE_SIZE      = <?= (int)$records_per_page ?>;

  const STORAGE_KEY = 'recyclebin_selected';
  function loadSelections() {
    try { return JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}'); } catch(e) { return {}; }
  }
  function saveSelections(map) { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(map)); }
  function clearSelections()   { sessionStorage.removeItem(STORAGE_KEY); }

  let allPagesMode = false;

  function activateAllPagesMode() {
    allPagesMode = true;
    clearSelections();
    document.getElementById('deleteAllPagesFlag').value = '1';
    document.getElementById('allPagesBanner').style.display = 'block';
    document.getElementById('selectedCountText').textContent = `All ${TOTAL_RECORDS} records selected`;
    document.getElementById('deleteSelectedLabel').textContent = `Delete All ${TOTAL_RECORDS} Records`;
    const deleteBtn = document.getElementById('deleteSelectedBtn');
    if (deleteBtn) deleteBtn.style.display = 'inline-block';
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

  document.addEventListener('DOMContentLoaded', function() {
    if (sessionStorage.getItem('recyclebin_allpages') === '1') {
      activateAllPagesMode();
    } else {
      const stored = loadSelections();
      document.querySelectorAll('.row-checkbox').forEach(cb => {
        if (stored[cb.value]) cb.checked = true;
      });
      syncCount();
    }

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

  document.addEventListener('change', function(e) {
    if (!e.target.classList.contains('row-checkbox')) return;
    if (allPagesMode) { clearAllPagesMode(); return; }
    const stored = loadSelections();
    if (e.target.checked) stored[e.target.value] = true;
    else delete stored[e.target.value];
    saveSelections(stored);
    syncCount();
  });

  function syncCount() {
    if (allPagesMode) return;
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

  function toggleSelectAll(master) {
    if (!master.checked && allPagesMode) { clearAllPagesMode(); return; }
    if (master.checked && !allPagesMode) {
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

  function clickSelectAll() {
    if (allPagesMode) { clearAllPagesMode(); sessionStorage.removeItem('recyclebin_allpages'); return; }

    if (TOTAL_PAGES > 1) {
      activateAllPagesMode();
      sessionStorage.setItem('recyclebin_allpages', '1');
    } else {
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

  function submitBatchDelete() {
    if (allPagesMode) {
      if (!confirm(`Are you sure you want to permanently delete ALL ${TOTAL_RECORDS} records from the entire database? This action CANNOT be undone.`)) return false;
      document.getElementById('deleteAllPagesFlag').value = '1';
      sessionStorage.removeItem('recyclebin_allpages');
      clearSelections();
      return true;
    }
    const stored = loadSelections();
    const keys   = Object.keys(stored);
    if (keys.length === 0) return false;
    if (!confirm(`Are you sure you want to permanently delete the ${keys.length} selected item(s) from the database? This action cannot be undone.`)) return false;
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

  function confirmDelete(purbaniSerialNumber) {
    if (confirm(`Are you sure you want to permanently delete item '${purbaniSerialNumber}' from the entire database? This action cannot be undone.`)) {
      window.location.href = 'recyclebin.php?action=delete&purbani_serial_number=' + encodeURIComponent(purbaniSerialNumber);
    }
  }

  function confirmEmptyRecycleBin() {
    if (confirm('Are you sure you want to permanently delete ALL items in the Recycle Bin from the entire database? This action CANNOT be undone.')) {
      window.location.href = 'recyclebin.php?action=delete_all';
    }
  }

  function confirmRestore(purbaniSerialNumber) {
    if (confirm(`Are you sure you want to restore item '${purbaniSerialNumber}'?`)) {
      window.location.href = 'recyclebin.php?action=restore&purbani_serial_number=' + encodeURIComponent(purbaniSerialNumber);
    }
  }

  function confirmRestoreAll() {
    if (confirm('Are you sure you want to restore ALL items currently in the recycle bin?')) {
      window.location.href = 'recyclebin.php?action=restore_all';
    }
  }
</script>
</body>
</html>
