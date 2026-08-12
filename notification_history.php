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
$page_subtitle = "Complete dynamic archive and search log of all system notifications and alerts.";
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
    body { font-family: 'Inter', system-ui, sans-serif; background-color: #f8fafc; color: #0f172a; }
    
    /* 4-KPI Metric Cards */
    .kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 20px;
        display: flex;
        align-items: center;
        gap: 16px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 16px rgba(15, 23, 42, 0.08);
    }
    .kpi-icon-box {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
        flex-shrink: 0;
    }
    .kpi-blue { background: #eff6ff; color: #2563eb; }
    .kpi-amber { background: #fffbeb; color: #d97706; }
    .kpi-cyan { background: #ecfeff; color: #0891b2; }
    .kpi-purple { background: #faf5ff; color: #9333ea; }

    /* Category Filter Pills Bar */
    .filter-pills-bar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px 20px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
        margin-bottom: 24px;
    }
    .category-btn {
        padding: 8px 16px;
        border-radius: 30px;
        font-size: 0.85rem;
        font-weight: 600;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.2s ease;
    }
    .category-btn:hover { background: #f1f5f9; color: #0f172a; border-color: #94a3b8; }
    .category-btn.active {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
    }

    /* Redesigned Notification Table */
    .notif-table-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        margin-bottom: 24px;
    }
    .notif-table { margin-bottom: 0; width: 100%; border-collapse: collapse; }
    .notif-table thead th {
        background: #f8fafc;
        color: #475569;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 14px 18px;
        border-bottom: 2px solid #e2e8f0;
    }
    .notif-table tbody td {
        padding: 16px 18px;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.88rem;
    }
    .notif-table tbody tr:hover { background: #f8fafc; }

    .type-badge {
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 0.78rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .bg-warning-subtle { background: #fffbe6 !important; color: #b45309 !important; border: 1px solid #fef08a !important; }
    .bg-info-subtle { background: #ecfeff !important; color: #0e7490 !important; border: 1px solid #a5f3fc !important; }
    .bg-purple-subtle { background: #faf5ff !important; color: #7e22ce !important; border: 1px solid #e9d5ff !important; }
    .bg-success-subtle { background: #f0fdf4 !important; color: #15803d !important; border: 1px solid #bbf7d0 !important; }
    .text-purple { color: #9333ea !important; }

    .ref-pill {
        font-family: monospace;
        font-weight: 700;
        background: #f1f5f9;
        color: #0f172a;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 0.82rem;
        border: 1px solid #e2e8f0;
    }

    .person-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #334155;
        font-weight: 500;
    }
    .person-avatar {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.7rem;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; background-color: #f8fafc; overflow-y: auto; overflow-x: hidden;">

<?php include 'header.php'; ?>

<div class="p-4">
<div class="container-fluid max-w-6xl p-0">

<!-- 4 KPI Summary Metric Row -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="kpi-card">
            <div class="kpi-icon-box kpi-blue">
                <i class="fas fa-bell"></i>
            </div>
            <div>
                <h3 class="fw-bold mb-0 text-dark"><?= $count_all ?></h3>
                <span class="text-muted small fw-semibold">Total Notifications</span>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="kpi-card">
            <div class="kpi-icon-box kpi-amber">
                <i class="fas fa-box-open"></i>
            </div>
            <div>
                <h3 class="fw-bold mb-0 text-dark"><?= $count_dispatches ?></h3>
                <span class="text-muted small fw-semibold">Pending Dispatches</span>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="kpi-card">
            <div class="kpi-icon-box kpi-cyan">
                <i class="fas fa-laptop"></i>
            </div>
            <div>
                <h3 class="fw-bold mb-0 text-dark"><?= $count_prod_reqs ?></h3>
                <span class="text-muted small fw-semibold">Product Requisitions</span>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="kpi-card">
            <div class="kpi-icon-box kpi-purple">
                <i class="fas fa-envelope"></i>
            </div>
            <div>
                <h3 class="fw-bold mb-0 text-dark"><?= $count_email_reqs ?></h3>
                <span class="text-muted small fw-semibold">Email Requisitions</span>
            </div>
        </div>
    </div>
</div>

<!-- Search & Quick Category Pills Bar -->
<div class="filter-pills-bar">
    <form method="GET" action="" class="row g-3 align-items-center">
        <div class="col-lg-5">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Search title, message, ref no, or person..." value="<?= htmlspecialchars($search_query) ?>">
                <?php if (!empty($type_filter)): ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter) ?>">
                <?php endif; ?>
                <button type="submit" class="btn btn-primary fw-bold px-4">Search</button>
            </div>
        </div>
        <div class="col-lg-7 d-flex flex-wrap gap-2 justify-content-lg-end">
            <a href="notification_history.php<?= !empty($search_query) ? '?search=' . urlencode($search_query) : '' ?>" class="category-btn <?= empty($type_filter) ? 'active' : '' ?>">
                <i class="fas fa-layer-group"></i> All (<?= $count_all ?>)
            </a>
            <a href="notification_history.php?type=Stock+Out<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-btn <?= $type_filter == 'Stock Out' ? 'active' : '' ?>">
                <i class="fas fa-box-open"></i> Dispatches (<?= $count_dispatches ?>)
            </a>
            <a href="notification_history.php?type=Product+Requisition<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-btn <?= $type_filter == 'Product Requisition' ? 'active' : '' ?>">
                <i class="fas fa-laptop"></i> Product Reqs (<?= $count_prod_reqs ?>)
            </a>
            <a href="notification_history.php?type=Email+Requisition<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-btn <?= $type_filter == 'Email Requisition' ? 'active' : '' ?>">
                <i class="fas fa-envelope"></i> Email Reqs (<?= $count_email_reqs ?>)
            </a>
            <a href="notification_history.php?type=Transfer<?= !empty($search_query) ? '&search=' . urlencode($search_query) : '' ?>" class="category-btn <?= $type_filter == 'Transfer' ? 'active' : '' ?>">
                <i class="fas fa-exchange-alt"></i> Transfers (<?= $count_transfers ?>)
            </a>
        </div>
    </form>
</div>

<!-- Notification Table Card -->
<div class="notif-table-card">
    <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
        <span class="fw-bold text-slate-700"><i class="fas fa-list-ul me-2 text-primary"></i> Notification Log (<?= $total_records ?> Entries)</span>
        <div class="d-flex gap-2">
            <a href="#" id="historyMarkAllBtn" class="btn btn-sm btn-outline-success fw-semibold"><i class="fas fa-check-double me-1"></i> Mark All as Read</a>
            <?php if (!empty($search_query) || !empty($type_filter)): ?>
                <a href="notification_history.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-sync-alt me-1"></i> Reset Filters</a>
            <?php endif; ?>
        </div>
    </div>
    <table class="notif-table">
        <thead>
            <tr>
                <th width="4%">#</th>
                <th width="16%">Category</th>
                <th width="38%">Notification Details</th>
                <th width="14%">Ref / Code</th>
                <th width="14%">Person / User</th>
                <th width="14%">Date & Time</th>
                <th width="10%" class="text-end">Action</th>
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
                ?>
                <tr class="<?= $notif['is_read'] ? '' : 'table-active' ?>">
                    <td class="fw-bold text-muted"><?= $offset + $index + 1 ?></td>
                    <td>
                        <span class="type-badge <?= $badge_cls ?>">
                            <i class="<?= $icon_cls ?>"></i> <?= htmlspecialchars($notif['type']) ?>
                        </span>
                    </td>
                    <td>
                        <div class="fw-bold text-dark mb-1"><?= htmlspecialchars($notif['title']) ?></div>
                        <div class="text-muted small"><?= htmlspecialchars($notif['message']) ?></div>
                    </td>
                    <td><span class="ref-pill"><?= htmlspecialchars($notif['reference_no'] ?? 'N/A') ?></span></td>
                    <td>
                        <div class="person-badge">
                            <span class="person-avatar"><i class="fas fa-user"></i></span>
                            <span><?= htmlspecialchars($notif['person_name'] ?? 'N/A') ?></span>
                        </div>
                    </td>
                    <td><small class="text-muted"><i class="far fa-clock me-1"></i><?= htmlspecialchars($notif['created_at']) ?></small></td>
                    <td class="text-end">
                        <a href="<?= htmlspecialchars(!empty($notif['target_url']) ? $notif['target_url'] : 'notification_history.php') ?>" class="btn btn-sm btn-outline-primary fw-semibold" title="View Document">
                            <i class="fas fa-arrow-right me-1"></i> View
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" class="text-center py-5 text-muted">
                        <i class="far fa-bell-slash fa-3x mb-3 text-secondary" style="opacity: 0.3;"></i>
                        <h6 class="fw-bold text-dark">No Notifications Found</h6>
                        <p class="small mb-0">No notification logs match your current search or category filter.</p>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Footer Results Counter & Pagination Controls -->
<?php if ($total_pages > 1): ?>
<div class="d-flex justify-content-between align-items-center mb-5">
    <div class="text-muted small">
        Showing <strong><?= $offset + 1 ?></strong> to <strong><?= min($offset + $limit, $total_records) ?></strong> of <strong><?= $total_records ?></strong> notifications
    </div>
    <nav aria-label="Notification Pagination">
      <ul class="pagination mb-0">
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>"><i class="fas fa-chevron-left"></i> Previous</a>
        </li>
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
          <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
          <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>">Next <i class="fas fa-chevron-right"></i></a>
        </li>
      </ul>
    </nav>
</div>
<?php endif; ?>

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
