<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';
require_once 'notification_helper.php';

// Admin-Only Access Guard
$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in'] || !$is_admin) {
    header("Location: dashboard.php");
    exit;
}

$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$type_filter = isset($_GET['type']) ? trim($_GET['type']) : '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Category Counts from Database
$count_all = (int)$pdo->query("SELECT COUNT(*) FROM notifications")->fetchColumn();
$count_dispatches = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type LIKE '%Stock Out%' OR type LIKE '%Dispatch%'")->fetchColumn();
$count_stock_in = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type LIKE '%Stock In%'")->fetchColumn();
$count_prod_reqs = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type LIKE '%Product Requisition%'")->fetchColumn();
$count_email_reqs = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type LIKE '%Email Requisition%'")->fetchColumn();
$count_transfers = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type LIKE '%Transfer%'")->fetchColumn();
$count_employees = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type LIKE '%Employee%'")->fetchColumn();

// Interactive Category Filter Definitions
$category_items = [
    [
        'key' => '',
        'label' => 'All Notifications',
        'short_label' => 'All Alerts',
        'count' => $count_all,
        'icon' => 'fas fa-layer-group',
        'icon_bg' => '#eff6ff',
        'icon_color' => '#2563eb',
        'border_color' => '#2563eb'
    ],
    [
        'key' => 'Stock In',
        'label' => 'Stock In',
        'short_label' => 'Stock In',
        'count' => $count_stock_in,
        'icon' => 'fas fa-box-archive',
        'icon_bg' => '#ecfdf5',
        'icon_color' => '#059669',
        'border_color' => '#10b981'
    ],
    [
        'key' => 'Product Requisition',
        'label' => 'Product Requisitions',
        'short_label' => 'Product Reqs',
        'count' => $count_prod_reqs,
        'icon' => 'fas fa-laptop',
        'icon_bg' => '#ecfeff',
        'icon_color' => '#0891b2',
        'border_color' => '#06b6d4'
    ],
    [
        'key' => 'Transfer',
        'label' => 'Asset Transfers',
        'short_label' => 'Transfers',
        'count' => $count_transfers,
        'icon' => 'fas fa-exchange-alt',
        'icon_bg' => '#eef2ff',
        'icon_color' => '#4f46e5',
        'border_color' => '#6366f1'
    ],
    [
        'key' => 'Employee',
        'label' => 'Employees',
        'short_label' => 'Employees',
        'count' => $count_employees,
        'icon' => 'fas fa-user-tie',
        'icon_bg' => '#fff1f2',
        'icon_color' => '#e11d48',
        'border_color' => '#f43f5e'
    ],
    [
        'key' => 'Stock Out',
        'label' => 'Dispatches',
        'short_label' => 'Dispatches',
        'count' => $count_dispatches,
        'icon' => 'fas fa-box-open',
        'icon_bg' => '#fffbeb',
        'icon_color' => '#d97706',
        'border_color' => '#f59e0b'
    ],
    [
        'key' => 'Email Requisition',
        'label' => 'Email Requisitions',
        'short_label' => 'Email Reqs',
        'count' => $count_email_reqs,
        'icon' => 'fas fa-envelope',
        'icon_bg' => '#faf5ff',
        'icon_color' => '#9333ea',
        'border_color' => '#a855f7'
    ]
];

// Build Dynamic SQL Query
$where_clauses = [];
$params = [];

if (!empty($type_filter)) {
    if ($type_filter === 'Stock Out' || $type_filter === 'Dispatch') {
        $where_clauses[] = "(type LIKE '%Stock Out%' OR type LIKE '%Dispatch%')";
    } else {
        $where_clauses[] = "type LIKE :type_filter";
        $params[':type_filter'] = '%' . $type_filter . '%';
    }
}

if (!empty($search_query)) {
    $where_clauses[] = "(title LIKE :sq OR message LIKE :sq OR reference_no LIKE :sq OR person_name LIKE :sq OR module LIKE :sq)";
    $params[':sq'] = '%' . $search_query . '%';
}

$where_sql = !empty($where_clauses) ? ' WHERE ' . implode(' AND ', $where_clauses) : '';

// Count Total Filtered Records
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications" . $where_sql);
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages = max(1, ceil($total_records / $limit));

// Fetch Paged Notifications
$sql = "SELECT * FROM notifications" . $where_sql . " ORDER BY id DESC LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$stmt->execute();
$paged_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Notification History";
$page_subtitle = "Complete archive and search log of all system notifications and alerts.";
$page_icon = "fas fa-bell";
$hide_header_search = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>System Notification History</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
    body { font-family: 'Inter', system-ui, -apple-system, sans-serif; background-color: #f8fafc; color: #0f172a; font-size: 13px; }
    
    /* Interactive KPI Filter Cards */
    .kpi-filter-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 10px;
        display: flex;
        align-items: center;
        gap: 9px;
        text-decoration: none;
        color: #0f172a;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        position: relative;
        min-height: 54px;
        cursor: pointer;
    }
    .kpi-filter-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
        border-color: #cbd5e1;
        color: #0f172a;
    }
    .kpi-filter-card.active {
        background: #f8faff;
        border-color: #2563eb !important;
        box-shadow: 0 2px 8px rgba(37, 99, 235, 0.14);
    }
    .kpi-filter-icon {
        width: 32px;
        height: 32px;
        border-radius: 7px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.90rem;
        flex-shrink: 0;
    }
    .kpi-filter-body {
        min-width: 0;
        flex: 1;
    }
    .kpi-filter-val {
        font-size: 1.15rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.1;
    }
    .kpi-filter-card.active .kpi-filter-val {
        color: #1d4ed8;
    }
    .kpi-filter-lbl {
        font-size: 0.67rem;
        font-weight: 600;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .kpi-filter-card.active .kpi-filter-lbl {
        color: #2563eb;
    }
    .kpi-active-badge {
        position: absolute;
        top: 4px;
        right: 6px;
        font-size: 0.68rem;
        color: #2563eb;
    }

    /* Filter Action Card */
    .filter-action-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 6px 12px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }

    /* High-Density Notification Table */
    .notif-table-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.03);
    }
    .notif-table { margin-bottom: 0; width: 100%; border-collapse: separate; border-spacing: 0; }
    .notif-table thead th {
        position: sticky;
        top: 0;
        background: #0f172a;
        color: #f8fafc;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        padding: 8px 10px;
        border: none;
        z-index: 5;
    }
    .notif-table tbody td {
        padding: 7px 10px;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.78rem;
    }
    .notif-table tbody tr:hover { background: #f8fafc; }
    .notif-table tbody tr.unread-row { background: #f0fdf4; }

    .type-badge {
        padding: 3px 7px;
        border-radius: 4px;
        font-size: 0.70rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        white-space: nowrap;
    }
    .bg-warning-subtle { background: #fffbe6 !important; color: #b45309 !important; border: 1px solid #fef08a !important; }
    .bg-info-subtle { background: #ecfeff !important; color: #0e7490 !important; border: 1px solid #a5f3fc !important; }
    .bg-purple-subtle { background: #faf5ff !important; color: #7e22ce !important; border: 1px solid #e9d5ff !important; }
    .bg-success-subtle { background: #f0fdf4 !important; color: #15803d !important; border: 1px solid #bbf7d0 !important; }
    .bg-primary-subtle { background: #eff6ff !important; color: #2563eb !important; border: 1px solid #bfdbfe !important; }
    .bg-secondary-subtle { background: #f1f5f9 !important; color: #475569 !important; border: 1px solid #cbd5e1 !important; }
    .text-purple { color: #9333ea !important; }

    .ref-pill {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-weight: 700;
        background: #f1f5f9;
        color: #0f172a;
        padding: 2px 6px;
        border-radius: 4px;
        font-size: 0.72rem;
        border: 1px solid #e2e8f0;
        display: inline-block;
        white-space: nowrap;
    }

    .person-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        color: #334155;
        font-weight: 500;
        font-size: 0.76rem;
    }
    .person-avatar {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.65rem;
        flex-shrink: 0;
    }

    /* Scrollbar */
    .table-responsive::-webkit-scrollbar { width: 5px; height: 5px; }
    .table-responsive::-webkit-scrollbar-track { background: transparent; }
    .table-responsive::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; background-color: #f8fafc; overflow-y: auto; overflow-x: hidden;">

<?php include 'header.php'; ?>

<div class="p-2.5 px-3">
<div style="max-width: 1400px; margin: 0 auto;">

<!-- 1. INTERACTIVE CATEGORY METRIC FILTER CARDS (7 Categories) -->
<div class="row g-2 mb-2">
    <?php foreach ($category_items as $cat): ?>
    <?php 
        $is_active = (empty($cat['key']) && empty($type_filter)) || (!empty($cat['key']) && $type_filter === $cat['key']);
        $link_params = [];
        if (!empty($cat['key'])) {
            $link_params['type'] = $cat['key'];
        }
        if (!empty($search_query)) {
            $link_params['search'] = $search_query;
        }
        $cat_href = 'notification_history.php' . (!empty($link_params) ? '?' . http_build_query($link_params) : '');
    ?>
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <a href="<?= $cat_href ?>" class="kpi-filter-card <?= $is_active ? 'active' : '' ?>" style="border-left: 3px solid <?= $cat['border_color'] ?>;" title="Filter by <?= htmlspecialchars($cat['label']) ?>">
            <div class="kpi-filter-icon" style="background-color: <?= $cat['icon_bg'] ?>; color: <?= $cat['icon_color'] ?>;">
                <i class="<?= $cat['icon'] ?>"></i>
            </div>
            <div class="kpi-filter-body">
                <div class="kpi-filter-val"><?= number_format($cat['count']) ?></div>
                <div class="kpi-filter-lbl"><?= htmlspecialchars($cat['short_label']) ?></div>
            </div>
            <?php if ($is_active): ?>
                <span class="kpi-active-badge" title="Active Filter"><i class="fas fa-check-circle"></i></span>
            <?php endif; ?>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<!-- 2. COMBINED SEARCH & ACTION TOOLBAR -->
<div class="filter-action-card mb-2">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <!-- Notification Search Bar -->
        <form method="GET" action="" class="d-flex align-items-center flex-grow-1" style="max-width: 480px;">
            <div class="input-group input-group-sm w-100">
                <span class="input-group-text bg-white border-end-0 text-muted ps-2.5">
                    <i class="fas fa-magnifying-glass"></i>
                </span>
                <input type="text" name="search" class="form-control border-start-0 border-end-0 ps-1" 
                       style="height: 32px; font-size: 0.78rem;" 
                       placeholder="Search title, reference #, person, message..." 
                       value="<?= htmlspecialchars($search_query) ?>">
                <?php if (!empty($type_filter)): ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter) ?>">
                <?php endif; ?>
                <?php if (!empty($search_query)): ?>
                    <a href="notification_history.php<?= !empty($type_filter) ? '?type=' . urlencode($type_filter) : '' ?>" 
                       class="btn btn-outline-secondary border-start-0 border-end-0 d-flex align-items-center px-2 text-muted" 
                       style="height: 32px; font-size: 0.75rem;" title="Clear Search">
                        <i class="fas fa-times"></i>
                    </a>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary px-3 fw-semibold" style="height: 32px; font-size: 0.76rem;">Search</button>
            </div>
        </form>

        <!-- Active Filter Indicator & Actions -->
        <div class="d-flex flex-wrap align-items-center gap-1.5 ms-auto">
            <?php if (!empty($type_filter) || !empty($search_query)): ?>
                <div class="d-none d-lg-flex align-items-center gap-1 me-1">
                    <span class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Active:</span>
                    <?php if (!empty($type_filter)): ?>
                        <span class="badge bg-light text-primary border d-inline-flex align-items-center gap-1" style="font-size: 0.72rem; padding: 4px 7px;">
                            <i class="fas fa-filter"></i> <?= htmlspecialchars($type_filter) ?>
                            <a href="notification_history.php<?= !empty($search_query) ? '?search=' . urlencode($search_query) : '' ?>" class="text-secondary text-decoration-none ms-1" title="Clear category">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($search_query)): ?>
                        <span class="badge bg-light text-dark border d-inline-flex align-items-center gap-1" style="font-size: 0.72rem; padding: 4px 7px;">
                            <i class="fas fa-search"></i> "<?= htmlspecialchars($search_query) ?>"
                            <a href="notification_history.php<?= !empty($type_filter) ? '?type=' . urlencode($type_filter) : '' ?>" class="text-secondary text-decoration-none ms-1" title="Clear search text">&times;</a>
                        </span>
                    <?php endif; ?>
                </div>
                <a href="notification_history.php" class="btn btn-sm btn-outline-secondary py-1 px-2.5 fw-semibold d-inline-flex align-items-center gap-1" style="font-size: 0.76rem; height: 32px;">
                    <i class="fas fa-rotate-right"></i> Reset
                </a>
            <?php endif; ?>

            <a href="#" id="historyMarkAllBtn" class="btn btn-sm btn-outline-success fw-semibold py-1 px-2.5 d-inline-flex align-items-center gap-1" style="font-size: 0.76rem; height: 32px;">
                <i class="fas fa-check-double"></i> Mark All as Read
            </a>
        </div>
    </div>
</div>

<!-- 4. HIGH-DENSITY NOTIFICATION TABLE CARD -->
<div class="notif-table-card mb-2">
    <div class="px-3 py-1.5 bg-white border-bottom d-flex justify-content-between align-items-center" style="font-size: 0.76rem;">
        <span class="fw-bold text-dark"><i class="fas fa-list-ul me-1.5 text-primary"></i> Notification Log (<?= number_format($total_records) ?> entries)</span>
        <span class="text-muted">Page <?= $page ?> of <?= $total_pages ?></span>
    </div>
    <div class="table-responsive" style="max-height: 58vh;">
        <table class="notif-table">
            <thead>
                <tr>
                    <th style="width: 4%; text-align: center;">#</th>
                    <th style="width: 14%;">Category</th>
                    <th style="width: 38%;">Notification Details</th>
                    <th style="width: 13%;">Ref / Code</th>
                    <th style="width: 13%;">Person / User</th>
                    <th style="width: 11%;">Date & Time</th>
                    <th style="width: 7%;" class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($paged_notifications)): ?>
                    <?php foreach ($paged_notifications as $index => $notif): ?>
                    <?php 
                        $badge_cls = 'bg-info-subtle';
                        $icon_cls = 'fas fa-laptop text-info';
                        if (strpos($notif['type'], 'Product') !== false) { $badge_cls = 'bg-info-subtle'; $icon_cls = 'fas fa-laptop text-info'; }
                        elseif (strpos($notif['type'], 'Email') !== false) { $badge_cls = 'bg-purple-subtle'; $icon_cls = 'fas fa-envelope text-purple'; }
                        elseif (strpos($notif['type'], 'Stock Out') !== false) { $badge_cls = 'bg-warning-subtle'; $icon_cls = 'fas fa-box-open text-warning'; }
                        elseif (strpos($notif['type'], 'Stock In') !== false) { $badge_cls = 'bg-success-subtle'; $icon_cls = 'fas fa-box text-success'; }
                        elseif (strpos($notif['type'], 'Transfer') !== false) { $badge_cls = 'bg-primary-subtle'; $icon_cls = 'fas fa-exchange-alt text-primary'; }
                        elseif (strpos($notif['type'], 'Employee') !== false) { $badge_cls = 'bg-secondary-subtle'; $icon_cls = 'fas fa-user-tie text-secondary'; }
                    ?>
                    <tr class="<?= $notif['is_read'] ? '' : 'unread-row' ?>">
                        <td style="text-align: center; font-weight: 700; color: #94a3b8;"><?= $offset + $index + 1 ?></td>
                        <td>
                            <span class="type-badge <?= $badge_cls ?>">
                                <i class="<?= $icon_cls ?>"></i> <?= htmlspecialchars($notif['type']) ?>
                            </span>
                        </td>
                        <td>
                            <div class="fw-bold text-dark" style="font-size: 0.80rem;"><?= htmlspecialchars($notif['title']) ?></div>
                            <div class="text-muted" style="font-size: 0.74rem; line-height: 1.25;"><?= htmlspecialchars($notif['message']) ?></div>
                        </td>
                        <td><span class="ref-pill"><?= htmlspecialchars($notif['reference_no'] ?? 'N/A') ?></span></td>
                        <td>
                            <div class="person-badge">
                                <span class="person-avatar"><i class="fas fa-user"></i></span>
                                <span class="text-truncate" style="max-width: 140px;"><?= htmlspecialchars($notif['person_name'] ?? 'N/A') ?></span>
                            </div>
                        </td>
                        <td><small class="text-muted" style="font-size: 0.72rem;"><i class="far fa-clock me-1"></i><?= htmlspecialchars($notif['created_at']) ?></small></td>
                        <td class="text-end">
                            <a href="<?= htmlspecialchars(!empty($notif['target_url']) ? $notif['target_url'] : 'notification_history.php') ?>" class="btn btn-sm btn-outline-primary fw-semibold py-0 px-2 rounded-1" style="font-size: 0.72rem; height: 24px; line-height: 22px;" title="View Record">
                                View <i class="fas fa-arrow-right ms-1"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">
                            <i class="far fa-bell-slash fa-2x mb-2 text-secondary" style="opacity: 0.4;"></i>
                            <div class="fw-bold text-dark" style="font-size: 0.85rem;">No Notifications Found</div>
                            <div class="small">No notification logs match your current search or category filter.</div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 5. COMPACT PAGINATION & COUNTER -->
<div class="d-flex justify-content-between align-items-center mb-3 px-1">
    <div class="text-muted" style="font-size: 0.74rem;">
        Showing <strong><?= $total_records > 0 ? $offset + 1 : 0 ?></strong> to <strong><?= min($offset + $limit, $total_records) ?></strong> of <strong><?= number_format($total_records) ?></strong> notifications
    </div>
    <?php if ($total_pages > 1): ?>
    <nav aria-label="Notification Pagination">
      <ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>"><i class="fas fa-chevron-left"></i></a>
        </li>
        <?php 
          $start_page = max(1, $page - 2);
          $end_page = min($total_pages, $page + 2);
          if ($start_page > 1) {
              echo '<li class="page-item"><a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=1&search=' . urlencode($search_query) . '&type=' . urlencode($type_filter) . '">1</a></li>';
              if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link py-1 px-2" style="font-size: 0.74rem;">...</span></li>';
          }
          for ($i = $start_page; $i <= $end_page; $i++): 
        ?>
          <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=<?= $i ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>"><?= $i ?></a>
          </li>
        <?php 
          endfor; 
          if ($end_page < $total_pages) {
              if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link py-1 px-2" style="font-size: 0.74rem;">...</span></li>';
              echo '<li class="page-item"><a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=' . $total_pages . '&search=' . urlencode($search_query) . '&type=' . urlencode($type_filter) . '">' . $total_pages . '</a></li>';
          }
        ?>
        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
          <a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>"><i class="fas fa-chevron-right"></i></a>
        </li>
      </ul>
    </nav>
    <?php endif; ?>
</div>

</div>
</div>
</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const historyMarkAllBtn = document.getElementById('historyMarkAllBtn');
    if (historyMarkAllBtn) {
        historyMarkAllBtn.addEventListener('click', (e) => {
            e.preventDefault();
            fetch('ajax_notifications.php?action=mark_read&id=all', { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success) {
                        location.reload();
                    }
                });
        });
    }
});
</script>
</body>
</html>
