<?php
session_start();
header('Content-Type: application/json');
if (empty($_SESSION['logged_in'])) {
    echo json_encode(['error' => 'Unauthorized access', 'unread_count' => 0]);
    exit;
}
require_once 'config.php';
require_once 'notification_helper.php';

// Admin-Only Permission Guard
$is_admin = is_super_admin() || is_company_admin();

if (!$is_admin) {
    echo json_encode(['error' => 'Unauthorized access', 'unread_count' => 0]);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'recent';

if ($action === 'mark_read') {
    $id = $_POST['id'] ?? $_GET['id'] ?? 'all';
    mark_notification_read($pdo, $id);
    $unread_count = get_unread_notification_count($pdo);
    echo json_encode(['success' => true, 'unread_count' => $unread_count]);
    exit;
}

if ($action === 'count') {
    $unread_count = get_unread_notification_count($pdo);
    echo json_encode(['unread_count' => $unread_count, 'pending_asset_approvals' => is_super_admin() ? asset_notification_pending_approvals($pdo) : 0]);
    exit;
}

// Default: Recent Notifications + Count
$unread_count = get_unread_notification_count($pdo);
$recent_items = get_recent_notifications($pdo, 5);

$formatted_items = array_map(function($item) {
    return [
        'id' => $item['id'],
        'type' => $item['type'],
        'title' => $item['title'],
        'message' => $item['message'],
        'reference_no' => $item['reference_no'],
        'person_name' => $item['person_name'],
        'target_url' => !empty($item['target_url']) ? $item['target_url'] : 'notification_history.php',
        'is_read' => (int)$item['is_read'],
        'relative_time' => get_relative_time($item['created_at'])
    ];
}, $recent_items);

echo json_encode([
    'unread_count' => $unread_count,
    'pending_asset_approvals' => is_super_admin() ? asset_notification_pending_approvals($pdo) : 0,
    'items' => $formatted_items
]);
