<?php
session_start();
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

// Build Dynamic SQL Query
$where_clauses = [];
$params = [];

if (!empty($type_filter)) {
    $where_clauses[] = "type = :type_filter";
    $params[':type_filter'] = $type_filter;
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
    
    /* Header Banner */
    .page-header-banner {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 14px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }
    .badge-icon-header {
        width: 28px;
        height: 28px;
        border-radius: 6px;
        background: #eff6ff;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
    }

    /* Mini KPI Metric Cards */
    .kpi-mini-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 12px;
        display: flex;
        align-items: center;
        gap: 10px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        transition: transform 0.15s ease;
    }
    .kpi-mini-card:hover { transform: translateY(-1px); }
    .kpi-mini-icon {
        width: 34px;
        height: 34px;
        border-radius: 7px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
        flex-shrink: 0;
    }
    .kpi-blue { background: #eff6ff; color: #2563eb; }
    .kpi-amber { background: #fffbeb; color: #d97706; }
    .kpi-cyan { background: #ecfeff; color: #0891b2; }
    .kpi-purple { background: #faf5ff; color: #9333ea; }
    .kpi-mini-val {
        font-size: 1.12rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.1;
    }
    .kpi-mini-lbl {
        font-size: 0.68rem;
        font-weight: 600;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    /* Combined Search & Filter Toolbar */
    .filter-toolbar-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 6px 12px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }
    .category-pill {
        padding: 3px 9px;
        border-radius: 16px;
        font-size: 0.74rem;
        font-weight: 600;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        transition: all 0.15s ease;
    }
    .category-pill:hover { background: #f1f5f9; color: #0f172a; border-color: #94a3b8; }
    .category-pill.active {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
        box-shadow: 0 2px 5px rgba(37, 99, 235, 0.22);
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

<!-- 1. COMPACT PAGE HEADER BANNER -->
<div class="page-header-banner d-flex justify-content-between align-items-center mb-2">
    <div>
        <div class="breadcrumb-nav mb-0" style="font-size: 0.72rem; color: #64748b;">
            <a href="dashboard.php" class="text-decoration-none text-muted"><i class="fas fa-home me-1"></i> Dashboard</a> / <span>Notifications</span>
        </div>
        <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: 1.05rem;">
            <span class="badge-icon-header"><i class="fas fa-bell"></i></span>
            Notification History
        </h5>
    </div>
    <div class="d-flex gap-1.5 align-items-center">
        <a href="#" id="historyMarkAllBtn" class="btn btn-sm btn-outline-success fw-semibold py-1 px-2.5" style="font-size: 0.76rem;">
            <i class="fas fa-check-double me-1"></i> Mark All as Read
        </a>
        <?php if (!empty($search_query) || !empty($type_filter)): ?>
            <a href="notification_history.php" class="btn btn-sm btn-outline-secondary py-1 px-2.5" style="font-size: 0.76rem;">
                <i class="fas fa-rotate-right me-1"></i> Reset Filters
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 2. MINI 4-KPI SUMMARY ROW -->
<div class="row g-2 mb-2">
    <div class="col-6 col-md-3">
        <div class="kpi-mini-card">
            <div class="kpi-mini-icon kpi-blue"><i class="fas fa-bell"></i></div>
            <div>
                <div class="kpi-mini-val"><?= number_format($count_all) ?></div>
                <div class="kpi-mini-lbl">Total Notifications</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-mini-card">
            <div class="kpi-mini-icon kpi-amber"><i class="fas fa-box-open"></i></div>
            <div>
                <div class="kpi-mini-val"><?= number_format($count_dispatches) ?></div>
                <div class="kpi-mini-lbl">Dispatches</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-mini-card">
            <div class="kpi-mini-icon kpi-cyan"><i class="fas fa-laptop"></i></div>
            <div>
                <div class="kpi-mini-val"><?= number_format($count_prod_reqs) ?></div>
                <div class="kpi-mini-lbl">Product Requisitions</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-mini-card">
            <div class="kpi-mini-icon kpi-purple"><i class="fas fa-envelope"></i></div>
            <div>
                <div class="kpi-mini-val"><?= number_format($count_email_reqs) ?></div>
                <div class="kpi-mini-lbl">Email Requisitions</div>
            </div>
        </div>
    </div>
</div>

<!-- 3. COMBINED SEARCH & CATEGORY FILTER TOOLBAR -->
<div class="filter-toolbar-card mb-2">
    <form method="GET" action="" class="row g-2 align-items-center">
        <div class="col-12 col-md-4 col-lg-3">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white border-end-0 text-muted ps-2.5"><i class="fas fa-magnifying-glass"></i></span>
                <input type="text" name="search" class="form-control border-start-0 ps-1" style="height: 30px; font-size: 0.78rem;" placeholder="Search title, ref, person..." value="<?= htmlspecialchars($search_query) ?>">
                <?php if (!empty($type_filter)): ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter) ?>">
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm px-2.5 fw-semibold" style="height: 30px; font-size: 0.76rem;">Search</button>
            </div>
        </div>
        <div class="col-12 col-md-8 col-lg-9 d-flex flex-wrap gap-1 justify-content-md-end align-items-center">
            <a href="notification_history.php<?= !empty($search_query) ? '?search=' . urlencode($search_query) : '' ?>" class="category-pill <?= empty($type_filter) ? 'active' : '' ?>">
                <i class="fas fa-layer-group"></i> All (<?= $count_all ?>)
            </a>
            <a href="notification_history.php?type=Stock+Out<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-pill <?= $type_filter == 'Stock Out' ? 'active' : '' ?>">
                <i class="fas fa-box-open"></i> Dispatches (<?= $count_dispatches ?>)
            </a>
            <a href="notification_history.php?type=Stock+In<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-pill <?= $type_filter == 'Stock In' ? 'active' : '' ?>">
                <i class="fas fa-box"></i> Stock In (<?= $count_stock_in ?>)
            </a>
            <a href="notification_history.php?type=Product+Requisition<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-pill <?= $type_filter == 'Product Requisition' ? 'active' : '' ?>">
                <i class="fas fa-laptop"></i> Product Reqs (<?= $count_prod_reqs ?>)
            </a>
            <a href="notification_history.php?type=Email+Requisition<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-pill <?= $type_filter == 'Email Requisition' ? 'active' : '' ?>">
                <i class="fas fa-envelope"></i> Email Reqs (<?= $count_email_reqs ?>)
            </a>
            <a href="notification_history.php?type=Transfer<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-pill <?= $type_filter == 'Transfer' ? 'active' : '' ?>">
                <i class="fas fa-exchange-alt"></i> Transfers (<?= $count_transfers ?>)
            </a>
            <a href="notification_history.php?type=Employee<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-pill <?= $type_filter == 'Employee' ? 'active' : '' ?>">
                <i class="fas fa-user-tie"></i> Employees (<?= $count_employees ?>)
            </a>
        </div>
    </form>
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
