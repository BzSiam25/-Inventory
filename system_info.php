<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || empty($_SESSION['logged_in'])) {
    header("Location: login.php");
    exit();
}

// Require password re-authentication for the currently logged-in account
check_sensitive_page_auth($pdo, 'system_info', 'System Information');

$emp_id = isset($_SESSION['emp_id']) ? intval($_SESSION['emp_id']) : 0;
$is_admin = !empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_factory = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : '';

if (!$is_admin && !empty($emp_id) && isset($pdo)) {
    try {
        $chk_sa = $pdo->prepare("SELECT id FROM admin WHERE emp_id = ?");
        $chk_sa->execute([$emp_id]);
        if ($chk_sa->fetch()) {
            $is_admin = true;
            $_SESSION['is_admin'] = 1;
            $_SESSION['role'] = 'admin';
        } else {
            if (empty($user_factory)) {
                $chk_u = $pdo->prepare("SELECT factory_name FROM users WHERE emp_id = ?");
                $chk_u->execute([$emp_id]);
                $u_row = $chk_u->fetch(PDO::FETCH_ASSOC);
                if ($u_row) {
                    $user_factory = $u_row['factory_name'];
                    $_SESSION['factory_name'] = $user_factory;
                }
            }
        }
    } catch (Exception $e) {}
}

$factory_names = get_factory_names();
$is_ho_user = $is_admin || (strtoupper(trim((string)$user_factory)) === 'HO');

// Handle Delete request
$message = '';
if (isset($_GET['delete_id'])) {
  $delete_id = intval($_GET['delete_id']);
  try {
    if ($is_ho_user) {
      // HO user / Admin can delete any record
      $del_stmt = $pdo->prepare("DELETE FROM system_info WHERE id = ?");
      $del_stmt->execute([$delete_id]);
    } elseif ($user_factory) {
      // Non-HO user can only delete records from their factory
      $del_stmt = $pdo->prepare("DELETE FROM system_info WHERE id = ? AND company = ?");
      $del_stmt->execute([$delete_id, $user_factory]);
    }

    if ($del_stmt->rowCount() > 0) {
      $message = "Record deleted successfully.";
    } else {
      $message = "Failed to delete record or unauthorized.";
    }
  } catch (PDOException $e) {
    $message = "Database error: " . $e->getMessage();
  }
}

//export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  try {
    if ($is_ho_user) {
      $export_stmt = $pdo->query("SELECT * FROM system_info ORDER BY id ASC");
    } elseif ($user_factory) {
      $export_stmt = $pdo->prepare("SELECT * FROM system_info WHERE company = ? ORDER BY id ASC");
      $export_stmt->execute([$user_factory]);
    } else {
      die("No data to export.");
    }

    $export_records = $export_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Clear any existing output buffer
    if (ob_get_length()) {
      ob_end_clean();
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="system_info_export.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // UTF-8 BOM
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // CSV Header Row
    fputcsv($output, [
      'ID',
      'Company',
      'Device Type',
      'Installed Services',
      'Host Name',
      'IP Address',
      'Gateway',
      'Login URL',
      'Login Port',
      'SSH Port',
      'Other Device Port',
      'Login User',
      'Login Password',
      'DB User',
      'DB Password',
      'DB Version',
      'WiFi SSID',
      'SSID Password',
      'WiFi Mode',
      'Installed Location',
      'P2P',
      'SN',
      'Others Info',
      'Remarks'
    ]);

    // Write data
    foreach ($export_records as $row) {
      fputcsv($output, [
        $row['id'],
        $row['company'],
        $row['device_type'],
        $row['installed_services'],
        $row['Host_name'],
        $row['ip_address'],
        $row['gateway'],
        $row['login_url'],
        $row['login_port'],
        $row['ssh_port'],
        $row['other_device_port'],
        $row['login_user'],
        $row['login_password'],
        $row['db_user'],
        $row['db_password'],
        $row['db_version'],
        $row['wifi_ssid'],
        $row['ssid_password'],
        $row['wifi_mode'],
        $row['installed_location'],
        $row['p2p'],
        $row['sn'],
        $row['others_info'],
        $row['remarks']
      ]);
    }

    fclose($output);
    exit;
  } catch (PDOException $e) {
    die("Database error during export: " . $e->getMessage());
  }
}


// Handle Insert / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = $_POST['id'] ?? '';
  $company = $_POST['company'];
  $device_type = $_POST['device_type'] ?? null;
  $installed_services = $_POST['installed_services'] ?? null;
  $Host_name = $_POST['Host_name'] ?? null;
  $ip_address = $_POST['ip_address'] ?? null;
  $gateway = $_POST['gateway'] ?? null;
  $login_url = $_POST['login_url'] ?? null;
  $login_port = $_POST['login_port'] !== '' ? intval($_POST['login_port']) : null;
  $ssh_port = $_POST['ssh_port'] !== '' ? intval($_POST['ssh_port']) : null;
  $other_device_port = $_POST['other_device_port'] !== '' ? intval($_POST['other_device_port']) : null;
  $login_user = $_POST['login_user'] ?? null;
  $login_password = $_POST['login_password'] ?? null;
  $db_user = $_POST['db_user'] ?? null;
  $db_password = $_POST['db_password'] ?? null;
  $db_version = $_POST['db_version'] ?? null;
  $wifi_ssid = $_POST['wifi_ssid'] ?? null;
  $ssid_password = $_POST['ssid_password'] ?? null;
  $wifi_mode = $_POST['wifi_mode'] ?? null;
  $installed_location = $_POST['installed_location'] ?? null;
  $p2p = $_POST['p2p'] ?? null;
  $sn = $_POST['sn'] ?? null;
  $others_info = $_POST['others_info'] ?? null;
  $remarks = $_POST['remarks'] ?? null;

  try {
    // For non-HO users, ensure they can only add/update records for their factory
    if (!$is_ho_user) {
      $company = $user_factory;
    }
    if (!$is_ho_user && $id) {
      $chk_own = $pdo->prepare("SELECT id FROM system_info WHERE id = ? AND company = ?");
      $chk_own->execute([$id, $user_factory]);
      if (!$chk_own->fetch()) {
        $message = "Unauthorized: You can only edit records for your factory.";
        goto skip_sys_save;
      }
    }

    if ($id) {
      $stmt = $pdo->prepare("UPDATE system_info SET company=?, device_type=?, installed_services=?, Host_name=?, ip_address=?, gateway=?, login_url=?, login_port=?, ssh_port=?, other_device_port=?, login_user=?, login_password=?, db_user=?, db_password=?, db_version=?, wifi_ssid=?, ssid_password=?, wifi_mode=?, installed_location=?, p2p=?, sn=?, others_info=?, remarks=? WHERE id=?");
      $stmt->execute([
        $company,
        $device_type,
        $installed_services,
        $Host_name,
        $ip_address,
        $gateway,
        $login_url,
        $login_port,
        $ssh_port,
        $other_device_port,
        $login_user,
        $login_password,
        $db_user,
        $db_password,
        $db_version,
        $wifi_ssid,
        $ssid_password,
        $wifi_mode,
        $installed_location,
        $p2p,
        $sn,
        $others_info,
        $remarks,
        $id
      ]);
      $message = "Updated successfully.";
    } else {
      $stmt = $pdo->prepare("INSERT INTO system_info (company, device_type, installed_services, Host_name, ip_address, gateway, login_url, login_port, ssh_port, other_device_port, login_user, login_password, db_user, db_password, db_version, wifi_ssid, ssid_password, wifi_mode, installed_location, p2p, sn, others_info, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
      $stmt->execute([
        $company,
        $device_type,
        $installed_services,
        $Host_name,
        $ip_address,
        $gateway,
        $login_url,
        $login_port,
        $ssh_port,
        $other_device_port,
        $login_user,
        $login_password,
        $db_user,
        $db_password,
        $db_version,
        $wifi_ssid,
        $ssid_password,
        $wifi_mode,
        $installed_location,
        $p2p,
        $sn,
        $others_info,
        $remarks
      ]);
      $message = "Saved successfully.";
    }
    skip_sys_save:;
  } catch (PDOException $e) {
    $message = "Database error: " . $e->getMessage();
  }
}

// Pagination setup
$records_per_page = 25;
$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

// Get total count based on user type
try {
  if ($is_ho_user) {
    $total_stmt = $pdo->query("SELECT COUNT(*) FROM system_info");
  } elseif ($user_factory) {
    $total_stmt = $pdo->prepare("SELECT COUNT(*) FROM system_info WHERE company = ?");
    $total_stmt->execute([$user_factory]);
  } else {
    $total_records = 0;
  }

  if (isset($total_stmt)) {
    $total_records = (int)$total_stmt->fetchColumn();
  } else {
    $total_records = 0;
  }

  $total_pages = ceil($total_records / $records_per_page);

  // Fetch paginated records
  if ($is_ho_user) {
    $stmt = $pdo->prepare("SELECT * FROM system_info ORDER BY id ASC LIMIT :limit OFFSET :offset");
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
  } elseif ($user_factory) {
    $stmt = $pdo->prepare("SELECT * FROM system_info WHERE company = ? ORDER BY id ASC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $user_factory, PDO::PARAM_STR);
    $stmt->bindValue(2, $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();
  } else {
    $records = [];
  }

  if (isset($stmt)) {
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
} catch (PDOException $e) {
  die("Database error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>System Information</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    /* Premium Infrastructure Management UI - Microsoft 365 / Azure Portal Style */
    body {
        font-family: 'Inter', sans-serif;
        background-color: #F5F7FA;
        color: #1f2937;
        margin: 0;
        padding: 0;
        min-height: 100vh;
    }
    
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f5f9; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    .main-wrapper { padding: 24px; height: 100vh; overflow-y: auto; }

    /* Header */
    .header-section { margin-bottom: 24px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; }
    .header-title { font-size: 1.5rem; font-weight: 700; color: #111827; margin: 0; letter-spacing: -0.025em; display: flex; align-items: center; gap: 10px; }
    .header-subtitle { color: #6b7280; font-size: 0.85rem; margin-top: 4px; }
    
    /* Buttons */
    .btn-primary-modern { background-color: #2563EB; color: white; border: none; border-radius: 8px; padding: 8px 16px; font-weight: 500; font-size: 0.85rem; transition: all 0.2s; box-shadow: 0 2px 4px rgba(37, 99, 235, 0.1); display: inline-flex; align-items: center; gap: 6px; text-decoration: none; cursor: pointer; }
    .btn-primary-modern:hover { background-color: #1d4ed8; color: white; transform: translateY(-1px); }
    .btn-secondary-modern { background-color: white; color: #374151; border: 1px solid #d1d5db; border-radius: 8px; padding: 8px 16px; font-weight: 500; font-size: 0.85rem; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 1px 2px rgba(0,0,0,0.05); text-decoration: none; cursor: pointer; }
    .btn-secondary-modern:hover { background-color: #f9fafb; border-color: #9ca3af; }

    /* Summary Cards */
    .stat-card { background: white; border-radius: 12px; padding: 16px 20px; box-shadow: 0 2px 4px -1px rgba(0, 0, 0, 0.02); border: 1px solid #e5e7eb; display: flex; align-items: center; gap: 16px; transition: transform 0.2s; height: 100%; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 12px -3px rgba(0, 0, 0, 0.05); }
    .stat-icon { width: 42px; height: 42px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; flex-shrink: 0; }
    .stat-info h4 { font-size: 0.75rem; color: #6b7280; font-weight: 600; margin: 0 0 4px 0; text-transform: uppercase; letter-spacing: 0.5px; }
    .stat-info p { font-size: 1.5rem; color: #111827; font-weight: 700; margin: 0; }

    /* Layout Cards */
    .section-card { background: white; border-radius: 16px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02); border: 1px solid #e5e7eb; padding: 24px; margin-bottom: 24px; }
    .section-title { font-size: 1rem; font-weight: 600; color: #111827; margin-bottom: 16px; display: flex; align-items: center; gap: 8px; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; }
    .section-title i { color: #2563EB; }
    
    /* Form Elements */
    .form-label { font-weight: 500; color: #374151; font-size: 0.8rem; margin-bottom: 6px; }
    .form-control, .form-select { border-radius: 8px; border: 1px solid #d1d5db; padding: 8px 12px; font-size: 0.85rem; color: #111827; transition: all 0.2s; background-color: #f9fafb; }
    .form-control:focus, .form-select:focus { background-color: white; border-color: #2563EB; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); outline: none; }
    .input-group-text { border-radius: 8px; background-color: #f3f4f6; border-color: #d1d5db; color: #6b7280; font-size: 0.85rem; cursor: pointer; }
    
    /* Table Container */
    .table-wrapper { background: white; border-radius: 16px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02); border: 1px solid #e5e7eb; padding: 0; overflow: hidden; margin-bottom: 24px; }
    .table-header-filters { padding: 20px; border-bottom: 1px solid #e5e7eb; background: #ffffff; }
    .table-responsive-custom { overflow-x: auto; max-height: 600px; }
    
    .enterprise-table { width: 100%; border-collapse: separate; border-spacing: 0; margin: 0; }
    .enterprise-table th { background-color: #f8fafc; color: #475569; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 600; padding: 12px 16px; border-bottom: 1px solid #e5e7eb; position: sticky; top: 0; z-index: 10; white-space: nowrap; }
    .enterprise-table td { padding: 12px 16px; font-size: 0.8rem; color: #334155; border-bottom: 1px solid #f1f5f9; vertical-align: middle; white-space: nowrap; }
    .enterprise-table tbody tr:hover { background-color: #f8fafc; }
    
    /* Action Buttons */
    .btn-action { width: 30px; height: 30px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid transparent; transition: all 0.2s; cursor: pointer; font-size: 0.8rem; text-decoration: none; margin-right: 3px; }
    .btn-action.view   { background-color: #f1f5f9; color: #475569; border-color: #e2e8f0; }
    .btn-action.view:hover { background-color: #e2e8f0; color: #111827; }
    .btn-action.edit   { background-color: #dbeafe; color: #2563EB; border-color: #bfdbfe; }
    .btn-action.edit:hover { background-color: #bfdbfe; color: #1d4ed8; }
    .btn-action.duplicate { background-color: #fef9c3; color: #b45309; border-color: #fde68a; }
    .btn-action.duplicate:hover { background-color: #fde68a; color: #92400e; }
    .btn-action.delete { background-color: #fee2e2; color: #dc2626; border-color: #fecaca; }
    .btn-action.delete:hover { background-color: #fecaca; color: #b91c1c; }
    /* Keep Actions column always visible */
    .enterprise-table th.col-actions,
    .enterprise-table td.col-actions { position: sticky; right: 0; background: #fff; z-index: 5; box-shadow: -3px 0 8px rgba(0,0,0,0.04); }
    .enterprise-table th.col-actions { background: #f8fafc; z-index: 11; }

    /* Layout specific */
    .form-row { margin-bottom: 1rem; }

    /* ── Edit Modal ── */
    .edit-modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(4px);
        z-index: 1050;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    .edit-modal-overlay.active { display: flex; }
    .edit-modal {
        background: #ffffff;
        border-radius: 20px;
        width: 100%;
        max-width: 960px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 25px 60px rgba(0,0,0,0.18);
        animation: modalSlideIn 0.25s ease;
    }
    @keyframes modalSlideIn {
        from { opacity: 0; transform: translateY(-24px) scale(0.98); }
        to   { opacity: 1; transform: translateY(0)   scale(1); }
    }
    .edit-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 20px 28px;
        border-bottom: 1px solid #e5e7eb;
        background: linear-gradient(135deg, #1e40af 0%, #2563EB 100%);
        border-radius: 20px 20px 0 0;
    }
    .edit-modal-header h5 {
        margin: 0;
        color: #ffffff;
        font-size: 1rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .edit-modal-header h5 span.record-badge {
        background: rgba(255,255,255,0.2);
        color: #fff;
        font-size: 0.75rem;
        border-radius: 20px;
        padding: 2px 10px;
        font-weight: 500;
    }
    .edit-modal-close {
        background: rgba(255,255,255,0.15);
        border: none;
        color: #fff;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 1rem;
        transition: background 0.2s;
    }
    .edit-modal-close:hover { background: rgba(255,255,255,0.3); }
    .edit-modal-body  { padding: 24px 28px; }
    .edit-modal-footer {
        padding: 16px 28px;
        border-top: 1px solid #e5e7eb;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        background: #f8fafc;
        border-radius: 0 0 20px 20px;
    }
    .edit-section-title {
        font-size: 0.8rem;
        font-weight: 600;
        color: #2563EB;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 6px;
        padding-bottom: 8px;
        border-bottom: 1px solid #eff6ff;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT -->
<div class="col-md-9 col-lg-10 main-wrapper">
  
  <!-- Top Header -->
  <div class="header-section">
      <div>
          <h2 class="header-title"><i class="fas fa-server text-primary"></i> System Information</h2>
          <p class="header-subtitle">Manage infrastructure, servers, networking devices, and system configurations.</p>
      </div>
      <div class="d-flex gap-2">
          <a href="?relock=1" class="btn-secondary-modern" title="Lock Page"><i class="fas fa-lock text-danger"></i> Lock Page</a>
          <a href="?export=csv" class="btn-secondary-modern" style="background-color: #16a34a; border-color: #16a34a; color: #ffffff;"><i class="fas fa-download"></i> Export CSV</a>
          <button onclick="window.location.reload();" class="btn-primary-modern"><i class="fas fa-sync-alt"></i> Refresh</button>
      </div>
  </div>

  <?php if ($message): ?>
    <div id="flashMessage" class="alert alert-info border-0 rounded-3 shadow-sm d-flex align-items-center gap-2">
      <i class="fas fa-info-circle"></i> <?= htmlspecialchars($message) ?>
    </div>
    <script>
      setTimeout(() => {
        const flash = document.getElementById("flashMessage");
        if (flash) {
          flash.style.transition = "opacity 0.5s";
          flash.style.opacity = "0";
          setTimeout(() => location.href = location.pathname, 500);
        }
      }, 3000);
    </script>
  <?php endif; ?>

  <?php 
  // Calculate dynamic stats
  $totalDevices = count($records);
  $serverCount = count(array_filter($records, fn($r) => stripos($r['device_type'] ?? '', 'server') !== false));
  $networkCount = count(array_filter($records, fn($r) => stripos($r['device_type'] ?? '', 'router') !== false || stripos($r['device_type'] ?? '', 'switch') !== false));
  ?>
  <!-- Summary Cards -->
  <div class="row g-3 mb-4">
      <div class="col-12 col-sm-6 col-lg-3">
          <div class="stat-card">
              <div class="stat-icon" style="background-color: #eff6ff; color: #2563EB;"><i class="fas fa-microchip"></i></div>
              <div class="stat-info">
                  <h4>Total Devices</h4>
                  <p><?= $totalDevices ?></p>
              </div>
          </div>
      </div>
      <div class="col-12 col-sm-6 col-lg-3">
          <div class="stat-card">
              <div class="stat-icon" style="background-color: #f0fdf4; color: #16a34a;"><i class="fas fa-server"></i></div>
              <div class="stat-info">
                  <h4>Servers</h4>
                  <p><?= $serverCount ?></p>
              </div>
          </div>
      </div>
      <div class="col-12 col-sm-6 col-lg-3">
          <div class="stat-card">
              <div class="stat-icon" style="background-color: #fef2f2; color: #dc2626;"><i class="fas fa-network-wired"></i></div>
              <div class="stat-info">
                  <h4>Network Devices</h4>
                  <p><?= $networkCount ?></p>
              </div>
          </div>
      </div>
      <div class="col-12 col-sm-6 col-lg-3">
          <div class="stat-card">
              <div class="stat-icon" style="background-color: #fcf5ff; color: #9333ea;"><i class="fas fa-clock"></i></div>
              <div class="stat-info">
                  <h4>Last Updated</h4>
                  <p style="font-size: 1rem; line-height: 1.5;"><?= $totalDevices > 0 ? 'Recently' : 'N/A' ?></p>
              </div>
          </div>
      </div>
  </div>

  <!-- Main Form Area -->
  <form method="POST" id="systemForm" autocomplete="off">
    <input type="hidden" name="id" id="id" />
    
    <div class="row g-4">
        <!-- Column 1 -->
        <div class="col-12 col-xl-6">
            
            <!-- 1. Device Information -->
            <div class="section-card">
                <h4 class="section-title"><i class="fas fa-info-circle"></i> Device Information</h4>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label">Company <span class="text-danger">*</span></label>
                        <select name="company" id="company" class="form-select" required>
                            <option value="" disabled <?= empty($user_factory) ? 'selected' : '' ?>>Select Company</option>
                            <?php if ($is_ho_user): ?>
                              <?php foreach ($factory_names as $code => $name): ?>
                                <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></option>
                              <?php endforeach; ?>
                            <?php elseif ($user_factory): ?>
                              <option value="<?= htmlspecialchars($user_factory) ?>" selected><?= htmlspecialchars($user_factory) ?></option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Device Type</label>
                        <input type="text" name="device_type" id="device_type" class="form-control" placeholder="e.g. Server, Router" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Host Name</label>
                        <input type="text" name="Host_name" id="Host_name" class="form-control" placeholder="e.g. SRV-01" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Installed Services</label>
                        <input type="text" name="installed_services" id="installed_services" class="form-control" placeholder="e.g. Active Directory" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Installed Location</label>
                        <input type="text" name="installed_location" id="installed_location" class="form-control" placeholder="e.g. Server Room Rack 1" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Serial Number (SN)</label>
                        <input type="text" name="sn" id="sn" class="form-control" placeholder="Device Serial No." />
                    </div>
                </div>
            </div>

            <!-- 2. Network Configuration -->
            <div class="section-card">
                <h4 class="section-title"><i class="fas fa-network-wired"></i> Network Configuration</h4>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label">IP Address</label>
                        <input type="text" name="ip_address" id="ip_address" class="form-control" placeholder="192.168.x.x" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Gateway</label>
                        <input type="text" name="gateway" id="gateway" class="form-control" placeholder="192.168.x.1" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Login URL</label>
                        <input type="url" name="login_url" id="login_url" class="form-control" placeholder="https://..." />
                    </div>
                    <div class="col-sm-6">
                        <div class="row g-2">
                            <div class="col-4">
                                <label class="form-label">Login Port</label>
                                <input type="number" name="login_port" id="login_port" class="form-control" placeholder="80" />
                            </div>
                            <div class="col-4">
                                <label class="form-label">SSH</label>
                                <input type="number" name="ssh_port" id="ssh_port" class="form-control" placeholder="22" />
                            </div>
                            <div class="col-4">
                                <label class="form-label">Other</label>
                                <input type="number" name="other_device_port" id="other_device_port" class="form-control" placeholder="443" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 5. Wireless -->
            <div class="section-card mb-xl-0">
                <h4 class="section-title"><i class="fas fa-wifi"></i> Wireless Configuration</h4>
                <div class="row g-3">
                    <div class="col-sm-4">
                        <label class="form-label">WiFi SSID</label>
                        <input type="text" name="wifi_ssid" id="wifi_ssid" class="form-control" placeholder="Network Name" />
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label">SSID Password</label>
                        <div class="input-group">
                            <input type="password" name="ssid_password" id="ssid_password" class="form-control border-end-0" />
                            <span class="input-group-text bg-white" onclick="togglePassword('ssid_password', this)"><i class="fas fa-eye"></i></span>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label">WiFi Mode</label>
                        <input type="text" name="wifi_mode" id="wifi_mode" class="form-control" placeholder="e.g. 5GHz" />
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- Column 2 -->
        <div class="col-12 col-xl-6">
            
            <!-- 3. Authentication -->
            <div class="section-card">
                <h4 class="section-title"><i class="fas fa-key"></i> Authentication</h4>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label">Login User</label>
                        <input type="text" name="login_user" id="login_user" class="form-control" placeholder="admin" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Login Password</label>
                        <div class="input-group">
                            <input type="password" name="login_password" id="login_password" class="form-control border-end-0" />
                            <span class="input-group-text bg-white" onclick="togglePassword('login_password', this)"><i class="fas fa-eye"></i></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Database -->
            <div class="section-card">
                <h4 class="section-title"><i class="fas fa-database"></i> Database Configuration</h4>
                <div class="row g-3">
                    <div class="col-sm-4">
                        <label class="form-label">DB User</label>
                        <input type="text" name="db_user" id="db_user" class="form-control" placeholder="db_admin" />
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label">DB Password</label>
                        <div class="input-group">
                            <input type="password" name="db_password" id="db_password" class="form-control border-end-0" />
                            <span class="input-group-text bg-white" onclick="togglePassword('db_password', this)"><i class="fas fa-eye"></i></span>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label">DB Version</label>
                        <input type="text" name="db_version" id="db_version" class="form-control" placeholder="e.g. MySQL 8" />
                    </div>
                </div>
            </div>

            <!-- 6. Additional Information -->
            <div class="section-card">
                <h4 class="section-title"><i class="fas fa-list-alt"></i> Additional Information</h4>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label">P2P (Point to Point)</label>
                        <input type="text" name="p2p" id="p2p" class="form-control" placeholder="P2P Link Info" />
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Others Info</label>
                        <input type="text" name="others_info" id="others_info" class="form-control" placeholder="Any extra details" />
                    </div>
                    <div class="col-12">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" id="remarks" class="form-control" rows="2" placeholder="Additional notes..."></textarea>
                    </div>
                </div>
            </div>

            <!-- Form Actions -->
            <div class="d-flex gap-2 justify-content-end align-items-center mt-3">
                <button type="button" id="clearBtn" class="btn-secondary-modern">
                    <i class="fas fa-eraser"></i> Clear Form
                </button>
                <button type="submit" class="btn-primary-modern px-4 py-2" style="font-size: 0.95rem;">
                    <i class="fas fa-save"></i> Save Configuration
                </button>
            </div>
            
        </div>
    </div>
  </form>

  <!-- Table Section -->
  <div class="table-wrapper mt-4">
      <div class="table-header-filters">
          <div class="d-flex justify-content-between align-items-center mb-3">
              <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-list text-primary me-2"></i> Infrastructure Directory</h5>
              <div class="d-flex gap-2">
                  <button class="btn-secondary-modern" onclick="resetFilters()" title="Reset Filters"><i class="fas fa-undo"></i></button>
              </div>
          </div>
          
          <div class="row g-2">
              <div class="col-12 col-md-3">
                  <div class="position-relative">
                      <i class="fas fa-search position-absolute text-muted" style="left: 12px; top: 10px;"></i>
                      <input type="text" class="form-control ps-5" id="searchTable" placeholder="Search devices..." onkeyup="filterTable()">
                  </div>
              </div>
              <div class="col-12 col-md-2">
                  <select class="form-select" id="filterCompany" onchange="filterTable()">
                      <?php if ($is_ho_user): ?>
                      <option value="">All Companies</option>
                      <?php 
                      $companies = array_unique(array_column($records, 'company'));
                      sort($companies);
                      foreach($companies as $c): ?>
                      <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                      <?php endforeach; ?>
                      <?php else: ?>
                      <option value="<?= htmlspecialchars($user_factory) ?>"><?= htmlspecialchars($user_factory) ?></option>
                      <?php endif; ?>
                  </select>
              </div>
              <div class="col-12 col-md-2">
                  <select class="form-select" id="filterType" onchange="filterTable()">
                      <option value="">All Device Types</option>
                      <?php 
                      $types = array_unique(array_filter(array_column($records, 'device_type')));
                      sort($types);
                      foreach($types as $t): ?>
                      <option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option>
                      <?php endforeach; ?>
                  </select>
              </div>
              <div class="col-12 col-md-3">
                  <select class="form-select" id="filterLocation" onchange="filterTable()">
                      <option value="">All Locations</option>
                      <?php 
                      $locs = array_unique(array_filter(array_column($records, 'installed_location')));
                      sort($locs);
                      foreach($locs as $l): ?>
                      <option value="<?= htmlspecialchars($l) ?>"><?= htmlspecialchars($l) ?></option>
                      <?php endforeach; ?>
                  </select>
              </div>
              <div class="col-12 col-md-2">
                  <select class="form-select" id="filterStatus" onchange="filterTable()">
                      <option value="">All Statuses</option>
                      <option value="active">Active</option>
                  </select>
              </div>
          </div>
      </div>
      
      <div class="table-responsive-custom">
          <table class="enterprise-table" id="dataTable">
              <thead>
                  <tr>
                      <th>Company</th>
                      <th>Device Type</th>
                      <th>Host Name</th>
                      <th>IP Address</th>
                      <th>Login User</th>
                      <th>Services</th>
                      <th>Location</th>
                      <th class="col-actions text-end">Actions</th>
                  </tr>
              </thead>
              <tbody>
                  <?php if (count($records) > 0): ?>
                      <?php foreach ($records as $row): ?>
                      <tr>
                          <td class="col-company"><?= htmlspecialchars($row['company'] ?? '') ?></td>
                          <td class="col-type">
                              <span class="badge bg-light text-dark border"><i class="fas fa-microchip text-primary me-1"></i> <?= htmlspecialchars($row['device_type'] ?? 'N/A') ?></span>
                          </td>
                          <td class="fw-medium col-search"><?= htmlspecialchars($row['Host_name'] ?? '') ?></td>
                          <td class="col-search"><span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><?= htmlspecialchars($row['ip_address'] ?? '') ?></span></td>
                          <td><?= htmlspecialchars($row['login_user'] ?? '') ?></td>
                          <td><?= htmlspecialchars($row['installed_services'] ?? '') ?></td>
                          <td class="col-location text-muted"><i class="fas fa-map-marker-alt me-1"></i><?= htmlspecialchars($row['installed_location'] ?? '') ?></td>
                          <td class="col-actions text-end">
                              <button type="button" class="btn-action view" title="View Details" onclick='viewDetails(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-eye"></i></button>
                              <button type="button" class="btn-action edit" title="Edit" onclick='editRow(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-edit"></i></button>
                              <button type="button" class="btn-action duplicate" title="Duplicate" onclick='duplicateRow(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-copy"></i></button>
                              <a href="system_info.php?delete_id=<?= $row['id'] ?>" class="btn-action delete" title="Delete" onclick="return confirm('Are you sure you want to delete this record?');"><i class="fas fa-trash"></i></a>
                          </td>
                      </tr>
                      <?php endforeach; ?>
                  <?php else: ?>
                      <tr>
                          <td colspan="8" class="text-center py-5">
                              <i class="fas fa-server fs-1 text-muted opacity-25 mb-3 d-block"></i>
                              <h5 class="text-muted">No infrastructure records found</h5>
                              <p class="text-muted small">Add a new device configuration above to get started.</p>
                          </td>
                      </tr>
                  <?php endif; ?>
              </tbody>
          </table>
      </div>
      
      <!-- Pagination -->
      <?php if ($total_pages > 1): ?>
      <div class="p-3 border-top bg-white d-flex justify-content-between align-items-center flex-wrap">
          <div class="text-muted small">Showing page <?= $page ?> of <?= $total_pages ?></div>
          <nav>
              <ul class="pagination pagination-sm mb-0">
                  <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                      <a class="page-link" href="?page=<?= $page - 1 ?>">Previous</a>
                  </li>
                  <?php 
                  $start_page = max(1, $page - 2);
                  $end_page = min($total_pages, $page + 2);
                  for ($i = $start_page; $i <= $end_page; $i++): ?>
                      <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                          <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                      </li>
                  <?php endfor; ?>
                  <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                      <a class="page-link" href="?page=<?= $page + 1 ?>">Next</a>
                  </li>
              </ul>
          </nav>
      </div>
      <?php endif; ?>
  </div>
  
</div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════ -->
<!-- EDIT MODAL                                          -->
<!-- ═══════════════════════════════════════════════════ -->
<div class="edit-modal-overlay" id="editModalOverlay">
  <div class="edit-modal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle">

    <!-- Header -->
    <div class="edit-modal-header">
      <h5 id="editModalTitle">
        <i class="fas fa-edit"></i>
        Edit System Record
        <span class="record-badge" id="editModalBadge">ID #—</span>
      </h5>
      <button class="edit-modal-close" onclick="closeEditModal()" title="Close"><i class="fas fa-times"></i></button>
    </div>

    <!-- Body -->
    <div class="edit-modal-body">
      <form method="POST" id="editModalForm" autocomplete="off">
        <input type="hidden" name="id" id="modal_id" />

        <!-- 1. Device Information -->
        <div class="mb-4">
          <div class="edit-section-title"><i class="fas fa-info-circle"></i> Device Information</div>
          <div class="row g-3">
            <div class="col-sm-6 col-md-4">
              <label class="form-label">Company <span class="text-danger">*</span></label>
              <select name="company" id="modal_company" class="form-select" required>
                <option value="" disabled selected>Select Company</option>
                <?php if ($is_ho_user): ?>
                  <?php foreach ($factory_names as $code => $name): ?>
                    <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></option>
                  <?php endforeach; ?>
                <?php elseif ($user_factory): ?>
                  <option value="<?= htmlspecialchars($user_factory) ?>" selected><?= htmlspecialchars($user_factory) ?></option>
                <?php endif; ?>
              </select>
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label">Device Type</label>
              <input type="text" name="device_type" id="modal_device_type" class="form-control" placeholder="e.g. Server, Router" />
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label">Host Name</label>
              <input type="text" name="Host_name" id="modal_Host_name" class="form-control" placeholder="e.g. SRV-01" />
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label">Installed Services</label>
              <input type="text" name="installed_services" id="modal_installed_services" class="form-control" placeholder="e.g. Active Directory" />
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label">Installed Location</label>
              <input type="text" name="installed_location" id="modal_installed_location" class="form-control" placeholder="e.g. Server Room Rack 1" />
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label">Serial Number (SN)</label>
              <input type="text" name="sn" id="modal_sn" class="form-control" placeholder="Device Serial No." />
            </div>
          </div>
        </div>

        <!-- 2. Network Configuration -->
        <div class="mb-4">
          <div class="edit-section-title"><i class="fas fa-network-wired"></i> Network Configuration</div>
          <div class="row g-3">
            <div class="col-sm-6 col-md-3">
              <label class="form-label">IP Address</label>
              <input type="text" name="ip_address" id="modal_ip_address" class="form-control" placeholder="192.168.x.x" />
            </div>
            <div class="col-sm-6 col-md-3">
              <label class="form-label">Gateway</label>
              <input type="text" name="gateway" id="modal_gateway" class="form-control" placeholder="192.168.x.1" />
            </div>
            <div class="col-sm-6 col-md-3">
              <label class="form-label">Login URL</label>
              <input type="url" name="login_url" id="modal_login_url" class="form-control" placeholder="https://..." />
            </div>
            <div class="col-sm-6 col-md-1">
              <label class="form-label">Login Port</label>
              <input type="number" name="login_port" id="modal_login_port" class="form-control" placeholder="80" />
            </div>
            <div class="col-sm-6 col-md-1">
              <label class="form-label">SSH</label>
              <input type="number" name="ssh_port" id="modal_ssh_port" class="form-control" placeholder="22" />
            </div>
            <div class="col-sm-6 col-md-1">
              <label class="form-label">Other Port</label>
              <input type="number" name="other_device_port" id="modal_other_device_port" class="form-control" placeholder="443" />
            </div>
          </div>
        </div>

        <!-- 3. Authentication -->
        <div class="mb-4">
          <div class="edit-section-title"><i class="fas fa-key"></i> Authentication</div>
          <div class="row g-3">
            <div class="col-sm-6">
              <label class="form-label">Login User</label>
              <input type="text" name="login_user" id="modal_login_user" class="form-control" placeholder="admin" />
            </div>
            <div class="col-sm-6">
              <label class="form-label">Login Password</label>
              <div class="input-group">
                <input type="password" name="login_password" id="modal_login_password" class="form-control border-end-0" />
                <span class="input-group-text bg-white" onclick="togglePassword('modal_login_password', this)"><i class="fas fa-eye"></i></span>
              </div>
            </div>
          </div>
        </div>

        <!-- 4. Database -->
        <div class="mb-4">
          <div class="edit-section-title"><i class="fas fa-database"></i> Database Configuration</div>
          <div class="row g-3">
            <div class="col-sm-4">
              <label class="form-label">DB User</label>
              <input type="text" name="db_user" id="modal_db_user" class="form-control" placeholder="db_admin" />
            </div>
            <div class="col-sm-4">
              <label class="form-label">DB Password</label>
              <div class="input-group">
                <input type="password" name="db_password" id="modal_db_password" class="form-control border-end-0" />
                <span class="input-group-text bg-white" onclick="togglePassword('modal_db_password', this)"><i class="fas fa-eye"></i></span>
              </div>
            </div>
            <div class="col-sm-4">
              <label class="form-label">DB Version</label>
              <input type="text" name="db_version" id="modal_db_version" class="form-control" placeholder="e.g. MySQL 8" />
            </div>
          </div>
        </div>

        <!-- 5. Wireless -->
        <div class="mb-4">
          <div class="edit-section-title"><i class="fas fa-wifi"></i> Wireless Configuration</div>
          <div class="row g-3">
            <div class="col-sm-4">
              <label class="form-label">WiFi SSID</label>
              <input type="text" name="wifi_ssid" id="modal_wifi_ssid" class="form-control" placeholder="Network Name" />
            </div>
            <div class="col-sm-4">
              <label class="form-label">SSID Password</label>
              <div class="input-group">
                <input type="password" name="ssid_password" id="modal_ssid_password" class="form-control border-end-0" />
                <span class="input-group-text bg-white" onclick="togglePassword('modal_ssid_password', this)"><i class="fas fa-eye"></i></span>
              </div>
            </div>
            <div class="col-sm-4">
              <label class="form-label">WiFi Mode</label>
              <input type="text" name="wifi_mode" id="modal_wifi_mode" class="form-control" placeholder="e.g. 5GHz" />
            </div>
          </div>
        </div>

        <!-- 6. Additional Information -->
        <div class="mb-2">
          <div class="edit-section-title"><i class="fas fa-list-alt"></i> Additional Information</div>
          <div class="row g-3">
            <div class="col-sm-6">
              <label class="form-label">P2P (Point to Point)</label>
              <input type="text" name="p2p" id="modal_p2p" class="form-control" placeholder="P2P Link Info" />
            </div>
            <div class="col-sm-6">
              <label class="form-label">Others Info</label>
              <input type="text" name="others_info" id="modal_others_info" class="form-control" placeholder="Any extra details" />
            </div>
            <div class="col-12">
              <label class="form-label">Remarks</label>
              <textarea name="remarks" id="modal_remarks" class="form-control" rows="2" placeholder="Additional notes..."></textarea>
            </div>
          </div>
        </div>

      </form>
    </div><!-- /.edit-modal-body -->

    <!-- Footer -->
    <div class="edit-modal-footer">
      <button type="button" class="btn-secondary-modern" onclick="closeEditModal()">
        <i class="fas fa-times"></i> Cancel
      </button>
      <button type="submit" form="editModalForm" class="btn-primary-modern px-4">
        <i class="fas fa-save"></i> Save Changes
      </button>
    </div>

  </div>
</div>
<!-- ═══════════════════════════════════════════════════ -->

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function togglePassword(inputId, iconSpan) {
        const input = document.getElementById(inputId);
        const icon = iconSpan.querySelector('i');
        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    function editRow(data) {
        // Populate modal fields
        document.getElementById('modal_id').value                  = data.id;
        document.getElementById('modal_company').value             = data.company ?? '';
        document.getElementById('modal_device_type').value         = data.device_type ?? '';
        document.getElementById('modal_installed_services').value  = data.installed_services ?? '';
        document.getElementById('modal_Host_name').value           = data.Host_name ?? '';
        document.getElementById('modal_ip_address').value          = data.ip_address ?? '';
        document.getElementById('modal_gateway').value             = data.gateway ?? '';
        document.getElementById('modal_login_url').value           = data.login_url ?? '';
        document.getElementById('modal_login_port').value          = data.login_port ?? '';
        document.getElementById('modal_ssh_port').value            = data.ssh_port ?? '';
        document.getElementById('modal_other_device_port').value   = data.other_device_port ?? '';
        document.getElementById('modal_login_user').value          = data.login_user ?? '';
        document.getElementById('modal_login_password').value      = data.login_password ?? '';
        document.getElementById('modal_db_user').value             = data.db_user ?? '';
        document.getElementById('modal_db_password').value         = data.db_password ?? '';
        document.getElementById('modal_db_version').value          = data.db_version ?? '';
        document.getElementById('modal_wifi_ssid').value           = data.wifi_ssid ?? '';
        document.getElementById('modal_ssid_password').value       = data.ssid_password ?? '';
        document.getElementById('modal_wifi_mode').value           = data.wifi_mode ?? '';
        document.getElementById('modal_installed_location').value  = data.installed_location ?? '';
        document.getElementById('modal_p2p').value                 = data.p2p ?? '';
        document.getElementById('modal_sn').value                  = data.sn ?? '';
        document.getElementById('modal_others_info').value         = data.others_info ?? '';
        document.getElementById('modal_remarks').value             = data.remarks ?? '';

        // Update badge
        document.getElementById('editModalBadge').textContent = 'ID #' + data.id;

        // Open modal
        document.getElementById('editModalOverlay').classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeEditModal() {
        document.getElementById('editModalOverlay').classList.remove('active');
        document.body.style.overflow = '';
    }

    // Close on backdrop click
    document.getElementById('editModalOverlay').addEventListener('click', function(e) {
        if (e.target === this) closeEditModal();
    });

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeEditModal();
    });

    function duplicateRow(data) {
        editRow(data);
        document.getElementById('id').value = ''; // clear id to insert as new
        alert('Data copied. Modify details and click Save to create a new entry.');
    }

    function viewDetails(data) {
        // Fallback for View button if no modal exists
        editRow(data);
    }

    document.getElementById('clearBtn').addEventListener('click', () => {
        document.getElementById('systemForm').reset();
        document.getElementById('id').value = '';
        document.getElementById('company').selectedIndex = 0;
    });

    function filterTable() {
        let searchValue = document.getElementById("searchTable").value.toLowerCase();
        let filterCompany = document.getElementById("filterCompany").value.toLowerCase();
        let filterType = document.getElementById("filterType").value.toLowerCase();
        let filterLocation = document.getElementById("filterLocation").value.toLowerCase();
        
        let tr = document.getElementById("dataTable").getElementsByTagName("tr");

        for (let i = 1; i < tr.length; i++) {
            let row = tr[i];
            // If it's the empty state row, ignore
            if(row.cells.length === 1) continue;
            
            let company = row.querySelector(".col-company")?.innerText.toLowerCase() || "";
            let type = row.querySelector(".col-type")?.innerText.toLowerCase() || "";
            let location = row.querySelector(".col-location")?.innerText.toLowerCase() || "";
            let searchableText = row.innerText.toLowerCase();

            let matchSearch = searchValue === "" || searchableText.includes(searchValue);
            let matchCompany = filterCompany === "" || company === filterCompany;
            let matchType = filterType === "" || type.includes(filterType);
            let matchLocation = filterLocation === "" || location.includes(filterLocation);

            if (matchSearch && matchCompany && matchType && matchLocation) {
                row.style.display = "";
            } else {
                row.style.display = "none";
            }
        }
    }

    function resetFilters() {
        document.getElementById("searchTable").value = "";
        document.getElementById("filterCompany").value = "";
        document.getElementById("filterType").value = "";
        document.getElementById("filterLocation").value = "";
        document.getElementById("filterStatus").value = "";
        filterTable();
    }
</script>
</body>
</html>
