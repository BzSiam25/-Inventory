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
$status_filter = in_array($_GET['status'] ?? '', ['unread', 'read'], true) ? $_GET['status'] : '';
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
        'label' => 'New Stock In',
        'short_label' => 'New Stock In',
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
if ($status_filter !== '') {
    $where_clauses[] = 'is_read = :read_status';
    $params[':read_status'] = $status_filter === 'read' ? 1 : 0;
}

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
$page = min($page, (int)$total_pages);
$offset = ($page - 1) * $limit;
$count_unread = (int)$pdo->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();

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
  <link rel="stylesheet" href="css/notification_history.css?v=20261027-8">
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-0 d-flex flex-column history-workspace" style="height: 100dvh; background-color: #f8fafc; overflow-y: auto; overflow-x: hidden;">

<?php include 'header.php'; ?>

<div class="history-page">
<div class="history-layout">
<main class="history-main">
<section class="history-panel" aria-label="Notification history">
    <div class="history-panel-heading">
        <h2><i class="fas fa-bell" aria-hidden="true"></i> List notifications</h2>
        <button type="button" id="historyMarkAllBtn" class="history-read-button"><i class="fas fa-check-double" aria-hidden="true"></i> Mark all as read</button>
    </div>
    <div class="history-controls">
        <span class="history-count"><?= number_format($total_records) ?> notifications</span>
        <form method="GET" action="notification_history.php" class="history-search">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <label class="visually-hidden" for="history-search">Search notifications</label>
            <div class="history-search-input"><i class="fas fa-search" aria-hidden="true"></i><input id="history-search" type="search" name="search" placeholder="Search notifications…" value="<?= htmlspecialchars($search_query) ?>"></div>
            <label class="visually-hidden" for="history-type">Category</label>
            <select id="history-type" name="type"><?php foreach ($category_items as $cat): ?><option value="<?= htmlspecialchars($cat['key']) ?>" <?= $type_filter === $cat['key'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['label']) ?></option><?php endforeach; ?></select>
            <button type="submit" class="history-filter-button" aria-label="Apply search and category"><i class="fas fa-arrow-right" aria-hidden="true"></i></button>
            <?php if ($search_query !== '' || $type_filter !== ''): ?><a href="notification_history.php" class="history-reset">Reset</a><?php endif; ?>
        </form>
    </div>
    <nav class="history-tabs" aria-label="Notification status">
        <?php foreach ([['', 'All', $count_all], ['unread', 'Unread', $count_unread], ['read', 'Read', $count_all - $count_unread]] as [$tab_status, $tab_label, $tab_count]):
            $tab_url = 'notification_history.php?' . http_build_query(['status' => $tab_status, 'search' => $search_query, 'type' => $type_filter]); ?>
        <a href="<?= htmlspecialchars($tab_url) ?>" class="<?= $status_filter === $tab_status ? 'active' : '' ?>" <?= $status_filter === $tab_status ? 'aria-current="page"' : '' ?>><span><?= number_format($tab_count) ?></span><?= $tab_label ?></a>
        <?php endforeach; ?>
    </nav>
    <div id="historyFeedback" class="history-feedback" role="status" hidden></div>
    <div class="history-inbox">
    <?php foreach ($paged_notifications as $notif): ?>
        <div class="history-inbox-row <?= empty($notif['is_read']) ? 'is-unread' : '' ?>">
            <span class="history-status-dot <?= empty($notif['is_read']) ? 'unread' : '' ?>" title="<?= empty($notif['is_read']) ? 'Unread' : 'Read' ?>"><span class="visually-hidden"><?= empty($notif['is_read']) ? 'Unread' : 'Read' ?></span></span>
            <details class="history-item">
                <summary><i class="far fa-file-lines history-item-icon" aria-hidden="true"></i><span class="history-summary-text"><strong><?= htmlspecialchars($notif['title']) ?></strong><span class="history-summary-message"> — <?= htmlspecialchars($notif['message']) ?></span></span><time datetime="<?= htmlspecialchars(str_replace(' ', 'T', $notif['created_at'])) ?>" title="<?= htmlspecialchars($notif['created_at']) ?>"><?= htmlspecialchars(get_relative_time($notif['created_at'])) ?></time><i class="fas fa-chevron-down history-chevron" aria-hidden="true"></i></summary>
                <div class="history-expanded"><p><?= htmlspecialchars($notif['message']) ?></p><div><span><?= htmlspecialchars($notif['type']) ?></span><?php if (!empty($notif['reference_no'])): ?><span><?= htmlspecialchars($notif['reference_no']) ?></span><?php endif; ?><?php if (!empty($notif['person_name'])): ?><span><?= htmlspecialchars($notif['person_name']) ?></span><?php endif; ?><span><?= htmlspecialchars($notif['created_at']) ?></span></div></div>
            </details>
            <a class="history-view" href="<?= htmlspecialchars($notif['target_url'] ?: 'notification_history.php') ?>" aria-label="View <?= htmlspecialchars($notif['title']) ?>" title="View record"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
        </div>
    <?php endforeach; ?>
    <?php if (!$paged_notifications): ?><div class="history-empty"><i class="far fa-bell-slash" aria-hidden="true"></i><h3>No notifications found</h3><p>Try another search or category.</p><a href="notification_history.php">Show all notifications</a></div><?php endif; ?>
    </div>
</section>
<!-- 5. COMPACT PAGINATION & COUNTER -->
<div class="history-pagination">
    <div class="text-muted" style="font-size: 0.74rem;">
        Showing <strong><?= $total_records > 0 ? $offset + 1 : 0 ?></strong> to <strong><?= min($offset + $limit, $total_records) ?></strong> of <strong><?= number_format($total_records) ?></strong> notifications
    </div>
    <?php if ($total_pages > 1): ?>
    <nav aria-label="Notification Pagination">
      <ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>&status=<?= urlencode($status_filter) ?>"><i class="fas fa-chevron-left"></i></a>
        </li>
        <?php 
          $start_page = max(1, $page - 2);
          $end_page = min($total_pages, $page + 2);
          if ($start_page > 1) {
              echo '<li class="page-item"><a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=1&search=' . urlencode($search_query) . '&type=' . urlencode($type_filter) . '&status=' . urlencode($status_filter) . '">1</a></li>';
              if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link py-1 px-2" style="font-size: 0.74rem;">...</span></li>';
          }
          for ($i = $start_page; $i <= $end_page; $i++): 
        ?>
          <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=<?= $i ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>&status=<?= urlencode($status_filter) ?>"><?= $i ?></a>
          </li>
        <?php 
          endfor; 
          if ($end_page < $total_pages) {
              if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link py-1 px-2" style="font-size: 0.74rem;">...</span></li>';
              echo '<li class="page-item"><a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=' . $total_pages . '&search=' . urlencode($search_query) . '&type=' . urlencode($type_filter) . '&status=' . urlencode($status_filter) . '">' . $total_pages . '</a></li>';
          }
        ?>
        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
          <a class="page-link py-1 px-2" style="font-size: 0.74rem;" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search_query) ?>&type=<?= urlencode($type_filter) ?>&status=<?= urlencode($status_filter) ?>"><i class="fas fa-chevron-right"></i></a>
        </li>
      </ul>
    </nav>
    <?php endif; ?>
</div>

</main>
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
            historyMarkAllBtn.disabled = true;
            fetch('ajax_notifications.php?action=mark_read&id=all', { method: 'POST' })
                .then(res => { if (!res.ok) throw new Error('Request failed'); return res.json(); })
                .then(data => {
                    if (data && data.success) {
                        location.reload();
                    } else {
                        throw new Error('Unable to update notifications');
                    }
                })
                .catch(() => {
                    const feedback = document.getElementById('historyFeedback');
                    feedback.textContent = 'Could not mark notifications as read. Please try again.';
                    feedback.hidden = false;
                    historyMarkAllBtn.disabled = false;
                });
        });
    }
});
</script>
</body>
</html>
