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
/** Initials for the avatar (person name, else nothing). */
function nh_initials(?string $name): string {
    $parts = preg_split('/\s+/', trim(preg_replace('/^(md\.?|mr\.?|mrs\.?|ms\.?)\s+/i', '', (string)$name)));
    $parts = array_values(array_filter($parts, fn($p) => $p !== '' && preg_match('/^\p{L}/u', $p)));
    if (!$parts) return '';
    $first = mb_substr($parts[0], 0, 1);
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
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
  <link rel="stylesheet" href="css/notification_history.css?v=20261123-4">
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-0 d-flex flex-column history-workspace" style="height: 100dvh; overflow-y: auto; overflow-x: hidden;">

<?php include 'header.php'; ?>

<div class="nh-page">
<?php $current_cat = $category_items[0]; foreach ($category_items as $c) if ($c['key'] === $type_filter) $current_cat = $c;
$view_title = $status_filter === 'unread' ? 'Unread' : ($status_filter === 'read' ? 'Read' : ($type_filter !== '' ? $current_cat['label'] : 'All notifications'));
if ($status_filter !== '' && $type_filter !== '') $view_title .= ' · ' . $current_cat['label']; ?>
  <div class="nh-shell">
    <aside class="nh-nav" aria-label="Notification filters">
      <p class="nh-nav-title">Inbox</p>
      <?php foreach ([['', 'All', 'fas fa-inbox', $count_all], ['unread', 'Unread', 'far fa-envelope', $count_unread], ['read', 'Read', 'far fa-envelope-open', $count_all - $count_unread]] as [$st, $label, $icon, $n]): $on = $status_filter === $st; ?>
        <a href="<?= htmlspecialchars(nh_url(['status' => $st, 'page' => null])) ?>" class="nh-nav-item <?= $on ? 'active' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>><i class="<?= $icon ?>" aria-hidden="true"></i><span><?= $label ?></span><?php if ($n): ?><em<?= $st === 'unread' ? ' id="nhUnreadCount" class="nh-unread-badge"' : '' ?>><?= number_format($n) ?></em><?php endif; ?></a>
      <?php endforeach; ?>
      <p class="nh-nav-title">Categories</p>
      <?php foreach ($category_items as $cat): if ($cat['key'] === '') continue; $on = $type_filter === $cat['key']; ?>
        <a href="<?= htmlspecialchars(nh_url(['type' => $on ? '' : $cat['key'], 'page' => null])) ?>" class="nh-nav-item tone-<?= $cat['tone'] ?> <?= $on ? 'active' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>><span class="nh-nav-dot" aria-hidden="true"></span><span><?= htmlspecialchars($cat['label']) ?></span><?php if ($cat['count']): ?><em><?= number_format($cat['count']) ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    </aside>

    <section class="nh-main" aria-label="Notifications">
      <header class="nh-head">
        <div>
          <h2><?= htmlspecialchars($view_title) ?></h2>
          <p><?= number_format($total_records) ?> notification<?= $total_records === 1 ? '' : 's' ?><?= $search_query !== '' ? ' matching “' . htmlspecialchars($search_query) . '”' : '' ?></p>
        </div>
        <div class="nh-head-actions">
          <form method="GET" action="notification_history.php" class="nh-search" role="search">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter) ?>">
            <label class="visually-hidden" for="history-search">Search notifications</label>
            <i class="fas fa-search" aria-hidden="true"></i>
            <input id="history-search" type="search" name="search" placeholder="Search" value="<?= htmlspecialchars($search_query) ?>">
          </form>
          <button type="button" id="historyMarkAllBtn" class="nh-markall" <?= $count_unread ? '' : 'disabled' ?>><i class="fas fa-check-double" aria-hidden="true"></i> Mark all as read</button>
        </div>
      </header>
      <label class="visually-hidden" for="nhMobileFilter">Filter</label>
      <select id="nhMobileFilter" class="nh-mobile-filter" onchange="location.href=this.value">
        <optgroup label="Inbox"><?php foreach ([['', 'All'], ['unread', 'Unread (' . number_format($count_unread) . ')'], ['read', 'Read']] as [$st, $label]): ?><option value="<?= htmlspecialchars(nh_url(['status' => $st, 'type' => '', 'page' => null])) ?>" <?= $status_filter === $st && $type_filter === '' ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></optgroup>
        <optgroup label="Categories"><?php foreach ($category_items as $cat): if ($cat['key'] === '') continue; ?><option value="<?= htmlspecialchars(nh_url(['type' => $cat['key'], 'page' => null])) ?>" <?= $type_filter === $cat['key'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['label']) ?> (<?= number_format($cat['count']) ?>)</option><?php endforeach; ?></optgroup>
      </select>
      <div id="historyFeedback" class="nh-feedback" role="status" hidden></div>

      <ul class="nh-list">
      <?php $current_day = null; foreach ($paged_notifications as $notif):
          $cat = nh_category((string)$notif['type'], $category_items);
          $day = nh_day_label($notif['created_at']);
          $unread = empty($notif['is_read']);
          $initials = nh_initials($notif['person_name'] ?? '');
          $href = $notif['target_url'] ?: '';
          if ($day !== $current_day): $current_day = $day; ?>
        <li class="nh-day"><?= htmlspecialchars($day) ?></li>
      <?php endif; ?>
        <li class="nh-row tone-<?= $cat['tone'] ?> <?= $unread ? 'is-unread' : '' ?>" data-id="<?= (int)$notif['id'] ?>" <?= $href ? 'data-href="' . htmlspecialchars($href) . '"' : '' ?>>
          <span class="nh-avatar" aria-hidden="true"><?= $initials !== '' ? htmlspecialchars($initials) : '<i class="' . $cat['icon'] . '"></i>' ?><?php if ($initials !== ''): ?><span class="nh-avatar-badge"><i class="<?= $cat['icon'] ?>"></i></span><?php endif; ?></span>
          <div class="nh-content">
            <p class="nh-text"><?php if (!empty($notif['person_name'])): ?><strong><?= htmlspecialchars($notif['person_name']) ?></strong> · <?php endif; ?><?php if ($href): ?><a href="<?= htmlspecialchars($href) ?>" class="nh-title" data-open="<?= (int)$notif['id'] ?>"><?= htmlspecialchars($notif['title']) ?></a><?php else: ?><span class="nh-title"><?= htmlspecialchars($notif['title']) ?></span><?php endif; ?></p>
            <p class="nh-message"><?= htmlspecialchars($notif['message']) ?></p>
            <p class="nh-sub"><time datetime="<?= htmlspecialchars(str_replace(' ', 'T', (string)$notif['created_at'])) ?>" title="<?= htmlspecialchars(date('j M Y, g:i A', strtotime((string)$notif['created_at']) ?: time())) ?>"><?= htmlspecialchars(get_relative_time($notif['created_at'])) ?></time><span><?= htmlspecialchars($cat['key'] !== '' ? $cat['short_label'] : $notif['type']) ?></span><?php if (!empty($notif['reference_no'])): ?><span><?= htmlspecialchars($notif['reference_no']) ?></span><?php endif; ?></p>
          </div>
          <div class="nh-row-end">
            <span class="nh-hover-actions">
              <?php if ($unread): ?><button type="button" class="nh-icon-btn nh-mark" data-mark="<?= (int)$notif['id'] ?>" title="Mark as read" aria-label="Mark as read"><i class="fas fa-check" aria-hidden="true"></i></button><?php endif; ?>
            </span>
            <?php if ($unread): ?><span class="nh-dot" title="Unread"><span class="visually-hidden">Unread</span></span><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
      </ul>
      <?php if (!$paged_notifications): ?>
        <div class="nh-empty">
          <span class="nh-empty-icon"><i class="far fa-bell" aria-hidden="true"></i></span>
          <h3><?= $status_filter === 'unread' && $search_query === '' && $type_filter === '' ? 'You’re all caught up' : 'No notifications here' ?></h3>
          <p><?= $status_filter === 'unread' && $search_query === '' && $type_filter === '' ? 'New activity will show up here.' : 'Try another filter or search.' ?></p>
        </div>
      <?php endif; ?>

      <?php if ($total_pages > 1): ?>
      <footer class="nh-footer">
        <span><?= $offset + 1 ?>–<?= min($offset + $limit, $total_records) ?> of <?= number_format($total_records) ?></span>
        <nav class="nh-pages" aria-label="Pages">
          <a class="<?= $page <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars(nh_url(['page' => max(1, $page - 1)])) ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> Newer</a>
          <a class="<?= $page >= $total_pages ? 'disabled' : '' ?>" href="<?= htmlspecialchars(nh_url(['page' => min($total_pages, $page + 1)])) ?>">Older <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
        </nav>
      </footer>
      <?php endif; ?>
    </section>
  </div>
</div>

</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/notification_history.js?v=20261123-3"></script>
</body>
</html>
