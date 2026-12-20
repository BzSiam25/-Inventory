<?php
function notification_visibility_sql(PDO $pdo): string {
    if (function_exists('is_super_admin') && is_super_admin()) return '1=1';
    $base = function_exists('is_company_admin') && is_company_admin()
        ? "COALESCE(module,'') NOT IN ('Asset Approvals','Asset Draft Columns','Asset Column Requests','Column Decisions')" : '1=0';
    if (empty($_SESSION['emp_id']) || !function_exists('get_user_company')) return $base;
    require_once __DIR__ . '/asset_draft_columns_helper.php';
    require_once __DIR__ . '/asset_serial_columns_helper.php';
    $owner = $pdo->quote((string)$_SESSION['emp_id']);
    $company = $pdo->quote(get_user_company());
    if (asset_serial_columns_installed($pdo) && inventory_can_module($pdo, 'assets')) {
        $base = "($base OR (module='Column Decisions' AND EXISTS (SELECT 1 FROM asset_serial_column_requests r
            WHERE r.id=notifications.related_id AND r.requested_by=$owner AND r.company_code=$company)))";
    }
    if (!asset_draft_columns_installed($pdo)) return $base;
    return "($base OR (module='Asset Draft Columns' AND EXISTS (SELECT 1 FROM asset_draft_column_requests c
        JOIN asset_entry_drafts d ON d.id=c.draft_id WHERE c.id=notifications.related_id
        AND d.requester_id=$owner AND d.requester_super=0 AND d.company_code=$company)))";
}

function inventory_can_view_notifications(PDO $pdo): bool {
    return is_super_admin() || is_company_admin() || inventory_can_module($pdo, 'assets');
}

function asset_notification_pending_approvals(PDO $pdo): int {
    require_once __DIR__ . '/asset_assignment_approval_helper.php';
    return asset_approval_pending_count($pdo);
}

if (!function_exists('create_notification')) {
    /**
     * Central Helper to Create System Notifications
     */
    function create_notification($pdo, $type, $title, $message, $reference_no = null, $module = null, $related_id = null, $person_name = null, $target_url = null) {
        if (!$pdo) return false;
        try {
            // Prevent duplicate insertions for identical recent events (within 5 seconds)
            $check_stmt = $pdo->prepare("SELECT id FROM notifications WHERE type = ? AND reference_no = ? AND title = ? AND created_at >= NOW() - INTERVAL 5 SECOND LIMIT 1");
            $check_stmt->execute([$type, $reference_no, $title]);
            if ($check_stmt->fetch()) {
                return false; // Skip duplicate
            }

            $stmt = $pdo->prepare("INSERT INTO notifications (type, title, message, reference_no, module, related_id, person_name, target_url, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())");
            return $stmt->execute([
                $type,
                $title,
                $message,
                $reference_no,
                $module,
                $related_id,
                $person_name,
                $target_url
            ]);
        } catch (Exception $e) {
            error_log("Failed to create notification: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('get_unread_notification_count')) {
    /**
     * Get count of unread notifications
     */
    function get_unread_notification_count($pdo) {
        if (!$pdo) return 0;
        try {
            $stmt = $pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0 AND " . notification_visibility_sql($pdo));
            return (int)$stmt->fetchColumn();
        } catch (Exception $e) {
            return 0;
        }
    }
}

if (!function_exists('get_recent_notifications')) {
    /**
     * Get recent notifications list
     */
    function get_recent_notifications($pdo, $limit = 5) {
        if (!$pdo) return [];
        try {
            $stmt = $pdo->prepare("SELECT * FROM notifications WHERE " . notification_visibility_sql($pdo) . " ORDER BY id DESC LIMIT :limit");
            $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return [];
        }
    }
}

if (!function_exists('mark_notification_read')) {
    /**
     * Mark single notification or all notifications as read
     */
    function mark_notification_read($pdo, $id_or_all = 'all') {
        if (!$pdo) return false;
        try {
            if ($id_or_all === 'all') {
                return $pdo->exec("UPDATE notifications SET is_read = 1 WHERE is_read = 0 AND " . notification_visibility_sql($pdo));
            } else {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND " . notification_visibility_sql($pdo));
                return $stmt->execute([(int)$id_or_all]);
            }
        } catch (Exception $e) {
            return false;
        }
    }
}

if (!function_exists('get_relative_time')) {
    /**
     * Format timestamp into human-readable relative time string
     */
    function get_relative_time($datetime_str) {
        if (empty($datetime_str)) return 'Just now';
        $timestamp = strtotime($datetime_str);
        if (!$timestamp) return $datetime_str;

        $diff = time() - $timestamp;
        if ($diff < 60) {
            return 'Just now';
        } elseif ($diff < 3600) {
            $mins = floor($diff / 60);
            return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 172800) {
            return 'Yesterday';
        } else {
            $days = floor($diff / 86400);
            if ($days < 30) {
                return $days . ' days ago';
            } else {
                return date('Y-m-d', $timestamp);
            }
        }
    }
}
