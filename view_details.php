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

/* ── Asset categories with icons & accent colours ──────────── */
$labels_tables = [
    'Server'              => ['table'=>'server',              'icon'=>'server',         'color'=>'#7c3aed'],
    'Laptop'              => ['table'=>'laptop',              'icon'=>'laptop',          'color'=>'#2563eb'],
    'Desktop-PC'          => ['table'=>'desktop_pc',          'icon'=>'monitor',         'color'=>'#16a34a'],
    'Printer'             => ['table'=>'printer',             'icon'=>'printer',         'color'=>'#d97706'],
    'Scanner'             => ['table'=>'scanner',             'icon'=>'scan-line',       'color'=>'#7c3aed'],
    'Router & AP'         => ['table'=>'router_and_ap',       'icon'=>'wifi',            'color'=>'#0891b2'],
    'Switch'              => ['table'=>'switch',              'icon'=>'arrow-left-right','color'=>'#2563eb'],
    'Photocopier'         => ['table'=>'photocopier',         'icon'=>'copy',            'color'=>'#0e7490'],
    'CCTV'                => ['table'=>'cctv',                'icon'=>'cctv',            'color'=>'#dc2626'],
    'DVR-NVR'             => ['table'=>'dvr_nvr',             'icon'=>'video',           'color'=>'#16a34a'],
    'Projector'           => ['table'=>'projector',           'icon'=>'projector',       'color'=>'#d97706'],
    'PABX'                => ['table'=>'pabx',                'icon'=>'phone',           'color'=>'#7c3aed'],
    'Attendance Device'   => ['table'=>'attendance_device',   'icon'=>'fingerprint',     'color'=>'#0891b2'],
    'Accessories & Others'=> ['table'=>'accessories_and_others','icon'=>'package',       'color'=>'#64748b'],
];

/* ── Search / table view ────────────────────────────────────── */
$search_value  = htmlspecialchars($_GET['search'] ?? '');
$search_table  = '';
$table_data    = [];
$paginated_data= [];

if (!empty($search_value)) {
    $normalized_search = strtolower(str_replace([' ', '-', '&'], '_', $search_value));
    $search_table = $normalized_search;
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE :pat");
        $stmt->execute([':pat' => $search_table . '%']);
        $matched_table = $stmt->fetchColumn();
        if ($matched_table) {
            $stmt = $pdo->prepare("SHOW COLUMNS FROM `$matched_table`");
            $stmt->execute();
            $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $excluded_columns = ['delete_flag','scrap_flag','location','created_at','updated_at','transfer_flag'];
            $selected_columns = array_diff($columns, $excluded_columns);
            if (!empty($selected_columns)) {
                $cols_sql = implode(", ", array_map(fn($c)=>"`$c`", $selected_columns));
                $stmt = $pdo->prepare(
                    "SELECT $cols_sql FROM `$matched_table`
                     WHERE (company_code = :cc AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)
                        OR (transfer_flag = 1 AND location = :cc AND delete_flag = 0 AND scrap_flag = 0)"
                );
                $stmt->execute([':cc' => $short_code]);
                $table_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } catch (PDOException $e) {}
}

$results_per_page = 12;
$total_results    = count($table_data);
$total_pages      = max(1, ceil($total_results / $results_per_page));
$page             = max(1, min((int)($_GET['page'] ?? 1), $total_pages));
$start_row        = ($page - 1) * $results_per_page;
$paginated_data   = array_slice($table_data, $start_row, $results_per_page);

/* ── Asset counts (stat cards) ──────────────────────────────── */
$stats = [];
foreach ($labels_tables as $label => $cfg) {
    $t = $cfg['table'];
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM `$t`
             WHERE ((company_code = :cc AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)
                 OR (transfer_flag = 1 AND location = :cc AND delete_flag = 0 AND scrap_flag = 0))"
        );
        $stmt->execute([':cc' => $short_code]);
        $stats[$label] = array_merge($cfg, ['count' => (int)$stmt->fetchColumn()]);
    } catch (PDOException $e) {
        $stats[$label] = array_merge($cfg, ['count' => 0]);
    }
}

/* ── Asset Summary: aggregate present_condition across all tables ── */
$cond_active = 0; $cond_inactive = 0; $cond_maintenance = 0;
$active_keywords      = ['running','active','ok'];
$inactive_keywords    = ['stock in hand','idle','inactive','transferred'];
$maintenance_keywords = ['out of order','under maintenance','repair','recycled'];

foreach ($labels_tables as $label => $cfg) {
    $t = $cfg['table'];
    try {
        // Check if present_condition column exists
        $cols = $pdo->query("SHOW COLUMNS FROM `$t` LIKE 'present_condition'")->fetchAll();
        if (empty($cols)) continue;

        $stmt = $pdo->prepare(
            "SELECT present_condition, COUNT(*) as cnt FROM `$t`
             WHERE ((company_code = :cc AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)
                 OR (transfer_flag = 1 AND location = :cc AND delete_flag = 0 AND scrap_flag = 0))
             GROUP BY present_condition"
        );
        $stmt->execute([':cc' => $short_code]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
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
            if (!$matched && $cnt > 0) $cond_inactive += $cnt; // anything else = inactive
        }
    } catch (PDOException $e) {}
}
$grand_total = $cond_active + $cond_inactive + $cond_maintenance;

$max_count = 0;
foreach ($stats as $s) {
    if ($s['count'] > $max_count) $max_count = $s['count'];
}

/* ── Recent Activity: latest records across all asset tables ── */
$recent_activity = [];
foreach ($labels_tables as $label => $cfg) {
    $t = $cfg['table'];
    try {
        $hasCols = $pdo->query("SHOW COLUMNS FROM `$t` LIKE 'date_and_time'")->fetchAll();
        if (empty($hasCols)) continue;
        $stmt = $pdo->prepare(
            "SELECT purbani_serial_number, item_name, date_and_time FROM `$t`
             WHERE company_code = :cc AND delete_flag = 0 AND scrap_flag = 0
             ORDER BY date_and_time DESC LIMIT 2"
        );
        $stmt->execute([':cc' => $short_code]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $recent_activity[] = [
                'label'  => $label,
                'serial' => $row['purbani_serial_number'],
                'name'   => $row['item_name'],
                'action' => 'Added',
                'ts'     => $row['date_and_time'],
                'icon'   => $cfg['icon'],
                'color'  => $cfg['color'],
            ];
        }
    } catch (PDOException $e) {}
}
// Sort by timestamp desc and keep latest 6
usort($recent_activity, fn($a,$b) => strtotime($b['ts']) - strtotime($a['ts']));
$recent_activity = array_slice($recent_activity, 0, 6);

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
        <a href="dashboard.php" class="vd-header-action">
          <i data-lucide="arrow-left" class="lucide-icon"></i>
          <span>Dashboard</span>
        </a>
      </div>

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
            <a href="?company=<?= $short_code ?>&search=<?= urlencode($s['table']) ?>" class="vd-asset-link" title="View <?= htmlspecialchars($label) ?>">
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

document.addEventListener('DOMContentLoaded', () => {
  lucide.createIcons();
});
</script>
</body>
</html>