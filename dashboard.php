<?php
session_start();

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$message = "";
// Check if the user is an admin
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
$user_factory = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : '';

// Retrieve the emp_id from the session
$emp_id = isset($_SESSION['emp_id']) ? $_SESSION['emp_id'] : '';

// Define an associative array to map factory short names to full names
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

// Define the items dropdown options
$items = [
  'Server', 'Laptop', 'Desktop_PC', 'Printer', 'Scanner', 'Router_and_AP', 'Switch', 'Photocopier',
  'DVR_NVR', 'CCTV', 'Projector', 'PABX', 'Attendance_Device', 'Accessories_and_Others', 'Scrap'
];

require_once 'config.php';

// --- Dynamic Stats Calculation ---

// 1. Total Companies
$total_companies_count = count($factory_names);
if (!$is_admin && !empty($user_factory)) {
    $total_companies_count = 1;
}

// 2. Total Assets
$total_assets_count = 0;
foreach ($items as $item) {
    $table_name = strtolower($item);
    try {
        if ($is_admin) {
            $stmt = $pdo->query("SELECT COUNT(*) FROM $table_name WHERE delete_flag = 0");
            $total_assets_count += (int)$stmt->fetchColumn();
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table_name WHERE delete_flag = 0 AND company_code = ?");
            $stmt->execute([$user_factory]);
            $total_assets_count += (int)$stmt->fetchColumn();
        }
    } catch (PDOException $e) {
        // Table might not exist yet, skip
    }
}

// 3. Pending Requests
$pending_requests_count = 0;
try {
    if ($is_admin) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM stock_out WHERE remarks IS NULL OR remarks LIKE '%pending%' OR remarks = ''");
        $pending_requests_count = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM stock_out WHERE (remarks IS NULL OR remarks LIKE '%pending%' OR remarks = '') AND company_code = ?");
        $stmt->execute([$user_factory]);
        $pending_requests_count = (int)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    // Skip if error
}

// 4. Total Employees
$total_employees_count = 0;
try {
    if ($is_admin) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM employee_info");
        $total_employees_count = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM employee_info WHERE company = ?");
        $stmt->execute([$user_factory]);
        $total_employees_count = (int)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    // Skip if error
}

// 5. Dynamic User Info
$current_user_name = "User";
$current_user_role = $is_admin ? "Super Admin" : "Employee";
try {
    if ($is_admin) {
        $stmt_user = $pdo->prepare("SELECT name FROM admin WHERE emp_id = ?");
        $stmt_user->execute([$emp_id]);
        if ($row = $stmt_user->fetch(PDO::FETCH_ASSOC)) {
            $current_user_name = $row['name'];
        } else {
            $current_user_name = "Admin User";
        }
    } else {
        $stmt_user = $pdo->prepare("SELECT name, designation FROM employee_info WHERE emp_id = ?");
        $stmt_user->execute([$emp_id]);
        if ($row = $stmt_user->fetch(PDO::FETCH_ASSOC)) {
            $current_user_name = $row['name'];
            $current_user_role = $row['designation'] ? $row['designation'] : "Employee";
        }
    }
} catch (PDOException $e) {
    // default
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
  <title>Dashboard</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  
  <style>
    /* Exact UI Matching from Image */
    body { font-family: 'Outfit', sans-serif; background-color: #f8fafc !important; color: #0f172a; overflow-x: hidden; }
    
    /* Summary Cards */
    .summary-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; display: flex; align-items: center; gap: 15px; height: 100%; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
    .summary-icon { width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; flex-shrink: 0; }
    .icon-blue { background: #eff6ff; color: #3b82f6; }
    .icon-green { background: #f0fdf4; color: #22c55e; }
    .icon-orange { background: #fff7ed; color: #f97316; }
    .icon-purple { background: #faf5ff; color: #a855f7; }
    .summary-details h4 { font-size: 0.8rem; color: #64748b; margin: 0 0 5px 0; font-weight: 500; text-transform: none; border: none; padding: 0;}
    .summary-details h2 { font-size: 1.5rem; font-weight: 700; color: #1e293b; margin: 0 0 5px 0; border: none; padding: 0; }
    .summary-details h2::after { display: none; }
    .summary-details p { font-size: 0.75rem; margin: 0; font-weight: 500;}
    .text-blue { color: #3b82f6; } .text-green { color: #22c55e; } .text-orange { color: #f97316; } .text-purple { color: #a855f7; }
    
    /* Layout */
    .main-grid { display: grid; grid-template-columns: 240px 1fr; gap: 20px; align-items: start; }
    
    /* Quick Actions */
    .quick-actions { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; position: sticky; top: 20px; }
    .quick-actions h3 { font-size: 1rem; font-weight: 600; color: #1e293b; margin-bottom: 15px; margin-top: 0; border: none; padding: 0; }
    .quick-actions h3::after { display: none; }
    .action-btn { display: flex; align-items: center; justify-content: space-between; padding: 12px 15px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 10px; text-decoration: none; color: #1e293b; font-weight: 500; font-size: 0.9rem; transition: all 0.2s; background: #fff; cursor: pointer; }
    .action-btn i.icon { margin-right: 10px; font-size: 1.1rem; width: 20px; text-align: center; }
    .action-btn i.arrow { color: #94a3b8; font-size: 0.8rem; }
    .action-btn:hover { background: #f8fafc; box-shadow: 0 2px 4px rgba(0,0,0,0.05); color: #3b82f6; }
    .action-btn.c-blue .icon { color: #3b82f6; }
    .action-btn.c-green .icon { color: #22c55e; }
    .action-btn.c-purple .icon { color: #a855f7; }
    .action-btn.c-orange .icon { color: #f97316; }

    /* Company Overview */
    .overview-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
    .overview-header h3 { font-size: 1rem; font-weight: 600; color: #1e293b; margin: 0; border: none; padding: 0;}
    .overview-header h3::after { display: none; }
    .view-toggles { display: flex; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden; }
    .view-toggles button { background: #fff; border: none; padding: 6px 12px; color: #64748b; cursor: pointer; }
    .view-toggles button.active { background: #3b82f6; color: #fff; }
    
    .company-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 15px; display: flex; flex-direction: column; transition: all 0.2s; box-shadow: 0 1px 3px rgba(0,0,0,0.02); height: 100%; }
    .company-card:hover { transform: translateY(-2px); box-shadow: 0 8px 12px -3px rgba(0,0,0,0.08); border-color: #cbd5e1; }
    .company-img { height: 45px; width: 100%; display: flex; align-items: center; justify-content: center; margin-bottom: 10px; }
    .company-img i { font-size: 2.2rem; background: -webkit-linear-gradient(135deg, #3b82f6, #8b5cf6); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
    
    .company-name { font-size: 0.85rem; font-weight: 600; color: #1e293b; text-align: center; margin-bottom: 12px; min-height: 20px; display: flex; align-items: center; justify-content: center; line-height: 1.2; }
    .company-stats { display: flex; justify-content: space-between; margin-bottom: 10px; }
    .stat-box { text-align: left; }
    .stat-box p { font-size: 0.7rem; color: #64748b; margin: 0 0 1px 0; }
    .stat-box h5 { font-size: 0.85rem; font-weight: 700; color: #1e293b; margin: 0; }
    
    .company-status { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; font-size: 0.75rem; color: #64748b; }
    .status-badge { display: flex; align-items: center; gap: 4px; font-weight: 500; font-size: 0.7rem; }
    .status-badge.active { color: #22c55e; }
    .status-badge.maintenance { color: #f59e0b; }
    .status-dot { width: 6px; height: 6px; border-radius: 50%; }
    .status-dot.active { background: #22c55e; }
    .status-dot.maintenance { background: #f59e0b; }
    
    .open-btn { background: #f8fafc; color: #3b82f6; border: 1px solid #e2e8f0; width: 100%; padding: 5px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; transition: all 0.2s; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 4px; margin-top: auto; }
    .open-btn:hover { background: #3b82f6; color: #fff; }

    /* List View Styles */
    .company-col.list-view { width: 100%; flex: 0 0 100%; max-width: 100%; }
    .company-card.list-view { flex-direction: row; align-items: center; padding: 10px 15px; height: auto; }
    .company-card.list-view .company-img { width: 40px; height: 40px; margin-bottom: 0; margin-right: 15px; flex-shrink: 0; }
    .company-card.list-view .company-img i { font-size: 1.8rem; }
    .company-card.list-view .company-name { margin-bottom: 0; margin-right: auto; min-height: auto; font-size: 0.95rem; justify-content: flex-start; text-align: left; flex: 1; }
    .company-card.list-view .company-stats { margin-bottom: 0; margin-right: 25px; gap: 20px; flex-shrink: 0; }
    .company-card.list-view .company-status { margin-bottom: 0; margin-right: 25px; flex-shrink: 0; min-width: 90px; }
    .company-card.list-view .open-btn { width: auto; margin-top: 0; padding: 5px 12px; flex-shrink: 0; }

    /* Override col-md-9 styles if injected from old css */
    .col-md-9.col-lg-10 { background-color: #f8fafc !important; }
  </style>

  <script>
    setTimeout(() => {
      const flashMessage = document.getElementById("flashMessage");
      if (flashMessage) {
        flashMessage.style.transition = "opacity 0.5s";
        flashMessage.style.opacity = "0";
        setTimeout(() => flashMessage.remove(), 500);
      }
    }, 4000);

    const isAdmin = <?php echo json_encode($is_admin); ?>;

    document.addEventListener("DOMContentLoaded", () => {
      if (!isAdmin) {
        // Disable Upload and All Data buttons if they exist
        const uploadBtn = document.getElementById("uploadBtn");
        if(uploadBtn) uploadBtn.disabled = true;

        const allDataBtn = document.getElementById("allDataBtn");
        if(allDataBtn) allDataBtn.disabled = true;
      }

      // Live Search Logic
      const searchInput = document.getElementById('searchInput');
      if (searchInput) {
        searchInput.addEventListener('input', function(e) {
          const searchTerm = e.target.value.toLowerCase();
          const companyCards = document.querySelectorAll('.company-card');
          
          companyCards.forEach(card => {
            const companyName = card.querySelector('.company-name').textContent.toLowerCase();
            // The card's parent is the .company-col wrapper
            const colWrapper = card.closest('.company-col');
            if (colWrapper) {
              if (companyName.includes(searchTerm)) {
                colWrapper.style.display = '';
              } else {
                colWrapper.style.display = 'none';
              }
            }
          });
        });
      }

      // Real-time Clock Logic
      const liveDateTime = document.getElementById('liveDateTime');
      if (liveDateTime) {
        setInterval(() => {
          const now = new Date();
          const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
          const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
          
          const dayName = days[now.getDay()];
          const dayNum = String(now.getDate()).padStart(2, '0');
          const monthName = months[now.getMonth()];
          const year = now.getFullYear();
          
          let hours = now.getHours();
          const minutes = String(now.getMinutes()).padStart(2, '0');
          const seconds = String(now.getSeconds()).padStart(2, '0');
          const ampm = hours >= 12 ? 'PM' : 'AM';
          
          hours = hours % 12;
          hours = hours ? hours : 12; // the hour '0' should be '12'
          const strHours = String(hours).padStart(2, '0');
          
          liveDateTime.textContent = `${dayName}, ${dayNum} ${monthName} ${year} ${strHours}:${minutes}:${seconds} ${ampm}`;
        }, 1000);
      }

      // Layout Toggle Logic
      const gridViewBtn = document.getElementById('gridViewBtn');
      const listViewBtn = document.getElementById('listViewBtn');
      const companyCols = document.querySelectorAll('.company-col');
      const companyCardsElements = document.querySelectorAll('.company-card');

      if (gridViewBtn && listViewBtn) {
        gridViewBtn.addEventListener('click', () => {
          gridViewBtn.classList.add('active');
          listViewBtn.classList.remove('active');
          companyCols.forEach(col => col.classList.remove('list-view'));
          companyCardsElements.forEach(card => card.classList.remove('list-view'));
        });

        listViewBtn.addEventListener('click', () => {
          listViewBtn.classList.add('active');
          gridViewBtn.classList.remove('active');
          companyCols.forEach(col => col.classList.add('list-view'));
          companyCardsElements.forEach(card => card.classList.add('list-view'));
        });
      }
    });
  </script>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- SIDEBAR MUST BE FIRST -->
    <?php include 'sidebar.php'; ?>
    
    <!-- MAIN CONTENT MUST BE SECOND -->
    <div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; background-color: #f8fafc;">

      <?php include 'header.php'; ?>

      <!-- MAIN GRID -->
      <div class="main-grid">
        
        <!-- QUICK ACTIONS (Left Col) -->
        <div>
          <div class="quick-actions">
            <h3>Quick Actions</h3>
            <a href="#" data-bs-toggle="modal" data-bs-target="#uploadModal" class="action-btn c-blue">
              <div><i class="fas fa-cloud-upload-alt icon"></i> Upload Asset</div>
              <i class="fas fa-chevron-right arrow"></i>
            </a>
            <a href="manage_employees.php" class="action-btn c-green">
              <div><i class="fas fa-user-plus icon"></i> Add Employee</div>
              <i class="fas fa-chevron-right arrow"></i>
            </a>
            <a href="product_requisition.php" class="action-btn c-purple">
              <div><i class="fas fa-clipboard-check icon"></i> Create Requisition</div>
              <i class="fas fa-chevron-right arrow"></i>
            </a>
            <a href="product_list.php" class="action-btn c-orange">
              <div><i class="fas fa-truck-loading icon"></i> Product Tracking</div>
              <i class="fas fa-chevron-right arrow"></i>
            </a>
          </div>
        </div>

        <!-- COMPANY OVERVIEW (Right Col) -->
        <div>
          <div class="overview-header">
            <h3>Company Overview</h3>
            <div class="view-toggles">
              <button class="active" id="gridViewBtn"><i class="fas fa-th"></i></button>
              <button id="listViewBtn"><i class="fas fa-list"></i></button>
            </div>
          </div>
          
          <div class="row g-3">
            <?php
            $factory_icons = [
              'HO' => 'fa-building',
              'STML' => 'fa-industry',
              'KSML' => 'fa-cogs',
              'KTL' => 'fa-tshirt',
              'PFL' => 'fa-layer-group',
              'PYDL' => 'fa-tint',
              'PRSL' => 'fa-sync',
              'PSSL' => 'fa-recycle',
              'PFS' => 'fa-user-tie'
            ];

            // Static placeholder data matching the image layout style
            $static_data = [
              'HO' => ['assets' => '4,250', 'emp' => '120', 'stat' => 'active'],
              'STML' => ['assets' => '2,350', 'emp' => '85', 'stat' => 'active'],
              'KSML' => ['assets' => '2,890', 'emp' => '60', 'stat' => 'active'],
              'KTL' => ['assets' => '1,950', 'emp' => '45', 'stat' => 'active'],
              'PFL' => ['assets' => '1,250', 'emp' => '40', 'stat' => 'active'],
              'PYDL' => ['assets' => '1,620', 'emp' => '35', 'stat' => 'active'],
              'PRSL' => ['assets' => '1,430', 'emp' => '30', 'stat' => 'active'],
              'PSSL' => ['assets' => '1,780', 'emp' => '28', 'stat' => 'active'],
              'PFS' => ['assets' => '950', 'emp' => '13', 'stat' => 'active']
            ];

            foreach ($factory_names as $short_code => $full_name) {
              if (!$is_admin && $short_code != $user_factory) {
                continue;
              }
              $icon_class = $factory_icons[$short_code] ?? 'fa-building';
              $ast = $static_data[$short_code]['assets'] ?? '0';
              $emp_c = $static_data[$short_code]['emp'] ?? '0';
              $st = $static_data[$short_code]['stat'] ?? 'active';
            ?>
              <div class="col-md-4 col-lg-3 col-xl-3 company-col">
                <div class="company-card">
                  <div class="company-img">
                    <i class="fas <?= $icon_class ?>"></i>
                  </div>
                  <div class="company-name"><?= $full_name ?></div>
                  

                  
                  <div class="company-status">
                    <span>Status</span>
                    <?php if ($st === 'active'): ?>
                      <div class="status-badge active"><div class="status-dot active"></div> Active</div>
                    <?php else: ?>
                      <div class="status-badge maintenance"><div class="status-dot maintenance"></div> Maintenance</div>
                    <?php endif; ?>
                  </div>
                  
                  <a href="view_details.php?company=<?= $short_code ?>" class="open-btn">
                    Open Dashboard <i class="fas fa-arrow-right" style="font-size:0.7rem; margin-top:2px;"></i>
                  </a>
                </div>
              </div>
            <?php } ?>
          </div>
        </div>

      </div> <!-- End main grid -->
    </div> <!-- End col-md-9 -->

    <!-- Upload Modal -->
    <div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="uploadModalLabel">Upload Excel File</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <form id="uploadForm" action="process_upload.php" method="POST" enctype="multipart/form-data">
              <div class="mb-3">
                <label for="itemSelect" class="form-label">Select Item</label>
                <select name="item" id="itemSelect" class="form-select" required>
                  <option value="" disabled selected>Select Item</option>
                  <?php foreach ($items as $item) : ?>
                    <option value="<?= strtolower($item) ?>"><?= strtolower($item) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-3">
                <label for="excelFile" class="form-label">Select Excel File</label>
                <input type="file" name="excelFile" id="excelFile" class="form-control" accept=".xls,.xlsx" required>
              </div>
              <button type="submit" class="btn btn-primary">Submit</button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- All Data Modal -->
    <div class="modal fade" id="allDataModal" tabindex="-1" aria-labelledby="allDataModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="allDataModalLabel">View All Table Data</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <form id="allDataForm" action="all_data.php" method="GET">
              <div class="mb-3">
                <label for="allItemSelect" class="form-label">Select Item</label>
                <select name="item" id="allItemSelect" class="form-select" required>
                  <option value="" disabled selected>Select Item</option>
                  <?php foreach ($items as $item) : ?>
                    <option value="<?= strtolower($item) ?>"><?= strtolower($item) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <button type="submit" class="btn btn-primary">View Data</button>
            </form>
          </div>
        </div>
      </div>
    </div> <!-- End Dashboard Body -->

  </div> <!-- End col-md-9 -->
</div> <!-- End row -->
</div> <!-- End container-fluid -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<?php include 'footer.php'; ?>
</body>
</html>

