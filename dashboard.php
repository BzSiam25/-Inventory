<?php
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}

if (($_GET['view'] ?? '') !== 'companies' && ($_GET['action'] ?? '') !== 'live_offices'
    && inventory_can_module($pdo, 'company_stock_report')) {
    require __DIR__ . '/inventory_analytics.php';
    exit;
}

$message = "";
// Check user roles
$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$user_factory = get_user_company();

// Retrieve the emp_id from the session
$emp_id = isset($_SESSION['emp_id']) ? $_SESSION['emp_id'] : '';

$factory_names = get_factory_names();
require_once __DIR__.'/dashboard_metrics_helper.php';
$office_metrics=dashboard_office_metrics($pdo,$factory_names);
if(($_GET['action']??'')==='live_offices'){
 header('Content-Type: application/json');header('Cache-Control: no-store');
 if(!$is_super_admin)$office_metrics=array_intersect_key($office_metrics,[$user_factory=>true]);
 echo json_encode(['success'=>true,'offices'=>$office_metrics]);exit;
}


// Define the items dynamically from active categories
$items = [];
try {
    $stmt_items = $pdo->query("SELECT name FROM categories WHERE status = 'active' ORDER BY id ASC");
    $items = $stmt_items->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
if (empty($items)) {
    $items = [
      'Server', 'Laptop', 'Desktop_PC', 'Printer', 'Scanner', 'Router_and_AP', 'Switch', 'Photocopier',
      'DVR_NVR', 'CCTV', 'Projector', 'PABX', 'Attendance_Device', 'Accessories_and_Others', 'Scrap'
    ];
}

// --- Dynamic Stats Calculation ---

// 1. Total Companies
$total_companies_count = count($factory_names);
if (!$is_super_admin && !empty($user_factory)) {
    $total_companies_count = 1;
}

// 2. Total Assets
$total_assets_count = 0;
try {
    if ($is_super_admin) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM assets WHERE delete_flag = 0");
        $total_assets_count = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM assets WHERE delete_flag = 0 AND (company_code = ? OR location = ?)");
        $stmt->execute([$user_factory, $user_factory]);
        $total_assets_count = (int)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    // Skip if error
}

// 3. Pending Requests
$pending_requests_count = 0;
try {
    if ($is_super_admin) {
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
    if ($is_super_admin) {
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

// 4B. Due Products Metrics
$due_metrics = [
    'total_due_qty' => 0,
    'total_due_items' => 0,
    'total_due_requisitions' => 0
];
try {
    if (!function_exists('get_system_due_metrics')) {
        require_once __DIR__ . '/requisition_receiving_helper.php';
    }
    $due_metrics = get_system_due_metrics($pdo, $is_super_admin ? null : $user_factory);
} catch (Exception $e) {}

// 5. Dynamic User Info
$current_user_name = "User";
$current_user_role = $is_super_admin ? "Super Admin" : ($is_admin ? "Company Admin ({$user_factory})" : "Company Moderator ({$user_factory})");
try {
    if ($is_super_admin) {
        $stmt_user = $pdo->prepare("SELECT name FROM admin WHERE super_identity=1 AND emp_id = ?");
        $stmt_user->execute([$emp_id]);
        if ($row = $stmt_user->fetch(PDO::FETCH_ASSOC)) {
            $current_user_name = $row['name'];
        } else {
            $current_user_name = "Admin User";
        }
    } else {
        $stmt_user = $pdo->prepare("SELECT name, designation FROM admin WHERE super_identity=0 AND emp_id = ?");
        $stmt_user->execute([$emp_id]);
        if ($row = $stmt_user->fetch(PDO::FETCH_ASSOC)) {
            $current_user_name = $row['name'];
            if (!empty($row['designation'])) {
                $current_user_role = $row['designation'] . ($is_admin ? " (Admin - {$user_factory})" : " (Moderator - {$user_factory})");
            }
        } else {
            $stmt_emp = $pdo->prepare("SELECT name, designation FROM employee_info WHERE emp_id = ?");
            $stmt_emp->execute([$emp_id]);
            if ($row_e = $stmt_emp->fetch(PDO::FETCH_ASSOC)) {
                $current_user_name = $row_e['name'];
                if (!empty($row_e['designation'])) {
                    $current_user_role = $row_e['designation'] . ($is_admin ? " (Admin - {$user_factory})" : " (Moderator - {$user_factory})");
                }
            }
        }
    }
} catch (PDOException $e) {
    // default
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Company Directory</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  
  <style>
    /* Exact UI Matching & Mobile Responsiveness */
    body { font-family: 'Outfit', sans-serif; background-color: #f8fafc !important; color: #0f172a; overflow-x: hidden; }
    
    @media (max-width: 768px) {
      .main-grid { padding: 12px !important; }
      .quick-actions { position: static !important; margin-bottom: 20px; }
      .summary-card { padding: 14px !important; gap: 10px !important; }
      .summary-icon { width: 42px !important; height: 42px !important; font-size: 1.2rem !important; }
      .summary-details h2 { font-size: 1.25rem !important; }
    }
    
    /* Summary Cards */
    .summary-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; display: flex; align-items: center; gap: 15px; height: 100%; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
    .summary-icon { width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; flex-shrink: 0; }
    .icon-blue { background: #eff6ff; color: #3b82f6; }
    .icon-green { background: #f0fdf4; color: #22c55e; }
    .icon-orange { background: #fff7ed; color: #f97316; }
    .icon-purple { background: #faf5ff; color: #a855f7; }
    .icon-red { background: #fef2f2; color: #ef4444; }
    .summary-details h4 { font-size: 0.8rem; color: #64748b; margin: 0 0 5px 0; font-weight: 500; text-transform: none; border: none; padding: 0;}
    .summary-details h2 { font-size: 1.5rem; font-weight: 700; color: #1e293b; margin: 0 0 5px 0; border: none; padding: 0; }
    .summary-details h2::after { display: none; }
    .summary-details p { font-size: 0.75rem; margin: 0; font-weight: 500;}
    .text-blue { color: #3b82f6; } .text-green { color: #22c55e; } .text-orange { color: #f97316; } .text-purple { color: #a855f7; }
    
    /* Layout */
    .main-grid { display: block; padding: 20px; }
    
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
    .view-toggles { display: flex; background: #f1f5f9; padding: 4px; border-radius: 10px; gap: 4px; }
    .view-toggles button { background: transparent; border: none; border-radius: 6px; padding: 6px 14px; color: #64748b; cursor: pointer; transition: all 0.3s; font-size: 1rem; }
    .view-toggles button:hover { color: #3b82f6; }
    .view-toggles button.active { background: #fff; color: #3b82f6; box-shadow: 0 2px 4px rgba(0,0,0,0.05); font-weight: bold; }
    
    .company-card { background: linear-gradient(145deg, #ffffff, #f8fafc); border: 1px solid rgba(226, 232, 240, 0.8); border-radius: 10px; padding: 8px; display: flex; flex-direction: column; transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 2px 4px -1px rgba(0, 0, 0, 0.05); height: 100%; position: relative; overflow: hidden; backdrop-filter: blur(10px); }
    .company-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; background: linear-gradient(90deg, #3b82f6, #8b5cf6); opacity: 0; transition: opacity 0.3s ease; }
    .company-card:hover { transform: translateY(-3px) scale(1.02); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); border-color: #cbd5e1; }
    .company-card:hover::before { opacity: 1; }
    
    .company-img { height: 32px; width: 32px; display: flex; align-items: center; justify-content: center; margin: 0 auto 8px auto; background: #eff6ff; border-radius: 8px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.05); }
    .company-img i { font-size: 1.1rem; background: -webkit-linear-gradient(135deg, #3b82f6, #8b5cf6); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
    
    .company-name { font-size: 0.8rem; font-weight: 700; color: #1e293b; text-align: center; margin-bottom: 8px; min-height: 18px; display: flex; align-items: center; justify-content: center; line-height: 1.2; }
    .company-stats { display: flex; justify-content: space-between; margin-bottom: 8px; background: #f1f5f9; padding: 6px; border-radius: 6px; }
    .stat-box { text-align: center; flex: 1; }
    .stat-box:first-child { border-right: 1px solid #e2e8f0; }
    .stat-box p { font-size: 0.55rem; color: #64748b; margin: 0 0 1px 0; text-transform: uppercase; letter-spacing: 0.5px; }
    .stat-box h5 { font-size: 0.85rem; font-weight: 800; color: #0f172a; margin: 0; }
    
    .company-status { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-size: 0.7rem; color: #64748b; font-weight: 500; }
    .status-badge { display: flex; align-items: center; gap: 4px; font-weight: 600; font-size: 0.65rem; padding: 2px 6px; border-radius: 20px; background: #f0fdf4; color: #16a34a; }
    .status-badge.maintenance { background: #fffbeb; color: #d97706; }
    .status-dot { width: 5px; height: 5px; border-radius: 50%; box-shadow: 0 0 0 2px #fff; }
    .status-dot.active { background: #22c55e; animation: pulse 2s infinite; }
    .status-dot.maintenance { background: #f59e0b; }
    
    @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.4); } 70% { box-shadow: 0 0 0 4px rgba(34, 197, 94, 0); } 100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); } }
    
    .open-btn { background: linear-gradient(135deg, #3b82f6, #2563eb); color: #fff; border: none; width: 100%; padding: 4px 8px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; transition: all 0.3s ease; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 4px; margin-top: auto; box-shadow: 0 2px 4px -1px rgba(59, 130, 246, 0.3); }
    .open-btn:hover { background: linear-gradient(135deg, #2563eb, #1d4ed8); transform: translateY(-1px); box-shadow: 0 4px 6px -1px rgba(59, 130, 246, 0.4); color: #fff; }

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
  <link rel="stylesheet" href="css/dashboard_home.css?v=20261101-2">
  <link rel="stylesheet" href="css/dashboard_workspace.css?v=20261119-4">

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

      const directorySearch = document.getElementById('companyDirectorySearch');
      const headerSearch = document.getElementById('searchInput');
      const directoryRows = document.querySelectorAll('.company-directory-row');
      function filterCompanies(value) {
        const query = value.trim().toLowerCase();
        let visible = 0;
        directoryRows.forEach(function(row) {
          const matches = row.dataset.companySearch.includes(query);
          row.hidden = !matches;
          if (matches) visible++;
        });
        document.getElementById('directoryVisibleCount').textContent = visible;
        document.getElementById('directoryEmpty').hidden = visible > 0;
      }
      [directorySearch, headerSearch].forEach(function(input) {
        if (input) input.addEventListener('input', function() {
          if (directorySearch) directorySearch.value = this.value;
          if (headerSearch) headerSearch.value = this.value;
          filterCompanies(this.value);
        });
      });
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
          
          liveDateTime.textContent = `${year}-${monthName}-${dayNum} ${strHours}:${minutes}:${seconds} ${ampm}`;
        }, 1000);
      }

    });
  </script>
</head>
<body class="dashboard-home">
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- SIDEBAR MUST BE FIRST -->
    <?php include 'sidebar.php'; ?>
    
    <!-- MAIN CONTENT MUST BE SECOND -->
    <div class="col-md-9 col-lg-10 p-0 d-flex flex-column dashboard-workspace">

      <?php $page_title = 'Company Directory'; $page_icon = 'fas fa-building'; include 'header.php'; ?>

      <!-- MAIN GRID -->
      <div class="main-grid">
        <section class="dashboard-intro">
          <div><span class="dashboard-eyebrow">WORKSPACE OVERVIEW</span><h1>Your companies, at a glance</h1><p>Choose a company to view its inventory and manage assets.</p></div>
          <a href="due_products.php" class="dashboard-due-link"><i class="fas fa-clipboard-list" aria-hidden="true"></i> Due products <span><?= number_format((int)$due_metrics['total_due_qty']) ?></span><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </section>
<?php if ($is_super_admin): ?>
        <details class="dashboard-security"><summary><span class="registration-key-heading"><span class="registration-key-icon"><i class="fas fa-key" aria-hidden="true"></i></span><span class="registration-key-copy"><span class="registration-key-title">Admin Registration Key <small>Super Admin only</small></span><span class="registration-key-description">Use this key to authorize a new administrator account.</span></span></span><span class="security-summary-action"><span class="registration-key-open-label">View key</span><span class="registration-key-close-label">Close</span><i class="fas fa-chevron-down" aria-hidden="true"></i></span></summary>
        <!-- Super Admin Security Secret Key Card -->
        <div class="card mb-4" style="background: linear-gradient(135deg, #1E3A8A 0%, #1E40AF 50%, #2563EB 100%); border: none; border-radius: 14px; box-shadow: 0 4px 20px rgba(37,99,235,0.15); color: #fff;">
          <div class="card-body p-3 p-md-3">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
              <div class="d-flex align-items-center gap-3">
                <div style="width: 42px; height: 42px; border-radius: 11px; background: rgba(255,255,255,0.15); backdrop-filter: blur(8px); display: flex; align-items: center; justify-content: center; font-size: 1.2rem; color: #93C5FD; flex-shrink: 0;">
                  <i class="fas fa-shield-halved"></i>
                </div>
                <div>
                  <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                    <h5 class="m-0 fw-bold text-white" style="font-size: 0.92rem; letter-spacing: -0.2px;">Admin Registration Secret Key</h5>
                    <span class="badge bg-success" style="font-size: 0.65rem; padding: 2px 7px; border-radius: 20px; font-weight: 600;"><i class="fas fa-lock me-1"></i>Super Admin Only</span>
                  </div>
                  <p class="m-0 text-white-50" style="font-size: 0.75rem;">Required at <span class="text-white fw-semibold">register.php</span> popup to authorize new Administrator accounts.</p>
                </div>
              </div>
              
              <!-- Key Display & Action Controls -->
              <div class="d-flex align-items-center gap-2 bg-white bg-opacity-10 p-1 px-2 rounded-3 border border-white border-opacity-25" style="backdrop-filter: blur(10px); flex-shrink: 0;">
                <span class="text-white-50 small ps-1" style="font-size: 0.74rem;"><i class="fas fa-key me-1"></i>Key:</span>
                <input type="password" id="adminSecretKeyVal" readonly value="<?= htmlspecialchars(defined('ADMIN_SECRET_KEY') ? ADMIN_SECRET_KEY : '') ?>" style="background: transparent; border: none; color: #fff; font-family: monospace; font-size: 0.88rem; width: 175px; outline: none; font-weight: 700;">
                
                <button type="button" class="btn btn-sm btn-link text-white p-1 text-decoration-none" onclick="toggleSecretVisibility()" title="Show/Hide Secret Key" id="toggleSecretBtn" style="font-size: 0.85rem;">
                  <i class="far fa-eye" id="secretEyeIcon"></i>
                </button>
                
                <button type="button" class="btn btn-sm btn-light fw-bold px-2 py-1" onclick="copySecretKey()" id="copySecretBtn" style="font-size: 0.73rem; border-radius: 6px; color: #1E3A8A; white-space: nowrap;">
                  <i class="far fa-copy me-1"></i><span id="copyBtnText">Copy</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        </details>
        <script>
        function toggleSecretVisibility(){
          var input = document.getElementById('adminSecretKeyVal');
          var icon = document.getElementById('secretEyeIcon');
          if(!input) return;
          if(input.type === 'password'){
            input.type = 'text';
            if(icon) icon.className = 'far fa-eye-slash';
          } else {
            input.type = 'password';
            if(icon) icon.className = 'far fa-eye';
          }
        }

        function copySecretKey(){
          var input = document.getElementById('adminSecretKeyVal');
          var copyBtnText = document.getElementById('copyBtnText');
          if(!input) return;
          var text = input.value || '';
          if(!text) return;

          function showCopied(){
            if(copyBtnText) copyBtnText.textContent = 'Copied!';
            setTimeout(function(){
              if(copyBtnText) copyBtnText.textContent = 'Copy';
            }, 2000);
          }

          function fallbackCopy(val){
            var ta = document.createElement('textarea');
            ta.value = val;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            ta.style.left = '-9999px';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            ta.setSelectionRange(0, val.length);
            var ok = false;
            try {
              ok = document.execCommand('copy');
            } catch (e) {
              ok = false;
            }
            document.body.removeChild(ta);
            return ok;
          }

          if(navigator.clipboard && window.isSecureContext){
            navigator.clipboard.writeText(text).then(function(){
              showCopied();
            }).catch(function(){
              if(fallbackCopy(text)) showCopied();
            });
          } else {
            if(fallbackCopy(text)) showCopied();
          }
        }
        </script>
        <?php endif; ?>

        <section class="company-directory" aria-label="Company directory">
          <div class="directory-table-wrap">
          <table class="directory-table">
            <thead><tr><th scope="col">Company / Branch</th><th scope="col">Code</th><th scope="col" class="directory-number">Assigned Assets</th><th scope="col" class="directory-number">Returned Devices</th><th scope="col" class="directory-number">Employees</th><th scope="col"><span class="visually-hidden">Open inventory</span></th></tr></thead>
            <tbody>
            <?php
            $factory_icons = ['HO'=>'fa-building','STML'=>'fa-industry','KSML'=>'fa-cogs','KTL'=>'fa-tshirt','PFL'=>'fa-layer-group','PYDL'=>'fa-tint','PRSL'=>'fa-sync','PSSL'=>'fa-recycle','PFS'=>'fa-user-tie'];

            foreach ($factory_names as $short_code => $full_name) {
              if (!$is_super_admin && $short_code != $user_factory) {
                continue;
              }
              $icon_class=$factory_icons[$short_code]??'fa-building';
              
              $metrics=$office_metrics[$short_code]??['assets'=>0,'returned'=>0,'employees'=>0];
              $ast=number_format($metrics['assets']);$emp_c=number_format($metrics['employees']);
              $st = 'active'; // Default active status
            ?>
              <tr class="company-directory-row" data-office="<?=htmlspecialchars($short_code,ENT_QUOTES,'UTF-8')?>" data-company-search="<?= htmlspecialchars(strtolower($short_code . ' ' . $full_name), ENT_QUOTES, 'UTF-8') ?>">
                <td><div class="directory-company"><span class="directory-company-icon"><i class="fas <?=htmlspecialchars($icon_class)?>" aria-hidden="true"></i></span><div><a class="directory-company-name" href="view_details.php?company=<?= urlencode($short_code) ?>"><?= htmlspecialchars($full_name) ?></a><span class="directory-company-caption"><?= $short_code === 'HO' ? 'Head office' : 'Company / Branch' ?></span></div></div></td>
                <td><span class="directory-code"><?= htmlspecialchars($short_code) ?></span></td>
                <td class="directory-number"><span class="directory-value" data-office-count="assets"><?= $ast ?></span><span class="directory-mobile-label">Assigned Assets</span></td>
                <td class="directory-number"><span class="directory-value" data-office-count="returned"><?=number_format($metrics['returned'])?></span><span class="directory-mobile-label">Returned Devices</span></td>
                <td class="directory-number"><span class="directory-value" data-office-count="employees"><?= $emp_c ?></span><span class="directory-mobile-label">Employees</span></td>
                <td class="directory-action"><a href="view_details.php?company=<?= urlencode($short_code) ?>" aria-label="Open <?= htmlspecialchars($full_name) ?> inventory">Open inventory <span><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></span></a></td>
              </tr>
            <?php } ?>
            </tbody>
          </table>
          <div id="directoryEmpty" class="directory-empty" hidden><i class="fas fa-search" aria-hidden="true"></i><p>No companies match your search.</p></div>
          </div>
          <p class="px-3 py-2 m-0 small text-muted" id="officeLiveStatus" role="status">Assigned assets include employee and shared devices. Returned devices are counted separately. Updates every 10 seconds.</p><div class="directory-footer"><span><span id="directoryVisibleCount"><?= $total_companies_count ?></span> companies in your workspace</span><span><i class="fas fa-lock" aria-hidden="true"></i> Access based on your account</span></div>
        </section>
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
<script src="js/dashboard_office_live.js?v=20261029-1"></script>
<script src="js/dashboard_sticky_heading.js?v=20261119-1"></script>
</body>
</html>

