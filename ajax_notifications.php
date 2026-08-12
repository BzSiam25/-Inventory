<?php
session_start();
header('Content-Type: application/json');

// Admin-Only Permission Guard
$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');

if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in'] || !$is_admin) {
    echo json_encode(['error' => 'Unauthorized access', 'unread_count' => 0]);
    exit;
}

require_once 'config.php';
require_once 'notification_helper.php';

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
    echo json_encode(['unread_count' => $unread_count]);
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
    'items' => $formatted_items
]);
