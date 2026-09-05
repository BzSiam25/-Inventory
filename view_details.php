<?php
include 'config.php';
session_start();

if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit();
}

$emp_id  = $_SESSION['emp_id'];
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

$is_user = false;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE emp_id = :emp_id");
    $stmt->execute(['emp_id' => $emp_id]);
    $is_user = $stmt->fetchColumn() > 0;
} catch (PDOException $e) { $is_user = false; }

/* ── Company lookup ─────────────────────────────────────────── */
$factory_names = get_factory_names();
$short_code   = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : null;
$company_name = $factory_names[$short_code] ?? 'Unknown Company';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add_cat'])) {
    $cat_name = trim($_POST['name'] ?? '');
    $cat_slug = trim($_POST['slug'] ?? '');
    $cat_code = trim($_POST['unique_code'] ?? '');
    $cat_icon = trim($_POST['icon_class'] ?? 'fas fa-tags');
    $cat_status = 'active';

    if (!empty($cat_name)) {
        if (empty($cat_slug)) {
            $cat_slug = strtolower(str_replace(' ', '_', $cat_name));
        }
        $cat_slug = strtolower(str_replace('-', '_', $cat_slug));
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ? OR slug = ?");
            $check->execute([$cat_slug, str_replace('_', '-', $cat_slug)]);
            if ($check->fetchColumn() == 0) {
                $stmt = $pdo->prepare("INSERT INTO categories (name, slug, icon_class, status) VALUES (?, ?, ?, ?)");
                $stmt->execute([$cat_name, $cat_slug, $cat_icon, $cat_status]);
            }
            if (!empty($cat_code)) {
                $check_l = $pdo->prepare("SELECT COUNT(*) FROM list WHERE item_name = ?");
                $check_l->execute([$cat_name]);
                if ($check_l->fetchColumn() == 0) {
                    $stmt_l = $pdo->prepare("INSERT INTO list (item_name, short_name) VALUES (?, ?)");
                    $stmt_l->execute([$cat_name, $cat_code]);
                }
            }
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            
            // Auto provision table after transaction commit
            ensure_category_table_exists($pdo, $cat_slug);

            require_once 'notification_helper.php';
            create_notification($pdo, 'System', 'New Master Item Added', "Added new master item {$cat_name}", $_SESSION['emp_id'], 'Category', null, $cat_name, 'manage_categories.php');
            $msg = "<div class='alert alert-success alert-dismissible fade show'><i class='fas fa-check-circle me-1'></i> Category '{$cat_name}' added successfully!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = "<div class='alert alert-danger alert-dismissible fade show'><i class='fas fa-exclamation-circle me-1'></i> Error: " . htmlspecialchars($e->getMessage()) . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    }
}

/* ── Category mapping to Lucide icons & accent colors ──────── */
$category_meta = [
    'server'                 => ['icon' => 'server',           'color' => '#7c3aed'],
    'laptop'                 => ['icon' => 'laptop',           'color' => '#2563eb'],
    'desktop_pc'             => ['icon' => 'monitor',          'color' => '#16a34a'],
    'printer'                => ['icon' => 'printer',          'color' => '#d97706'],
    'scanner'                => ['icon' => 'scan-line',        'color' => '#7c3aed'],
    'router_and_ap'          => ['icon' => 'wifi',             'color' => '#0891b2'],
    'switch'                 => ['icon' => 'arrow-left-right', 'color' => '#2563eb'],
    'photocopier'            => ['icon' => 'copy',             'color' => '#0e7490'],
    'cctv'                   => ['icon' => 'cctv',             'color' => '#dc2626'],
    'dvr_nvr'                => ['icon' => 'video',            'color' => '#16a34a'],
    'projector'              => ['icon' => 'projector',        'color' => '#d97706'],
    'pabx'                   => ['icon' => 'phone',            'color' => '#7c3aed'],
    'attendance_device'      => ['icon' => 'fingerprint',      'color' => '#0891b2'],
    'accessories_and_others' => ['icon' => 'package',          'color' => '#64748b'],
];

/* ── Fetch active categories from database ────────────────── */
try {
    $categories_stmt = $pdo->query("SELECT * FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
    $db_categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $db_categories = [];
}

/* ── Search / table view ────────────────────────────────────── */
$search_value  = htmlspecialchars($_GET['search'] ?? '');
$search_table  = '';
$table_data    = [];
$paginated_data= [];

if (!empty($search_value)) {
    try {
        // Find matched category by name or slug
        $cat_stmt = $pdo->prepare("SELECT * FROM categories WHERE slug = :val OR name = :val");
        $cat_stmt->execute([':val' => $search_value]);
        $matched_cat = $cat_stmt->fetch(PDO::FETCH_ASSOC);
        if ($matched_cat) {
            $cat_id = $matched_cat['id'];
            $search_table = $matched_cat['slug'];
            // Fetch all assets for this category and company
            $stmt = $pdo->prepare("
                SELECT purbani_serial_number, prd_serial_number, item_name, brand_model, present_condition, comments, date_and_time
                FROM assets
                WHERE category_id = :cat_id
                  AND (((company_code = :cc AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)
                    OR (transfer_flag = 1 AND location = :cc AND delete_flag = 0 AND scrap_flag = 0)))
            ");
            $stmt->execute([':cat_id' => $cat_id, ':cc' => $short_code]);
            $table_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {}
}

$results_per_page = 12;
$total_results    = count($table_data);
$total_pages      = max(1, ceil($total_results / $results_per_page));
$page             = max(1, min((int)($_GET['page'] ?? 1), $total_pages));
$start_row        = ($page - 1) * $results_per_page;
$paginated_data   = array_slice($table_data, $start_row, $results_per_page);

/* ── Asset counts (stat cards) from unified assets table ───── */
$stats = [];
try {
    // Fetch counts grouped by category_id for this company
    $counts_stmt = $pdo->prepare("
        SELECT category_id, COUNT(*) as cnt 
        FROM assets
        WHERE ((company_code = :cc AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)
           OR (transfer_flag = 1 AND location = :cc AND delete_flag = 0 AND scrap_flag = 0))
        GROUP BY category_id
    ");
    $counts_stmt->execute([':cc' => $short_code]);
    $category_counts = $counts_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $category_counts = [];
}

foreach ($db_categories as $cat) {
    $slug = $cat['slug'];
    $cat_id = $cat['id'];
    $meta = $category_meta[$slug] ?? ['icon' => 'package', 'color' => '#64748b'];
    
    $stats[$cat['name']] = [
        'id'     => $cat_id,
        'table'  => $slug,
        'icon'   => $meta['icon'],
        'color'  => $meta['color'],
        'count'  => (int)($category_counts[$cat_id] ?? 0)
    ];
}

/* ── Asset Summary: condition counts from unified assets table ── */
$cond_active = 0; $cond_inactive = 0; $cond_maintenance = 0;
$active_keywords      = ['running','active','ok'];
$inactive_keywords    = ['stock in hand','idle','inactive','transferred'];
$maintenance_keywords = ['out of order','under maintenance','repair','recycled'];

try {
    $stmt = $pdo->prepare("
        SELECT present_condition, COUNT(*) as cnt 
        FROM assets
        WHERE ((company_code = :cc AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)
           OR (transfer_flag = 1 AND location = :cc AND delete_flag = 0 AND scrap_flag = 0))
        GROUP BY present_condition
    ");
    $stmt->execute([':cc' => $short_code]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $c   = strtolower(trim($r['present_condition'] ?? ''));
        $cnt = (int)$r['cnt'];
        $matched = false;
        foreach ($active_keywords as $kw) {
            if (str_contains($c, $kw)) { $cond_active += $cnt; $matched = true; break; }
        }
        if (!$matched) foreach ($maintenance_keywords as $kw) {
            if (str_contains($c, $kw)) { $cond_maintenance += $cnt; $matched = true; break; }
        }
        if (!$matched) foreach ($inactive_keywords as $kw) {
            if (str_contains($c, $kw)) { $cond_inactive += $cnt; $matched = true; break; }
        }
        if (!$matched && $cnt > 0) $cond_inactive += $cnt;
    }
} catch (PDOException $e) {}
$grand_total = $cond_active + $cond_inactive + $cond_maintenance;

$max_count = 0;
foreach ($stats as $s) {
    if ($s['count'] > $max_count) $max_count = $s['count'];
}

/* ── Recent Activity: latest records from unified assets table ── */
$recent_activity = [];
try {
    $stmt = $pdo->prepare("
        SELECT a.purbani_serial_number, a.item_name, a.date_and_time, c.name as cat_name, c.slug as cat_slug
        FROM assets a
        JOIN categories c ON a.category_id = c.id
        WHERE a.company_code = :cc AND a.delete_flag = 0 AND a.scrap_flag = 0
        ORDER BY a.date_and_time DESC
        LIMIT 6
    ");
    $stmt->execute([':cc' => $short_code]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $slug = $row['cat_slug'];
        $meta = $category_meta[$slug] ?? ['icon' => 'package', 'color' => '#64748b'];
        $recent_activity[] = [
            'label'  => $row['cat_name'],
            'serial' => $row['purbani_serial_number'],
            'name'   => $row['item_name'],
            'action' => 'Added',
            'ts'     => $row['date_and_time'],
            'icon'   => $meta['icon'],
            'color'  => $meta['color'],
        ];
    }
} catch (PDOException $e) {}

/* ── Current user display info ──────────────────────────────── */
$current_user_name = $_SESSION['name'] ?? 'User';
$current_user_role = $_SESSION['role'] ?? 'Employee';
$user_initials     = strtoupper(substr($current_user_name, 0, 1) . (strpos($current_user_name,' ')!==false ? substr($current_user_name, strpos($current_user_name,' ')+1, 1) : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($company_name) ?> | Inventory System</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <link rel="stylesheet" href="css/view_details.css">
</head>
<body>

<div id="wrapper">

  <?php include 'sidebar.php'; ?>

  <div id="page-content-wrapper">

    <!-- TOP NAVBAR -->
    <header class="vd-topbar">
      <div class="vd-topbar-left">
        <button class="vd-topbar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
          <i data-lucide="menu" class="lucide-icon"></i>
        </button>
        <div class="vd-topbar-breadcrumb">
          <span class="vd-breadcrumb-company"><?= htmlspecialchars($company_name) ?></span>
          <span class="vd-breadcrumb-sep">/</span>
          <span class="vd-breadcrumb-page">Inventory</span>
        </div>
      </div>
      <div class="vd-topbar-right">
        <div class="vd-topbar-clock">
          <i data-lucide="clock" class="lucide-icon"></i>
          <span id="vd-live-date"><?= date('Y-M-d') ?></span>
          <span class="vd-clock-dot"></span>
          <span id="vd-live-time"><?= date('h:i A') ?></span>
        </div>
        <button class="vd-topbar-iconbtn" title="Notifications">
          <i data-lucide="bell" class="lucide-icon"></i>
        </button>
        <div class="vd-topbar-user">
          <div class="vd-user-avatar"><?= htmlspecialchars($user_initials ?: 'U') ?></div>
          <div class="vd-user-info">
            <span class="vd-user-name"><?= htmlspecialchars($current_user_name) ?></span>
            <span class="vd-user-role"><?= htmlspecialchars($current_user_role) ?></span>
          </div>
        </div>
      </div>
    </header>

    <!-- SCROLLABLE PAGE BODY -->
    <main class="vd-main">

      <!-- PAGE HEADER -->
      <div class="vd-header">
        <div class="vd-header-left">
          <h1 class="vd-title">Asset Overview</h1>
          <p class="vd-subtitle">Click on any asset category to manage or view details</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <button type="button" class="vd-header-action" style="background: #2563EB; color: #ffffff; border: 1px solid #2563EB; cursor: pointer;" data-bs-toggle="modal" data-bs-target="#quickAddCatModal">
            <i data-lucide="plus-circle" class="lucide-icon"></i>
            <span>+ Add New Category</span>
          </button>
          <a href="manage_categories.php" class="vd-header-action" style="background: #f8fafc;">
            <i data-lucide="settings" class="lucide-icon"></i>
            <span>Manage All Categories</span>
          </a>
          <a href="dashboard.php" class="vd-header-action">
            <i data-lucide="arrow-left" class="lucide-icon"></i>
            <span>Dashboard</span>
          </a>
        </div>
      </div>

      <?= $msg ?>

      <!-- ASSET CARDS GRID -->
      <section class="vd-assets-grid">
        <?php foreach ($stats as $label => $s):
          $hex   = $s['color'];
          $count = $s['count'];
          $icon  = $s['icon'];
        ?>
        <article class="vd-asset-card" style="--accent:<?= $hex ?>;--bar-pct:<?= $max_count > 0 ? round($count/$max_count*100) : 0 ?>%;">
          <div class="vd-asset-top">
            <div class="vd-asset-iconbox">
              <i data-lucide="<?= $icon ?>" class="lucide-icon"></i>
            </div>
            <div class="vd-card-menu-wrap">
              <button class="vd-dots-btn" data-label="<?= htmlspecialchars($label) ?>" aria-label="Actions">
                <i data-lucide="more-horizontal" class="lucide-icon"></i>
              </button>
              <div class="vd-dropdown" id="dd-<?= md5($label) ?>">
                <a class="vd-dd-item" href="item.php?company=<?= $short_code ?>&action=view&category=<?= urlencode($s['table']) ?>">
                  <i data-lucide="eye" class="lucide-icon"></i> View
                </a>
                <a class="vd-dd-item" href="item.php?company=<?= $short_code ?>&action=entry&category=<?= urlencode($s['table']) ?>">
                  <i data-lucide="plus-circle" class="lucide-icon"></i> Add Asset
                </a>
                <a class="vd-dd-item" href="item.php?company=<?= $short_code ?>&action=edit&category=<?= urlencode($s['table']) ?>">
                  <i data-lucide="pencil" class="lucide-icon"></i> Edit
                </a>
                <a class="vd-dd-item" href="transfer_center.php?company=<?= $short_code ?>&category=<?= urlencode($s['table']) ?>">
                  <i data-lucide="arrow-right-left" class="lucide-icon"></i> Transfer Center
                </a>
                <a class="vd-dd-item" href="transfer_history.php?company=<?= $short_code ?>">
                  <i data-lucide="history" class="lucide-icon"></i> Transfer History
                </a>
              </div>
            </div>
          </div>
          <div class="vd-asset-body">
            <span class="vd-asset-label"><?= htmlspecialchars($label) ?></span>
            <span class="vd-asset-count"><?= number_format($count) ?></span>
            <span class="vd-asset-sub">Total Assets</span>
          </div>
          <div class="vd-asset-footer">
            <div class="vd-bar-track"><div class="vd-bar-fill"></div></div>
            <a href="item.php?company=<?= urlencode($short_code) ?>&action=view&category=<?= urlencode($s['table']) ?>" class="vd-asset-link" title="View <?= htmlspecialchars($label) ?>">
              <i data-lucide="arrow-right" class="lucide-icon"></i>
            </a>
          </div>
        </article>
        <?php endforeach; ?>
      </section>

      <!-- INFO BANNER -->
      <div class="vd-hint">
        <i data-lucide="info" class="lucide-icon"></i>
        <span>Click on any asset category above to view, add new assets, or manage existing records.</span>
      </div>

      <!-- BOTTOM TWO-COL -->
      <div class="vd-bottom-grid">

        <!-- Recent Activity -->
        <div class="vd-panel">
          <div class="vd-panel-head">
            <div class="vd-panel-head-left">
              <div class="vd-panel-icon">
                <i data-lucide="activity" class="lucide-icon"></i>
              </div>
              <span class="vd-panel-title">Recent Activity</span>
            </div>
            <a href="all_activity.php" class="vd-panel-link">
              View All <i data-lucide="arrow-right" class="lucide-icon"></i>
            </a>
          </div>
          <div class="vd-activity">
            <?php if (!empty($recent_activity)): ?>
              <?php foreach ($recent_activity as $act): ?>
                <div class="vd-act-row">
                  <div class="vd-act-dot" style="background:<?= $act['color'] ?>;"></div>
                  <div class="vd-act-content">
                    <div class="vd-act-main">
                      <span class="vd-act-serial"><?= htmlspecialchars($act['serial']) ?></span>
                      <span class="vd-act-badge"><?= htmlspecialchars($act['action']) ?></span>
                    </div>
                    <span class="vd-act-category"><?= htmlspecialchars($act['label']) ?></span>
                  </div>
                  <div class="vd-act-time">
                    <span><?= date('Y-M-d', strtotime($act['ts'])) ?></span>
                    <span><?= date('h:i A', strtotime($act['ts'])) ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="vd-empty" style="padding:2rem 0;">
                <div class="vd-empty-box">
                  <i data-lucide="inbox" class="lucide-icon"></i>
                </div>
                <p>No recent activity found for this company.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Asset Summary -->
        <div class="vd-panel">
          <div class="vd-panel-head">
            <div class="vd-panel-head-left">
              <div class="vd-panel-icon vd-panel-icon--chart">
                <i data-lucide="pie-chart" class="lucide-icon"></i>
              </div>
              <span class="vd-panel-title">Asset Summary</span>
            </div>
          </div>
          <div class="vd-summary">
            <div class="vd-donut-container">
              <canvas id="assetDonut" width="200" height="200"></canvas>
              <div class="vd-donut-overlay">
                <span class="vd-donut-number"><?= number_format($grand_total) ?></span>
                <span class="vd-donut-text">Total</span>
              </div>
            </div>
            <div class="vd-summary-legend">
              <div class="vd-legend-row">
                <span class="vd-legend-dot" style="background:#22c55e;"></span>
                <span class="vd-legend-label">Active</span>
                <span class="vd-legend-value"><?= number_format($cond_active) ?></span>
                <span class="vd-legend-pct"><?= $grand_total ? round($cond_active/$grand_total*100,1).'%' : '0%' ?></span>
              </div>
              <div class="vd-legend-row">
                <span class="vd-legend-dot" style="background:#f59e0b;"></span>
                <span class="vd-legend-label">Inactive</span>
                <span class="vd-legend-value"><?= number_format($cond_inactive) ?></span>
                <span class="vd-legend-pct"><?= $grand_total ? round($cond_inactive/$grand_total*100,1).'%' : '0%' ?></span>
              </div>
              <div class="vd-legend-row">
                <span class="vd-legend-dot" style="background:#ef4444;"></span>
                <span class="vd-legend-label">Under Maintenance</span>
                <span class="vd-legend-value"><?= number_format($cond_maintenance) ?></span>
                <span class="vd-legend-pct"><?= $grand_total ? round($cond_maintenance/$grand_total*100,1).'%' : '0%' ?></span>
              </div>
            </div>
          </div>
        </div>

      </div>

    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js"></script>

<script>
lucide.createIcons();

function updateClock() {
  const now = new Date();
  const mons = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  const d = String(now.getDate()).padStart(2,'0');
  const m = mons[now.getMonth()];
  const y = now.getFullYear();
  let h = now.getHours();
  const min = String(now.getMinutes()).padStart(2,'0');
  const ampm = h >= 12 ? 'PM' : 'AM';
  h = h % 12 || 12;
  document.getElementById('vd-live-date').textContent = `${y}-${m}-${d}`;
  document.getElementById('vd-live-time').textContent = `${String(h).padStart(2,'0')}:${min} ${ampm}`;
}
updateClock();
setInterval(updateClock, 60000);

document.getElementById('sidebarToggle')?.addEventListener('click', function() {
  document.getElementById('wrapper').classList.toggle('toggled');
});

document.querySelectorAll('.vd-dots-btn').forEach(btn => {
  btn.addEventListener('click', function(e) {
    e.stopPropagation();
    const dd = this.nextElementSibling;
    const card = this.closest('.vd-asset-card');
    if (dd) {
      document.querySelectorAll('.vd-dropdown.open').forEach(d => {
        if (d !== dd) {
          d.classList.remove('open');
          d.closest('.vd-asset-card')?.classList.remove('menu-open');
        }
      });
      const isOpen = dd.classList.toggle('open');
      if (card) card.classList.toggle('menu-open', isOpen);
    }
  });
});
document.addEventListener('click', () => {
  document.querySelectorAll('.vd-dropdown.open').forEach(d => d.classList.remove('open'));
  document.querySelectorAll('.vd-asset-card.menu-open').forEach(c => c.classList.remove('menu-open'));
});

document.addEventListener('DOMContentLoaded', () => {
  lucide.createIcons();
});

const donutCtx = document.getElementById('assetDonut')?.getContext('2d');
if (donutCtx) {
  const active      = <?= (int)$cond_active ?>;
  const inactive    = <?= (int)$cond_inactive ?>;
  const maintenance = <?= (int)$cond_maintenance ?>;
  const grandTotal  = active + inactive + maintenance;

  new Chart(donutCtx, {
    type: 'doughnut',
    data: {
      labels: ['Active', 'Inactive', 'Under Maintenance'],
      datasets: [{
        data: [active, inactive, maintenance],
        backgroundColor: ['#22c55e', '#f59e0b', '#ef4444'],
        borderColor:     ['#ffffff', '#ffffff', '#ffffff'],
        borderWidth: 3,
        hoverOffset: 6,
      }]
    },
    options: {
      cutout: '72%',
      responsive: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#1e293b',
          titleFont: { family: 'Inter', weight: '600', size: 12 },
          bodyFont: { family: 'Inter', size: 12 },
          cornerRadius: 8,
          padding: 10,
          callbacks: {
            label: ctx => {
              const pct = grandTotal ? ((ctx.parsed / grandTotal) * 100).toFixed(1) : 0;
              return ` ${ctx.label}: ${ctx.parsed.toLocaleString()} (${pct}%)`;
            }
          }
        }
      }
    }
  });
}
</script>

<!-- Quick Add Category Modal -->
<div class="modal fade" id="quickAddCatModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
      <div class="modal-header py-2.5 px-3 bg-light border-bottom">
        <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.92rem;"><i class="fas fa-plus-circle text-primary me-1.5"></i> Add New Category / Master Item</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action_add_cat" value="1">
        <div class="modal-body p-3" style="font-size: 0.84rem;">
          <div class="row g-2">
            <div class="col-md-12 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">Category / Item Name *</label>
              <input type="text" name="name" id="quick_cat_name" class="form-control" style="height: 36px; font-size: 0.84rem;" placeholder="e.g. Smart TV, Server, Scanner..." required>
            </div>
            <div class="col-md-6 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">URL Slug</label>
              <input type="text" name="slug" id="quick_cat_slug" class="form-control bg-light" style="height: 36px; font-size: 0.84rem;" placeholder="auto-generated" readonly>
            </div>
            <div class="col-md-6 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">Unique Code</label>
              <input type="text" name="unique_code" class="form-control" style="height: 36px; font-size: 0.84rem; text-transform: uppercase;" placeholder="e.g. TV, SRV, SC">
            </div>
            <div class="col-md-12 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">Icon Class</label>
              <input type="text" name="icon_class" class="form-control" style="height: 36px; font-size: 0.84rem;" value="fas fa-tags">
            </div>
          </div>
        </div>
        <div class="modal-footer py-2 px-3 bg-light border-top">
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="fas fa-save me-1"></i> Save &amp; Create Category</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('quick_cat_name')?.addEventListener('input', function() {
  var s = this.value.toLowerCase().replace(/\s+/g, '_').replace(/[^\w\-]+/g, '').replace(/\-\-+/g, '_');
  document.getElementById('quick_cat_slug').value = s;
});
</script>
</body>
</html>