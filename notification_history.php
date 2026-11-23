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

// Category filters (colours follow the site's navy/blue palette with soft accents).
$category_items = [
    ['key' => '',                    'label' => 'All notifications',    'short_label' => 'All',          'count' => $count_all,        'icon' => 'fas fa-layer-group',   'tone' => 'navy'],
    ['key' => 'Stock In',            'label' => 'New Stock In',         'short_label' => 'New Stock In', 'count' => $count_stock_in,   'icon' => 'fas fa-box-archive',   'tone' => 'green'],
    ['key' => 'Product Requisition', 'label' => 'Product Requisitions', 'short_label' => 'Product Reqs', 'count' => $count_prod_reqs,  'icon' => 'fas fa-laptop',        'tone' => 'blue'],
    ['key' => 'Email Requisition',   'label' => 'Email Requisitions',   'short_label' => 'Email Reqs',   'count' => $count_email_reqs, 'icon' => 'fas fa-envelope',      'tone' => 'violet'],
    ['key' => 'Transfer',            'label' => 'Asset Transfers',      'short_label' => 'Transfers',    'count' => $count_transfers,  'icon' => 'fas fa-right-left',    'tone' => 'indigo'],
    ['key' => 'Stock Out',           'label' => 'Dispatches',           'short_label' => 'Dispatches',   'count' => $count_dispatches, 'icon' => 'fas fa-truck-ramp-box','tone' => 'amber'],
    ['key' => 'Employee',            'label' => 'Employees',            'short_label' => 'Employees',    'count' => $count_employees,  'icon' => 'fas fa-user-tie',      'tone' => 'rose'],
];
$count_today = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE created_at >= CURDATE()")->fetchColumn();
$count_week = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE created_at >= CURDATE() - INTERVAL 6 DAY")->fetchColumn();

/** Category entry for a notification type (falls back to a neutral style). */
function nh_category(string $type, array $items): array {
    $t = strtolower($type);
    if (str_contains($t, 'stock out') || str_contains($t, 'dispatch')) return $items[5];
    foreach ($items as $i => $item) if ($i > 0 && $item['key'] !== 'Stock Out' && str_contains($t, strtolower($item['key']))) return $item;
    return ['key' => '', 'label' => $type, 'short_label' => $type, 'icon' => 'fas fa-bell', 'tone' => 'slate'];
}
/** "Today", "Yesterday" or a readable date for grouping. */
function nh_day_label(?string $datetime): string {
    $ts = $datetime ? strtotime($datetime) : false;
    if (!$ts) return 'Earlier';
    $day = date('Y-m-d', $ts);
    if ($day === date('Y-m-d')) return 'Today';
    if ($day === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday';
    return date('l, j M Y', $ts);
}
function nh_url(array $overrides): string {
    global $search_query, $type_filter, $status_filter;
    $q = array_merge(['status' => $status_filter, 'type' => $type_filter, 'search' => $search_query], $overrides);
    return 'notification_history.php?' . http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== null && $v !== 1));
}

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
$sql = "SELECT * FROM notifications" . $where_sql . " ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset";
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
  <link rel="stylesheet" href="css/notification_history.css?v=20261123-2">
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-0 d-flex flex-column history-workspace" style="height: 100dvh; overflow-y: auto; overflow-x: hidden;">

<?php include 'header.php'; ?>

<div class="nh-page">
  <section class="nh-hero" aria-label="Notification summary">
    <div class="nh-hero-text">
      <p class="nh-eyebrow">ACTIVITY CENTRE</p>
      <h2>Stay on top of every change</h2>
      <p>Stock, requisitions, transfers and employee updates in one place.</p>
    </div>
    <dl class="nh-stats">
      <div><dt>Unread</dt><dd id="nhUnreadCount"><?= number_format($count_unread) ?></dd></div>
      <div><dt>Today</dt><dd><?= number_format($count_today) ?></dd></div>
      <div><dt>Last 7 days</dt><dd><?= number_format($count_week) ?></dd></div>
      <div><dt>All time</dt><dd><?= number_format($count_all) ?></dd></div>
    </dl>
    <button type="button" id="historyMarkAllBtn" class="nh-markall" <?= $count_unread ? '' : 'disabled' ?>><i class="fas fa-check-double" aria-hidden="true"></i> Mark all as read</button>
  </section>

  <nav class="nh-categories" aria-label="Notification categories">
    <?php foreach ($category_items as $cat): $active = $type_filter === $cat['key']; ?>
      <a href="<?= htmlspecialchars(nh_url(['type' => $cat['key'], 'page' => null])) ?>" class="nh-chip tone-<?= $cat['tone'] ?> <?= $active ? 'active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
        <span class="nh-chip-icon"><i class="<?= $cat['icon'] ?>" aria-hidden="true"></i></span>
        <span class="nh-chip-label"><?= htmlspecialchars($cat['short_label']) ?></span>
        <span class="nh-chip-count"><?= number_format($cat['count']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <section class="nh-panel" aria-label="Notification list">
    <div class="nh-toolbar">
      <div class="nh-tabs" role="group" aria-label="Read status">
        <?php foreach ([['', 'All', $count_all], ['unread', 'Unread', $count_unread], ['read', 'Read', $count_all - $count_unread]] as [$tab_status, $tab_label, $tab_count]): $on = $status_filter === $tab_status; ?>
          <a href="<?= htmlspecialchars(nh_url(['status' => $tab_status, 'page' => null])) ?>" class="<?= $on ? 'active' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>><?= $tab_label ?> <span><?= number_format($tab_count) ?></span></a>
        <?php endforeach; ?>
      </div>
      <form method="GET" action="notification_history.php" class="nh-search" role="search">
        <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
        <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter) ?>">
        <label class="visually-hidden" for="history-search">Search notifications</label>
        <i class="fas fa-search" aria-hidden="true"></i>
        <input id="history-search" type="search" name="search" placeholder="Search title, message, reference or person" value="<?= htmlspecialchars($search_query) ?>">
        <?php if ($search_query !== '' || $type_filter !== '' || $status_filter !== ''): ?><a href="notification_history.php" class="nh-reset">Clear filters</a><?php endif; ?>
      </form>
    </div>
    <div id="historyFeedback" class="nh-feedback" role="status" hidden></div>

    <div class="nh-list">
    <?php $current_day = null; foreach ($paged_notifications as $notif):
        $cat = nh_category((string)$notif['type'], $category_items);
        $day = nh_day_label($notif['created_at']);
        $unread = empty($notif['is_read']);
        if ($day !== $current_day): $current_day = $day; ?>
        <h3 class="nh-day"><span><?= htmlspecialchars($day) ?></span></h3>
    <?php endif; ?>
      <article class="nh-item tone-<?= $cat['tone'] ?> <?= $unread ? 'is-unread' : '' ?>" data-id="<?= (int)$notif['id'] ?>">
        <span class="nh-item-icon" aria-hidden="true"><i class="<?= $cat['icon'] ?>"></i></span>
        <div class="nh-item-body">
          <div class="nh-item-head">
            <h4><?php if ($unread): ?><span class="nh-unread-dot" title="Unread"><span class="visually-hidden">Unread: </span></span><?php endif; ?><?= htmlspecialchars($notif['title']) ?></h4>
            <time datetime="<?= htmlspecialchars(str_replace(' ', 'T', (string)$notif['created_at'])) ?>" title="<?= htmlspecialchars((string)$notif['created_at']) ?>"><?= htmlspecialchars(get_relative_time($notif['created_at'])) ?></time>
          </div>
          <p class="nh-item-message"><?= htmlspecialchars($notif['message']) ?></p>
          <div class="nh-meta">
            <span class="nh-tag"><?= htmlspecialchars($cat['key'] !== '' ? $cat['short_label'] : $notif['type']) ?></span>
            <?php if (!empty($notif['reference_no'])): ?><span><i class="fas fa-hashtag" aria-hidden="true"></i><?= htmlspecialchars($notif['reference_no']) ?></span><?php endif; ?>
            <?php if (!empty($notif['person_name'])): ?><span><i class="far fa-user" aria-hidden="true"></i><?= htmlspecialchars($notif['person_name']) ?></span><?php endif; ?>
            <span><i class="far fa-clock" aria-hidden="true"></i><?= htmlspecialchars(date('j M Y, g:i A', strtotime((string)$notif['created_at']) ?: time())) ?></span>
          </div>
        </div>
        <div class="nh-actions">
          <?php if ($unread): ?><button type="button" class="nh-action nh-mark" data-mark="<?= (int)$notif['id'] ?>" title="Mark as read"><i class="fas fa-check" aria-hidden="true"></i><span>Mark read</span></button><?php endif; ?>
          <?php if (!empty($notif['target_url'])): ?><a class="nh-action nh-open" href="<?= htmlspecialchars($notif['target_url']) ?>" data-open="<?= (int)$notif['id'] ?>"><span>Open</span><i class="fas fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if (!$paged_notifications): ?>
      <div class="nh-empty">
        <span class="nh-empty-icon"><i class="far fa-bell-slash" aria-hidden="true"></i></span>
        <h3><?= $status_filter === 'unread' && $search_query === '' && $type_filter === '' ? 'You are all caught up' : 'No notifications found' ?></h3>
        <p><?= $status_filter === 'unread' && $search_query === '' && $type_filter === '' ? 'There are no unread notifications.' : 'Try another search, category or status.' ?></p>
        <?php if ($search_query !== '' || $type_filter !== '' || $status_filter !== ''): ?><a href="notification_history.php">Show all notifications</a><?php endif; ?>
      </div>
    <?php endif; ?>
    </div>

    <footer class="nh-footer">
      <span>Showing <strong><?= $total_records > 0 ? $offset + 1 : 0 ?>–<?= min($offset + $limit, $total_records) ?></strong> of <strong><?= number_format($total_records) ?></strong></span>
      <?php if ($total_pages > 1): ?>
      <nav class="nh-pages" aria-label="Pages">
        <a class="<?= $page <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars(nh_url(['page' => max(1, $page - 1)])) ?>" aria-label="Previous page"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
        <?php $start_page = max(1, $page - 2); $end_page = min($total_pages, $page + 2);
        if ($start_page > 1): ?><a href="<?= htmlspecialchars(nh_url(['page' => 1])) ?>">1</a><?php if ($start_page > 2): ?><span>…</span><?php endif; endif;
        for ($i = $start_page; $i <= $end_page; $i++): ?><a href="<?= htmlspecialchars(nh_url(['page' => $i])) ?>" class="<?= $i == $page ? 'active' : '' ?>" <?= $i == $page ? 'aria-current="page"' : '' ?>><?= $i ?></a><?php endfor;
        if ($end_page < $total_pages): if ($end_page < $total_pages - 1): ?><span>…</span><?php endif; ?><a href="<?= htmlspecialchars(nh_url(['page' => $total_pages])) ?>"><?= $total_pages ?></a><?php endif; ?>
        <a class="<?= $page >= $total_pages ? 'disabled' : '' ?>" href="<?= htmlspecialchars(nh_url(['page' => min($total_pages, $page + 1)])) ?>" aria-label="Next page"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
      </nav>
      <?php endif; ?>
    </footer>
  </section>
</div>

</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/notification_history.js?v=20261123-1"></script>
</body>
</html>
