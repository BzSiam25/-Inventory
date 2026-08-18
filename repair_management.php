<?php
// repair_management.php
require_once 'config.php';
session_start();

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header("Location: login.php");
    exit;
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// 1. AJAX FETCH DEVICE ACTION
if (isset($_GET['action']) && $_GET['action'] == 'fetch_device') {
    header('Content-Type: application/json');
    $serial = isset($_GET['serial']) ? trim($_GET['serial']) : '';
    if (empty($serial)) {
        echo json_encode(['status' => 'error', 'message' => 'Serial number is empty']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("
            SELECT a.id, a.item_name, a.brand_model, a.location, a.present_condition, c.name AS category_name, a.purbani_serial_number, a.prd_serial_number,
                   e.emp_id, e.name AS emp_name, e.designation AS emp_designation, e.department AS emp_department, e.company AS emp_company, e.section AS emp_section
            FROM assets a
            LEFT JOIN categories c ON a.category_id = c.id
            LEFT JOIN employee_info e ON e.emp_id = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_id')), '')
            WHERE (a.purbani_serial_number = :serial OR a.prd_serial_number = :serial)
              AND a.delete_flag = 0
            LIMIT 1
        ");
        $stmt->execute([':serial' => $serial]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($device) {
            // Fetch repair history for this device
            $hist_stmt = $pdo->prepare("SELECT id, repair_date, issue_description, cost, receipt_file, remarks FROM asset_repairs WHERE asset_id = ? ORDER BY repair_date DESC");
            $hist_stmt->execute([$device['id']]);
            $history = $hist_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'status' => 'success',
                'device' => $device,
                'history' => $history
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No active device found with this serial number.']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

$success_message = "";
$error_message = "";

if (isset($_SESSION['flash_success'])) {
    $success_message = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// 2. POST ADD REPAIR RECORD ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_repair') {
    if (!$is_admin) {
        $error_message = "Unauthorized: Only administrators can add repair logs.";
    } else {
        $asset_id = isset($_POST['asset_id']) ? intval($_POST['asset_id']) : 0;
        $serial_number = isset($_POST['serial_number']) ? trim($_POST['serial_number']) : '';
        $repair_date = isset($_POST['repair_date']) ? trim($_POST['repair_date']) : '';
        $issue_description = isset($_POST['issue_description']) ? trim($_POST['issue_description']) : '';
        $cost = isset($_POST['cost']) ? floatval($_POST['cost']) : 0.0;
        $remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';
        
        $receipt_file = null;
        
        // File upload logic
        if (isset($_FILES['receipt_file']) && $_FILES['receipt_file']['error'] == UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['receipt_file']['tmp_name'];
            $file_name = $_FILES['receipt_file']['name'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png'];
            if (in_array($file_ext, $allowed_exts)) {
                $upload_dir = 'uploads/receipts/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $new_file_name = uniqid('receipt_', true) . '.' . $file_ext;
                $dest_path = $upload_dir . $new_file_name;
                if (move_uploaded_file($file_tmp, $dest_path)) {
                    $receipt_file = $dest_path;
                } else {
                    $error_message = "Failed to upload receipt file.";
                }
            } else {
                $error_message = "Invalid file extension. Only PDF, JPG, JPEG, and PNG files are allowed.";
            }
        }
        
        if (empty($error_message)) {
            if ($asset_id > 0 && !empty($repair_date) && !empty($issue_description)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO asset_repairs (asset_id, serial_number, repair_date, issue_description, cost, receipt_file, remarks)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$asset_id, $serial_number, $repair_date, $issue_description, $cost, $receipt_file, $remarks]);
                    
                    $_SESSION['flash_success'] = 'Repair record added successfully!';
                    header("Location: repair_management.php?serial=" . urlencode($serial_number));
                    exit;
                } catch (PDOException $e) {
                    $error_message = 'Failed to save repair record: ' . $e->getMessage();
                }
            } else {
                $error_message = 'Please fill out all required fields.';
            }
        }
    }
}

// Page metadata for header.php
$page_icon = 'fas fa-wrench';
$page_title = 'Asset Repair & Maintenance';
$page_subtitle = 'Manage repairs, costs, and maintenance history for assets.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
  <title>Repair & Maintenance</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  
  <style>
    body { font-family: 'Outfit', sans-serif; background-color: #f8fafc !important; color: #0f172a; }
    
    /* Layout styling */
    .main-content-area { padding: 25px; flex-grow: 1; }
    
    /* Premium Cards */
    .card-custom { 
      background: #fff; 
      border: 1px solid #e2e8f0; 
      border-radius: 12px; 
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03); 
      margin-bottom: 25px; 
      transition: all 0.3s ease;
    }
    .card-header-custom { 
      padding: 18px 24px; 
      border-bottom: 1px solid #e2e8f0; 
      background: #fff; 
      font-weight: 700; 
      font-size: 1.1rem; 
      display: flex; 
      align-items: center; 
      justify-content: space-between; 
      color: #1e293b;
    }
    .card-body-custom { padding: 24px; }
    
    /* Search styling */
    .search-input-group {
      position: relative;
      display: flex;
      align-items: center;
    }
    .search-input-group input {
      padding-left: 45px;
      height: 50px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      font-size: 1rem;
      transition: all 0.2s;
    }
    .search-input-group input:focus {
      box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15);
      border-color: #3b82f6;
      outline: none;
    }
    .search-input-group i {
      position: absolute;
      left: 18px;
      color: #94a3b8;
      font-size: 1.1rem;
    }
    
    /* Info block */
    .info-label { font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 4px; letter-spacing: 0.5px;}
    .info-value { font-size: 0.95rem; font-weight: 600; color: #0f172a; }
    .info-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 16px; height: 100%; }
    .info-card.highlight { background: #eff6ff; border-color: #bfdbfe; }
    
    /* Print report styling */
    @media print {
      .global-sidebar-toggle,
      .sidebar-column,
      .dashboard-header,
      .search-card,
      .repair-form-card,
      .no-print,
      #markAllReadBtn,
      .btn-danger {
        display: none !important;
      }
      .col-md-9, .col-lg-10 {
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
      }
      body {
        background-color: #fff !important;
        color: #000 !important;
      }
      .card-custom {
        border: none !important;
        box-shadow: none !important;
        margin-bottom: 15px !important;
      }
      .card-header-custom {
        border-bottom: 2px solid #000 !important;
        padding-left: 0 !important;
        padding-right: 0 !important;
      }
      .print-header {
        display: block !important;
        text-align: center;
        margin-bottom: 30px;
        border-bottom: 3px double #cbd5e1;
        padding-bottom: 15px;
      }
      .print-header h1 {
        font-size: 22pt;
        font-weight: 800;
        margin-bottom: 5px;
        color: #0f172a;
      }
      .print-header p {
        font-size: 10pt;
        color: #64748b;
        margin: 2px 0;
      }
    }
    
    .print-header {
      display: none;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- SIDEBAR -->
    <?php include 'sidebar.php'; ?>
    
    <!-- MAIN CONTENT COLUMN -->
    <div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; background-color: #f8fafc; overflow-y: auto; overflow-x: hidden;">
      <?php include 'header.php'; ?>
      
      <div class="main-content-area">
        
        <!-- Print Header -->
        <div class="print-header">
          <h1>Purbani Group</h1>
          <p><strong>Asset Repair & Maintenance Report</strong></p>
          <p>Generated on: <?php echo date('Y-M-d h:i A'); ?></p>
          <p>Asset Serial: <span id="printReportAssetInfo">-</span></p>
        </div>

        <?php if (!empty($success_message)): ?>
          <div class="alert alert-success alert-dismissible fade show no-print mb-4" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
          <div class="alert alert-danger alert-dismissible fade show no-print mb-4" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>

        <!-- SEARCH CARD -->
        <div class="card-custom search-card no-print">
          <div class="card-header-custom">
            <span><i class="fas fa-search me-2 text-primary"></i> Search Asset for Maintenance</span>
          </div>
          <div class="card-body-custom">
            <form id="searchForm">
              <div class="row g-3 align-items-center">
                <div class="col-md-8">
                  <div class="search-input-group">
                    <i class="fas fa-barcode"></i>
                    <input type="text" id="serialInput" class="form-control" placeholder="Enter Asset Serial Number (e.g., HO-LAP-102 or Manufacturer Serial)..." required>
                  </div>
                </div>
                <div class="col-md-4">
                  <button type="submit" class="btn btn-primary w-100 h-50" style="height:50px !important; border-radius: 10px; font-weight: 600;">
                    <i class="fas fa-search me-2"></i> Search Details
                    <span class="spinner-border spinner-border-sm ms-2" id="loadingSpinner" style="display: none;" role="status" aria-hidden="true"></span>
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>

        <!-- DEVICE DETAILS CARD -->
        <div class="card-custom" id="deviceDetailsCard" style="display: none;">
          <div class="card-header-custom">
            <span><i class="fas fa-laptop-medical me-2 text-primary"></i> Asset Profile</span>
          </div>
          <div class="card-body-custom">
            <div class="row g-3">
              <div class="col-md-4 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Asset Name</div>
                  <div class="info-value" id="detailName">-</div>
                </div>
              </div>
              <div class="col-md-2 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Category</div>
                  <div class="info-value" id="detailCategory">-</div>
                </div>
              </div>
              <div class="col-md-3 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Brand / Model</div>
                  <div class="info-value" id="detailModel">-</div>
                </div>
              </div>
              <div class="col-md-3 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Location</div>
                  <div class="info-value" id="detailLocation">-</div>
                </div>
              </div>
              <div class="col-md-12 text-end">
                <div class="mt-2">
                  <span class="info-label me-2">Condition:</span>
                  <span class="badge" id="detailStatus">-</span>
                </div>
              </div>
              
              <!-- CURRENT ASSIGNEE DETAILS -->
              <div class="row g-3 mt-2 border-top pt-3 mx-0 w-100" id="assigneeDetailsRow" style="display: none;">
                <div class="col-md-3 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Current Assignee</div>
                    <div class="info-value" id="detailAssignee">-</div>
                  </div>
                </div>
                <div class="col-md-3 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Designation</div>
                    <div class="info-value" id="detailDesignation">-</div>
                  </div>
                </div>
                <div class="col-md-2 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Section</div>
                    <div class="info-value" id="detailSection">-</div>
                  </div>
                </div>
                <div class="col-md-4 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Department & Company</div>
                    <div class="info-value" id="detailDeptCompany">-</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- REPAIR ENTRY FORM CARD -->
        <?php if ($is_admin): ?>
        <div class="card-custom repair-form-card no-print" id="repairFormCard" style="display: none;">
          <div class="card-header-custom">
            <span><i class="fas fa-plus-circle me-2 text-primary"></i> Log New Repair & Maintenance</span>
          </div>
          <div class="card-body-custom">
            <form action="repair_management.php" method="POST" enctype="multipart/form-data">
              <input type="hidden" name="action" value="add_repair">
              <input type="hidden" name="asset_id" id="formAssetId">
              <input type="hidden" name="serial_number" id="formSerialNumber">
              
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label fw-bold small text-secondary">Repair Date *</label>
                  <input type="date" name="repair_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-bold small text-secondary">Cost (Tk) *</label>
                  <div class="input-group">
                    <input type="number" step="0.01" name="cost" class="form-control" placeholder="0.00" required>
                    <span class="input-group-text">Tk</span>
                  </div>
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-bold small text-secondary">Money Receipt / Invoice (PDF/Image)</label>
                  <input type="file" name="receipt_file" class="form-control" accept="image/*,.pdf">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-bold small text-secondary">Issue Description *</label>
                  <textarea name="issue_description" class="form-control" rows="3" placeholder="Describe the physical/logical issue..." required></textarea>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-bold small text-secondary">Remarks / Actions Taken</label>
                  <textarea name="remarks" class="form-control" rows="3" placeholder="Any additional notes or contractor details..."></textarea>
                </div>
                <div class="col-md-12 text-end">
                  <button type="submit" class="btn btn-success" style="font-weight: 600; padding: 10px 24px; border-radius: 8px;">
                    <i class="fas fa-save me-2"></i> Save Repair Log
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
        <?php endif; ?>

        <!-- REPAIR HISTORY CARD -->
        <div class="card-custom" id="repairHistoryCard" style="display: none;">
          <div class="card-header-custom">
            <span><i class="fas fa-history me-2 text-primary"></i> Maintenance History</span>
            <button class="btn btn-outline-primary btn-sm no-print" onclick="window.print()" style="font-weight: 600;">
              <i class="fas fa-print me-2"></i> Print / Generate Report
            </button>
          </div>
          <div class="card-body-custom">
            <div class="table-responsive">
              <table class="table table-hover align-middle">
                <thead class="table-light">
                  <tr>
                    <th style="width: 15%;">Date</th>
                    <th style="width: 35%;">Issue Description</th>
                    <th style="width: 15%;">Cost</th>
                    <th style="width: 15%;">Receipt</th>
                    <th style="width: 20%;">Remarks</th>
                  </tr>
                </thead>
                <tbody id="historyTableBody">
                  <!-- Loaded Dynamically via JS -->
                </tbody>
                <tfoot>
                  <tr class="table-info fw-bold">
                    <td colspan="2" class="text-end text-uppercase" style="font-size: 0.85rem; letter-spacing: 0.5px;">Cumulative Cost:</td>
                    <td id="totalCostDisplay" colspan="3" class="fs-6">0.00 Tk</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>

      </div> <!-- end main-content-area -->
      
      <?php include 'footer.php'; ?>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const searchForm = document.getElementById("searchForm");
    const serialInput = document.getElementById("serialInput");
    const deviceDetailsCard = document.getElementById("deviceDetailsCard");
    const repairFormCard = document.getElementById("repairFormCard");
    const repairHistoryCard = document.getElementById("repairHistoryCard");
    const loadingSpinner = document.getElementById("loadingSpinner");
    
    function performSearch(serial) {
        if (!serial) return;
        
        loadingSpinner.style.display = "inline-block";
        
        fetch(`repair_management.php?action=fetch_device&serial=${encodeURIComponent(serial)}`)
            .then(res => res.json())
            .then(data => {
                loadingSpinner.style.display = "none";
                if (data.status === "success") {
                    // Populate details
                    document.getElementById("detailName").textContent = data.device.item_name || 'N/A';
                    document.getElementById("detailCategory").textContent = data.device.category_name || 'N/A';
                    document.getElementById("detailModel").textContent = data.device.brand_model || 'N/A';
                    document.getElementById("detailLocation").textContent = data.device.location || 'N/A';
                    
                    const statusBadge = document.getElementById("detailStatus");
                    statusBadge.textContent = data.device.present_condition || 'N/A';
                    statusBadge.className = "badge";
                    
                    const condition = (data.device.present_condition || '').toLowerCase();
                    if (condition.includes('good') || condition.includes('stock')) {
                        statusBadge.classList.add("bg-success");
                    } else if (condition.includes('assign')) {
                        statusBadge.classList.add("bg-primary");
                    } else if (condition.includes('damage') || condition.includes('repair')) {
                        statusBadge.classList.add("bg-warning", "text-dark");
                    } else {
                        statusBadge.classList.add("bg-secondary");
                    }
                    
                    // Populate current assignee details
                    const assigneeRow = document.getElementById("assigneeDetailsRow");
                    if (assigneeRow) {
                        if (data.device.emp_id) {
                            assigneeRow.style.display = "flex";
                            document.getElementById("detailAssignee").textContent = `${data.device.emp_name || 'N/A'} (ID: ${data.device.emp_id})`;
                            document.getElementById("detailDesignation").textContent = data.device.emp_designation || 'N/A';
                            document.getElementById("detailSection").textContent = data.device.emp_section || 'N/A';
                            document.getElementById("detailDeptCompany").textContent = `${data.device.emp_department || 'N/A'} (${data.device.emp_company || 'N/A'})`;
                        } else {
                            assigneeRow.style.display = "flex";
                            document.getElementById("detailAssignee").textContent = "Not Assigned (In Stock)";
                            document.getElementById("detailDesignation").textContent = "N/A";
                            document.getElementById("detailSection").textContent = "N/A";
                            document.getElementById("detailDeptCompany").textContent = "N/A";
                        }
                    }
                    
                    // Populate hidden fields in form
                    const formAssetId = document.getElementById("formAssetId");
                    const formSerialNumber = document.getElementById("formSerialNumber");
                    if (formAssetId) formAssetId.value = data.device.id;
                    if (formSerialNumber) formSerialNumber.value = serial;
                    
                    // Show modules
                    deviceDetailsCard.style.display = "block";
                    if (repairFormCard) repairFormCard.style.display = "block";
                    repairHistoryCard.style.display = "block";
                    
                    // History logs
                    const tbody = document.getElementById("historyTableBody");
                    tbody.innerHTML = "";
                    let totalCost = 0;
                    
                    if (data.history && data.history.length > 0) {
                        data.history.forEach(item => {
                            const cost = parseFloat(item.cost) || 0;
                            totalCost += cost;
                            
                            const tr = document.createElement("tr");
                            
                            const tdDate = document.createElement("td");
                            tdDate.textContent = item.repair_date;
                            tr.appendChild(tdDate);
                            
                            const tdIssue = document.createElement("td");
                            tdIssue.textContent = item.issue_description;
                            tr.appendChild(tdIssue);
                            
                            const tdCost = document.createElement("td");
                            tdCost.textContent = cost.toLocaleString('en-US', { minimumFractionDigits: 2 }) + " Tk";
                            tr.appendChild(tdCost);
                            
                            const tdReceipt = document.createElement("td");
                            if (item.receipt_file) {
                                const link = document.createElement("a");
                                link.href = item.receipt_file;
                                link.target = "_blank";
                                link.className = "btn btn-sm btn-outline-primary no-print";
                                link.innerHTML = '<i class="fas fa-receipt me-1"></i> View Invoice';
                                tdReceipt.appendChild(link);
                                
                                // For print, display simple file note
                                const printNote = document.createElement("span");
                                printNote.className = "d-none d-print-inline text-muted small";
                                printNote.textContent = "[Attached File]";
                                tdReceipt.appendChild(printNote);
                            } else {
                                tdReceipt.textContent = "No invoice uploaded";
                                tdReceipt.className = "text-muted small";
                            }
                            tr.appendChild(tdReceipt);
                            
                            const tdRemarks = document.createElement("td");
                            tdRemarks.textContent = item.remarks || '-';
                            tr.appendChild(tdRemarks);
                            
                            tbody.appendChild(tr);
                        });
                    } else {
                        tbody.innerHTML = `<tr><td colspan="5" class="text-center text-muted py-4"><i class="fas fa-wrench fa-2x mb-2 text-secondary" style="opacity: 0.3;"></i><br>No maintenance or repair record registered yet for this asset.</td></tr>`;
                    }
                    
                    document.getElementById("totalCostDisplay").textContent = totalCost.toLocaleString('en-US', { minimumFractionDigits: 2 }) + " Tk";
                    document.getElementById("printReportAssetInfo").textContent = `${data.device.item_name} (Serial: ${serial})`;
                } else {
                    deviceDetailsCard.style.display = "none";
                    if (repairFormCard) repairFormCard.style.display = "none";
                    repairHistoryCard.style.display = "none";
                    alert(data.message || "Asset not found.");
                }
            })
            .catch(err => {
                loadingSpinner.style.display = "none";
                console.error(err);
                alert("An error occurred while fetching device details.");
            });
    }
    
    searchForm.addEventListener("submit", (e) => {
        e.preventDefault();
        performSearch(serialInput.value.trim());
    });
    
    // Auto-fetch if serial is in query parameter
    const urlParams = new URLSearchParams(window.location.search);
    const serialQuery = urlParams.get("serial");
    if (serialQuery) {
        serialInput.value = serialQuery;
        performSearch(serialQuery);
    }
});
</script>
