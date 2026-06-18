<?php
session_start();
require 'config.php';

// Check login, etc.
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$emp_id = isset($_SESSION['emp_id']) ? intval($_SESSION['emp_id']) : 0;

$factory_names = [
  'HO' => 'Head Office',
  'STML' => 'Shohagpur Textiles Mills LTD.',
  'KSML' => 'Karim Spinning Mills LTD.',
  'KTL' => 'Karim Textile LTD.',
  'PFL' => 'Purbani Fabrics LTD.',
  'PYDL' => 'Purbani Yarn Dyeing LTD.',
  'PRSL' => 'Purbani Rotor Spinning LTD.',
  'PSSL' => 'Purbani Synthetic Spinning LTD.',
  'PFS' => 'Purbani Fashion LTD.'
];

// Check if emp_id exists in admin table
$is_admin = false;
$user_factory = null;

try {
  // Check admin table first
  $adminStmt = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ?");
  $adminStmt->execute([$emp_id]);
  $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

  if ($admin) {
    $is_admin = true;
  } else {
    // Check users table if not admin
    $userStmt = $pdo->prepare("SELECT factory_name FROM users WHERE emp_id = ?");
    $userStmt->execute([$emp_id]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
      $user_factory = $user['factory_name'];
    }
  }
} catch (PDOException $e) {
  die("Database error: " . $e->getMessage());
}

// Handle Delete request
$message = '';
if (isset($_GET['delete_id'])) {
  $delete_id = intval($_GET['delete_id']);
  try {
    if ($is_admin) {
      // Admin can delete any record
      $del_stmt = $pdo->prepare("DELETE FROM system_info WHERE id = ?");
      $del_stmt->execute([$delete_id]);
    } elseif ($user_factory) {
      // Non-admin can only delete records from their factory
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
    if ($is_admin) {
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
    // For non-admin users, ensure they can only add/update records for their factory
    if (!$is_admin && $user_factory && $company !== $user_factory) {
      $message = "Unauthorized: You can only add/update records for your factory.";
    } else {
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
    }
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
  if ($is_admin) {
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
  if ($is_admin) {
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
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg=="
    crossorigin="anonymous" referrerpolicy="no-referrer" />
  <style>
    /* Center all table headers text */
    table thead th {
      text-align: center;
      vertical-align: middle;
      font-weight: 600;
      background: linear-gradient(45deg, #343a40, #495057);
      color: #fff;
    }

    /* Make Action column wider */
    table tbody td:last-child {
      width: 140px;
      /* Adjust width as needed */
      text-align: center;
      white-space: nowrap;
      /* prevent button wrapping */
    }

    /* Add some spacing between buttons inside action column */
    table tbody td:last-child .btn {
      margin: 0 3px;
    }
  
/* Unified Table Header Styling - sticky + brand colour */
.view-table thead th, .table thead th, .edit-table thead th, table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    background-color: #4a0e4e !important;
    background: #4a0e4e !important;
    color: #ffffff !important;
    border-bottom: none !important;
    box-shadow: 0 2px 3px rgba(0,0,0,0.3) !important;
}



/* Unified Global Scrollbar - Support for all containers and directions */
::-webkit-scrollbar {
    width: 10px !important;
    height: 10px !important;
}
::-webkit-scrollbar-track {
    background: #f1f5f9 !important;
    border-radius: 5px !important;
}
::-webkit-scrollbar-thumb {
    background-color: #5a6268 !important;
    border-radius: 5px !important;
    border: 2px solid #f1f5f9 !important;
}
/* Firefox Support */
* {
    scrollbar-width: thin !important;
    scrollbar-color: #5a6268 #f1f5f9 !important;
}


/* Unified Search Button Styling */
.search-form button,
.search-container .btn,
.search-container form button,
.search-btn,
.search-btn-pill,
.search-btn-modern,
.search-container button,
.search-container .btn-primary {
    background-color: #5a6268 !important;
    background: #5a6268 !important;
    border-color: #5a6268 !important;
    color: #ffffff !important;
}

/* ===== GLOBAL TABLE LAYOUT RESET (authoritative override) ===== */
/* 1. Stop outer page from horizontally scrolling */
body, .main-content, .container-fluid {
  overflow-x: hidden !important;
}
/* 2. Strictly bound the table container and fix its scrollbars */
.view-table-container {
  width: 100% !important;
  max-width: 100% !important;
  height: auto !important;
  max-height: 75vh !important;
  overflow-x: auto !important;
  overflow-y: auto !important;
  display: block !important;
  padding: 0 !important;
  margin: 0 auto 1.5rem auto !important;
  box-sizing: border-box !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px !important;
}
/* 3. Force the table to behave normally inside the container */
.view-table, .table {
  width: 100% !important;
  min-width: max-content !important;
  margin: 0 !important;
  border-collapse: collapse !important;
  display: table !important;
  table-layout: auto !important;
}</style>
</head>

<body class="container-fluid px-4 py-2">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <a href="dashboard.php" class="btn btn-secondary">
      <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
    </a>
    <h2 class="mb-0">System Information</h2>
    <div style="width: 120px;">&nbsp;</div> <!-- Spacer to balance the layout -->
  </div>

  <?php if ($message): ?>
    <div id="flashMessage" class="alert alert-info"><?= htmlspecialchars($message) ?></div>
    <script>
      setTimeout(() => {
        const flash = document.getElementById("flashMessage");
        if (flash) {
          flash.style.transition = "opacity 0.5s";
          flash.style.opacity = "0";
          setTimeout(() => {
            location.href = location.pathname; // Refresh page, clear POST data
          }, 500);
        }
      }, 3000);
    </script>
  <?php endif; ?>

  <!-- Entry Form -->
  <form method="POST" class="row g-3 mb-5" autocomplete="off">
    <input type="hidden" name="id" id="id" />
    <div class="col-md-3">
      <label for="company" class="form-label">Company</label>
      <select name="company" id="company" class="form-select" required>
        <option value="" disabled selected>Select</option>
        <?php if ($is_admin): ?>
          <?php foreach ($factory_names as $code => $name): ?>
            <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></option>
          <?php endforeach; ?>
        <?php elseif ($user_factory): ?>
          <option value="<?= htmlspecialchars($user_factory) ?>" selected><?= htmlspecialchars($user_factory) ?></option>
        <?php endif; ?>
      </select>
    </div>

    <div class="col-md-3">
      <label for="device_type" class="form-label">Device Type</label>
      <input type="text" name="device_type" id="device_type" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="installed_services" class="form-label">Installed Services</label>
      <input type="text" name="installed_services" id="installed_services" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="Host_name" class="form-label">Host Name</label>
      <input type="text" name="Host_name" id="Host_name" class="form-control" />
    </div>

    <div class="col-md-3">
      <label for="ip_address" class="form-label">IP Address</label>
      <input type="text" name="ip_address" id="ip_address" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="gateway" class="form-label">Gateway</label>
      <input type="text" name="gateway" id="gateway" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="login_url" class="form-label">Login URL</label>
      <input type="url" name="login_url" id="login_url" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="login_port" class="form-label">Login Port</label>
      <input type="number" name="login_port" id="login_port" class="form-control" />
    </div>

    <div class="col-md-3">
      <label for="ssh_port" class="form-label">SSH Port</label>
      <input type="number" name="ssh_port" id="ssh_port" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="other_device_port" class="form-label">Other Device Port</label>
      <input type="number" name="other_device_port" id="other_device_port" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="login_user" class="form-label">Login User</label>
      <input type="text" name="login_user" id="login_user" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="login_password" class="form-label">Login Password</label>
      <input type="text" name="login_password" id="login_password" class="form-control" />
    </div>

    <div class="col-md-3">
      <label for="db_user" class="form-label">DB User</label>
      <input type="text" name="db_user" id="db_user" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="db_password" class="form-label">DB Password</label>
      <input type="text" name="db_password" id="db_password" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="db_version" class="form-label">DB Version</label>
      <input type="text" name="db_version" id="db_version" class="form-control" />
    </div>

    <div class="col-md-3">
      <label for="wifi_ssid" class="form-label">WiFi SSID</label>
      <input type="text" name="wifi_ssid" id="wifi_ssid" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="ssid_password" class="form-label">SSID Password</label>
      <input type="text" name="ssid_password" id="ssid_password" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="wifi_mode" class="form-label">WiFi Mode</label>
      <input type="text" name="wifi_mode" id="wifi_mode" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="installed_location" class="form-label">Installed Location</label>
      <input type="text" name="installed_location" id="installed_location" class="form-control" />
    </div>

    <div class="col-md-3">
      <label for="p2p" class="form-label">P2P</label>
      <input type="text" name="p2p" id="p2p" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="sn" class="form-label">SN</label>
      <input type="text" name="sn" id="sn" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="others_info" class="form-label">Others Info</label>
      <input type="text" name="others_info" id="others_info" class="form-control" />
    </div>
    <div class="col-md-3">
      <label for="remarks" class="form-label">Remarks</label>
      <input type="text" name="remarks" id="remarks" class="form-control" />
    </div>

    <div class="col-12">
      <button type="submit" class="btn btn-success">Save</button>
      <button type="button" id="clearBtn" class="btn btn-secondary ms-2">Clear</button>
    </div>
  </form>

  <?php if ($is_admin || $user_factory): ?>
    <div class="d-flex justify-content-end mb-3">
      <a href="?export=csv" class="btn btn-primary" onmouseover="this.style.opacity='0.8';"
        onmouseout="this.style.opacity='1';">
        <i class="fas fa-file-csv me-1"></i> Export CSV
      </a>
    </div>

    <!-- View Table -->
    <h5>All System Information Records</h5>
    <div style="overflow-x:auto;">
      <table class="table table-bordered table-striped table-responsive">
        <thead class="table-dark">
          <tr>
            <th>Company</th>
            <th>Device Type</th>
            <th>Installed Services</th>
            <th>Host Name</th>
            <th>IP Address</th>
            <th>Gateway</th>
            <th>Login URL</th>
            <th>Login Port</th>
            <th>SSH Port</th>
            <th>Other Device Port</th>
            <th>Login User</th>
            <th>Login Password</th>
            <th>DB User</th>
            <th>DB Password</th>
            <th>DB Version</th>
            <th>WiFi SSID</th>
            <th>SSID Password</th>
            <th>WiFi Mode</th>
            <th>Installed Location</th>
            <th>P2P</th>
            <th>SN</th>
            <th>Others Info</th>
            <th>Remarks</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($records as $row): ?>
            <tr>
              <td><?= htmlspecialchars($row['company']) ?></td>
              <td><?= htmlspecialchars($row['device_type']) ?></td>
              <td><?= htmlspecialchars($row['installed_services']) ?></td>
              <td><?= htmlspecialchars($row['Host_name']) ?></td>
              <td><?= htmlspecialchars($row['ip_address']) ?></td>
              <td><?= htmlspecialchars($row['gateway']) ?></td>
              <td><?= htmlspecialchars($row['login_url']) ?></td>
              <td><?= htmlspecialchars($row['login_port']) ?></td>
              <td><?= htmlspecialchars($row['ssh_port']) ?></td>
              <td><?= htmlspecialchars($row['other_device_port']) ?></td>
              <td><?= htmlspecialchars($row['login_user']) ?></td>
              <td><?= htmlspecialchars($row['login_password']) ?></td>
              <td><?= htmlspecialchars($row['db_user']) ?></td>
              <td><?= htmlspecialchars($row['db_password']) ?></td>
              <td><?= htmlspecialchars($row['db_version']) ?></td>
              <td><?= htmlspecialchars($row['wifi_ssid']) ?></td>
              <td><?= htmlspecialchars($row['ssid_password']) ?></td>
              <td><?= htmlspecialchars($row['wifi_mode']) ?></td>
              <td><?= htmlspecialchars($row['installed_location']) ?></td>
              <td><?= htmlspecialchars($row['p2p']) ?></td>
              <td><?= htmlspecialchars($row['sn']) ?></td>
              <td><?= htmlspecialchars($row['others_info']) ?></td>
              <td><?= htmlspecialchars($row['remarks']) ?></td>
              <td>
                <button class="btn btn-sm btn-primary"
                  onclick='editRow(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
                <a href="system_info.php?delete_id=<?= $row['id'] ?>" class="btn btn-sm btn-danger"
                  onclick="return confirm('Are you sure you want to delete this record?');">Delete</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
      <nav aria-label="Page navigation example">
        <div class="d-flex justify-content-center">
          <ul class="pagination">
            <?php if ($page > 1): ?>
              <li class="page-item"><a class="page-link" href="?page=<?= $page - 1 ?>">Previous</a></li>
            <?php else: ?>
              <li class="page-item disabled"><span class="page-link">Previous</span></li>
            <?php endif; ?>

            <?php
            $start_page = max(1, $page - 3);
            $end_page = min($total_pages, $page + 3);
            for ($i = $start_page; $i <= $end_page; $i++): ?>
              <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
              <li class="page-item"><a class="page-link" href="?page=<?= $page + 1 ?>">Next</a></li>
            <?php else: ?>
              <li class="page-item disabled"><span class="page-link">Next</span></li>
            <?php endif; ?>
          </ul>
        </div>
      </nav>
    <?php endif; ?>
  <?php else: ?>
    <div class="alert alert-warning">You don't have permission to view any data.</div>
  <?php endif; ?>

  <script>
    function editRow(data) {
      document.getElementById('id').value = data.id;
      document.getElementById('company').value = data.company;
      document.getElementById('device_type').value = data.device_type ?? '';
      document.getElementById('installed_services').value = data.installed_services ?? '';
      document.getElementById('Host_name').value = data.Host_name ?? '';
      document.getElementById('ip_address').value = data.ip_address ?? '';
      document.getElementById('gateway').value = data.gateway ?? '';
      document.getElementById('login_url').value = data.login_url ?? '';
      document.getElementById('login_port').value = data.login_port ?? '';
      document.getElementById('ssh_port').value = data.ssh_port ?? '';
      document.getElementById('other_device_port').value = data.other_device_port ?? '';
      document.getElementById('login_user').value = data.login_user ?? '';
      document.getElementById('login_password').value = data.login_password ?? '';
      document.getElementById('db_user').value = data.db_user ?? '';
      document.getElementById('db_password').value = data.db_password ?? '';
      document.getElementById('db_version').value = data.db_version ?? '';
      document.getElementById('wifi_ssid').value = data.wifi_ssid ?? '';
      document.getElementById('ssid_password').value = data.ssid_password ?? '';
      document.getElementById('wifi_mode').value = data.wifi_mode ?? '';
      document.getElementById('installed_location').value = data.installed_location ?? '';
      document.getElementById('p2p').value = data.p2p ?? '';
      document.getElementById('sn').value = data.sn ?? '';
      document.getElementById('others_info').value = data.others_info ?? '';
      document.getElementById('remarks').value = data.remarks ?? '';
      window.scrollTo({
        top: 0,
        behavior: 'smooth'
      });
    }

    document.getElementById('clearBtn').addEventListener('click', () => {
      document.getElementById('id').value = '';
      document.getElementById('company').selectedIndex = 0;
      document.getElementById('device_type').value = '';
      document.getElementById('installed_services').value = '';
      document.getElementById('Host_name').value = '';
      document.getElementById('ip_address').value = '';
      document.getElementById('gateway').value = '';
      document.getElementById('login_url').value = '';
      document.getElementById('login_port').value = '';
      document.getElementById('ssh_port').value = '';
      document.getElementById('other_device_port').value = '';
      document.getElementById('login_user').value = '';
      document.getElementById('login_password').value = '';
      document.getElementById('db_user').value = '';
      document.getElementById('db_password').value = '';
      document.getElementById('db_version').value = '';
      document.getElementById('wifi_ssid').value = '';
      document.getElementById('ssid_password').value = '';
      document.getElementById('wifi_mode').value = '';
      document.getElementById('installed_location').value = '';
      document.getElementById('p2p').value = '';
      document.getElementById('sn').value = '';
      document.getElementById('others_info').value = '';
      document.getElementById('remarks').value = '';
    });
  </script>
</body>

</html>