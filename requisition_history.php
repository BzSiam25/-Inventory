<?php
// requisition_history.php
// Clean, Compact, Human-Centric Enterprise Requisition Ledger with Tab Filtering & Server-Side Pagination
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header("Location: login.php");
    exit;
}
require_once __DIR__ . '/config.php';

// --------------------------------------------------------------------
// 0. HANDLE REQUISITION DELETION
// --------------------------------------------------------------------
if (isset($_GET['delete_all']) && $_GET['delete_all'] === '1') {
    if (!is_super_admin()) {
        $_SESSION['flash_error'] = "Permission denied: Only Super Admin can delete all requisition history.";
        header("Location: requisition_history.php");
        exit;
    }
    try {
        $pdo->beginTransaction();

        // 1. Delete child items
        $pdo->exec("DELETE FROM requisition_items");
        $pdo->exec("DELETE FROM email_requisition_items");

        // 2. Delete child beneficiaries
        $pdo->exec("DELETE FROM requisition_beneficiaries");
        $pdo->exec("DELETE FROM email_requisition_beneficiaries");

        // 3. Delete parent requisition records
        $pdo->exec("DELETE FROM product_requisition");
        $pdo->exec("DELETE FROM email_requisition");

        // 4. Delete associated requisition notifications
        $pdo->exec("DELETE FROM notifications WHERE type LIKE '%Requisition%' OR module = 'Requisition' OR reference_no LIKE 'REQ%'");

        $pdo->commit();
        $_SESSION['flash_success'] = "All requisition history (both Product &amp; Email requisitions) has been permanently deleted.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_error'] = "Failed to delete all requisitions: " . $e->getMessage();
    }

    header("Location: requisition_history.php");
    exit;
}

if (isset($_GET['delete_req_id'])) {
    $del_id = trim($_GET['delete_req_id']);
    $del_type = isset($_GET['req_type']) ? trim($_GET['req_type']) : '';

    if (!empty($del_id)) {
        try {
            $pdo->beginTransaction();

            if ($del_type === 'email') {
                $is_email_req = true;
            } elseif ($del_type === 'product') {
                $is_email_req = false;
            } else {
                $stmt_chk = $pdo->prepare("SELECT 1 FROM email_requisition WHERE requisition_id = ? LIMIT 1");
                $stmt_chk->execute([$del_id]);
                $is_email_req = (bool)$stmt_chk->fetchColumn();
            }

            if ($is_email_req) {
                // 1. Delete child items if any
                $pdo->prepare("DELETE FROM email_requisition_items WHERE requisition_id = ?")->execute([$del_id]);
                // 2. Delete child beneficiaries
                $pdo->prepare("DELETE FROM email_requisition_beneficiaries WHERE requisition_id = ?")->execute([$del_id]);
                // 3. Delete parent email requisition
                $pdo->prepare("DELETE FROM email_requisition WHERE requisition_id = ?")->execute([$del_id]);
            } else {
                // 1. Delete child items
                $pdo->prepare("DELETE FROM requisition_items WHERE requisition_id = ?")->execute([$del_id]);
                // 2. Delete child beneficiaries
                $pdo->prepare("DELETE FROM requisition_beneficiaries WHERE requisition_id = ?")->execute([$del_id]);
                // 3. Delete parent product requisition
                $pdo->prepare("DELETE FROM product_requisition WHERE requisition_id = ?")->execute([$del_id]);
            }

            // 4. Delete associated notifications
            $pdo->prepare("DELETE FROM notifications WHERE reference_no = ?")->execute([$del_id]);

            $pdo->commit();
            $_SESSION['flash_success'] = "Requisition <strong>" . htmlspecialchars($del_id) . "</strong> has been permanently deleted.";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_error'] = "Failed to delete requisition: " . $e->getMessage();
        }
    }

    // Preserve filter and pagination parameters
    $redirect_params = $_GET;
    unset($redirect_params['delete_req_id'], $redirect_params['req_type']);
    $redirect_url = 'requisition_history.php' . (!empty($redirect_params) ? '?' . http_build_query($redirect_params) : '');
    header("Location: " . $redirect_url);
    exit;
}

$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// --------------------------------------------------------------------
// 1. INPUT PARAMETERS & SANITIZATION
// --------------------------------------------------------------------
$search_id   = isset($_GET['search_id']) ? trim($_GET['search_id']) : '';
$selected_cat = isset($_GET['category']) ? trim($_GET['category']) : 'all';
$page         = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page     = isset($_GET['per_page']) ? max(5, min(100, (int)$_GET['per_page'])) : 10;
$filter_q     = isset($_GET['q']) ? trim($_GET['q']) : '';

// --------------------------------------------------------------------
// 2. CATEGORY CLASSIFICATION HELPER
// --------------------------------------------------------------------
function classify_requisition_category($items, $req_type = '', $is_email = false) {
    if ($is_email) {
        return [
            'key' => 'email',
            'name' => 'Email Requisition',
            'short_name' => 'Email',
            'icon' => 'fas fa-envelope',
            'color' => '#7c3aed',
            'badge_class' => 'badge-cat-email'
        ];
    }
    
    $item_names = [];
    $specs = [];
    if (is_array($items)) {
        foreach ($items as $it) {
            if (!empty($it['item_name'])) $item_names[] = $it['item_name'];
            if (!empty($it['specification'])) $specs[] = $it['specification'];
        }
    }
    $text = strtolower(trim((string)$req_type) . ' ' . implode(' ', $item_names) . ' ' . implode(' ', $specs));

    if (preg_match('/\b(laptop|notebook|macbook|thinkpad|elitebook|probook)\b/i', $text)) {
        return [
            'key' => 'laptop',
            'name' => 'Laptop / Notebook',
            'short_name' => 'Laptop',
            'icon' => 'fas fa-laptop',
            'color' => '#2563eb',
            'badge_class' => 'badge-cat-laptop'
        ];
    }
    if (preg_match('/\b(desktop|desktop-pc|desktop_pc|workstation|all-in-one|optiplex|tower|cpu)\b/i', $text)) {
        return [
            'key' => 'desktop',
            'name' => 'Desktop PC',
            'short_name' => 'Desktop',
            'icon' => 'fas fa-desktop',
            'color' => '#16a34a',
            'badge_class' => 'badge-cat-desktop'
        ];
    }
    if (preg_match('/\b(printer|scanner|photocopier|copier|toner|cartridge|plotter)\b/i', $text)) {
        return [
            'key' => 'printer_scanner',
            'name' => 'Printer & Scanner',
            'short_name' => 'Printer/Scanner',
            'icon' => 'fas fa-print',
            'color' => '#d97706',
            'badge_class' => 'badge-cat-printer'
        ];
    }
    if (preg_match('/\b(server|storage|nas|san|rack)\b/i', $text)) {
        return [
            'key' => 'server',
            'name' => 'Server & Storage',
            'short_name' => 'Server',
            'icon' => 'fas fa-server',
            'color' => '#9333ea',
            'badge_class' => 'badge-cat-server'
        ];
    }
    if (preg_match('/\b(switch|router|access point|ap|firewall|wifi|pabx|ip phone|telephone|phone|cctv|camera|dvr|nvr)\b/i', $text)) {
        return [
            'key' => 'network',
            'name' => 'Network & Security',
            'short_name' => 'Network',
            'icon' => 'fas fa-network-wired',
            'color' => '#0284c7',
            'badge_class' => 'badge-cat-network'
        ];
    }
    if (preg_match('/\b(ram|ssd|hdd|hard disk|m\.2|nvme|memory|mouse|keyboard|monitor|display|ups|cable|adapter|headphone|accessories)\b/i', $text)) {
        return [
            'key' => 'accessories',
            'name' => 'Peripherals & Accessories',
            'short_name' => 'Accessories',
            'icon' => 'fas fa-tools',
            'color' => '#475569',
            'badge_class' => 'badge-cat-accessories'
        ];
    }
    
    return [
        'key' => 'others',
        'name' => 'General Hardware',
        'short_name' => 'General HW',
        'icon' => 'fas fa-box',
        'color' => '#64748b',
        'badge_class' => 'badge-cat-others'
    ];
}

// --------------------------------------------------------------------
// 3. MASTER DATA EXTRACTION & RELATIONAL EAGER-LOADING
// --------------------------------------------------------------------
$is_search_mode = !empty($search_id);
$beneficiary_profile = null;

// Beneficiary Profile Lookup when in Search Mode
if ($is_search_mode) {
    try {
        $stmt_emp = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ? LIMIT 1");
        $stmt_emp->execute([$search_id]);
        $beneficiary_profile = $stmt_emp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// Preload child table items for optimal performance
$all_items_by_req = [];
try {
    $stmt_items = $pdo->query("SELECT * FROM requisition_items ORDER BY id ASC");
    while ($it = $stmt_items->fetch(PDO::FETCH_ASSOC)) {
        $all_items_by_req[$it['requisition_id']][] = $it;
    }
} catch (Exception $e) {}

$all_beneficiaries_by_req = [];
try {
    $stmt_rb = $pdo->query("SELECT * FROM requisition_beneficiaries ORDER BY id ASC");
    while ($rb = $stmt_rb->fetch(PDO::FETCH_ASSOC)) {
        $all_beneficiaries_by_req[$rb['requisition_id']][] = $rb;
    }
} catch (Exception $e) {}

$all_email_beneficiaries_by_req = [];
try {
    $stmt_erb = $pdo->query("SELECT * FROM email_requisition_beneficiaries ORDER BY id ASC");
    while ($erb = $stmt_erb->fetch(PDO::FETCH_ASSOC)) {
        $all_email_beneficiaries_by_req[$erb['requisition_id']][] = $erb;
    }
} catch (Exception $e) {}

// Fetch Product Requisitions
$product_raw_records = [];
try {
    if ($is_search_mode) {
        $sql_p = "SELECT pr.*, 
                  (SELECT GROUP_CONCAT(CONCAT(ri.item_name, ' (Qty: ', ri.quantity, IF(ri.specification != '' AND ri.specification IS NOT NULL, CONCAT(', ', ri.specification), ''), ')') SEPARATOR '\n') 
                   FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) as items_summary
                  FROM product_requisition pr 
                  WHERE EXISTS (
                     SELECT 1 FROM requisition_beneficiaries rb 
                     WHERE rb.requisition_id = pr.requisition_id AND rb.beneficiary_emp_id = :id
                  ) 
                  OR pr.beneficiary_emp_id = :id 
                  OR (COALESCE(pr.beneficiary_emp_id, '') = '' AND pr.emp_id = :id)
                  ORDER BY pr.id DESC";
        $stmt_p = $pdo->prepare($sql_p);
        $stmt_p->execute([':id' => $search_id]);
        $product_raw_records = $stmt_p->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $sql_p = "SELECT pr.*, 
                  (SELECT GROUP_CONCAT(CONCAT(ri.item_name, ' (Qty: ', ri.quantity, IF(ri.specification != '' AND ri.specification IS NOT NULL, CONCAT(', ', ri.specification), ''), ')') SEPARATOR '\n') 
                   FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) as items_summary
                  FROM product_requisition pr 
                  ORDER BY pr.id DESC";
        $product_raw_records = $pdo->query($sql_p)->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// Fetch Email Requisitions
$email_raw_records = [];
try {
    if ($is_search_mode) {
        $sql_e = "SELECT er.* FROM email_requisition er 
                  WHERE EXISTS (
                     SELECT 1 FROM email_requisition_beneficiaries erb 
                     WHERE erb.requisition_id = er.requisition_id AND erb.beneficiary_emp_id = :id
                  ) 
                  OR er.beneficiary_emp_id = :id 
                  OR (COALESCE(er.beneficiary_emp_id, '') = '' AND er.emp_id = :id)
                  ORDER BY er.id DESC";
        $stmt_e = $pdo->prepare($sql_e);
        $stmt_e->execute([':id' => $search_id]);
        $email_raw_records = $stmt_e->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $sql_e = "SELECT er.* FROM email_requisition er ORDER BY er.id DESC";
        $email_raw_records = $pdo->query($sql_e)->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// --------------------------------------------------------------------
// 4. UNIFY & NORMALIZE ALL REQUISITION RECORDS
// --------------------------------------------------------------------
$all_requisitions = [];
$distinct_beneficiary_ids = [];

// Process Product Requisitions
foreach ($product_raw_records as $p) {
    $req_id = $p['requisition_id'];
    $items = $all_items_by_req[$req_id] ?? [];
    $b_rows = $all_beneficiaries_by_req[$req_id] ?? [];

    $b_summary = [];
    if (!empty($b_rows)) {
        foreach ($b_rows as $b_item) {
            $b_summary[] = [
                'name' => $b_item['beneficiary_name'],
                'emp_id' => $b_item['beneficiary_emp_id'],
                'designation' => $b_item['beneficiary_designation'] ?? 'N/A'
            ];
            if (!empty($b_item['beneficiary_emp_id'])) {
                $distinct_beneficiary_ids[$b_item['beneficiary_emp_id']] = true;
            }
        }
    } else {
        $b_name = !empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? '');
        $b_emp = !empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? '');
        $b_desig = !empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? '');
        $b_summary[] = [
            'name' => $b_name,
            'emp_id' => $b_emp,
            'designation' => $b_desig
        ];
        if (!empty($b_emp)) {
            $distinct_beneficiary_ids[$b_emp] = true;
        }
    }

    $primary_b_name = !empty($b_rows[0]['beneficiary_name']) ? $b_rows[0]['beneficiary_name'] : (!empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? ''));
    $primary_b_emp = !empty($b_rows[0]['beneficiary_emp_id']) ? $b_rows[0]['beneficiary_emp_id'] : (!empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? ''));
    $primary_b_desig = !empty($b_rows[0]['beneficiary_designation']) ? $b_rows[0]['beneficiary_designation'] : (!empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? ''));
    $primary_b_dept = !empty($b_rows[0]['beneficiary_dept']) ? $b_rows[0]['beneficiary_dept'] : (!empty($p['beneficiary_dept']) ? $p['beneficiary_dept'] : ($p['dept'] ?? ''));
    $primary_b_sec = !empty($b_rows[0]['beneficiary_section']) ? $b_rows[0]['beneficiary_section'] : (!empty($p['beneficiary_section']) ? $p['beneficiary_section'] : ($p['section'] ?? ''));

    $cat_meta = classify_requisition_category($items, $p['required_type'] ?? '', false);

    $all_requisitions[] = [
        'type' => 'Product Requisition',
        'is_email' => false,
        'category_meta' => $cat_meta,
        'requisition_id' => $p['requisition_id'],
        'req_date' => $p['req_date'],
        'beneficiary_name' => $primary_b_name,
        'beneficiary_emp_id' => $primary_b_emp,
        'beneficiary_designation' => $primary_b_desig,
        'beneficiary_dept' => $primary_b_dept,
        'beneficiary_section' => $primary_b_sec,
        'beneficiaries_list' => $b_summary,
        'items_list' => $items,
        'details' => !empty($p['items_summary']) ? $p['items_summary'] : ($p['required_type'] ?? 'N/A'),
        'print_url' => 'print_product_req.php?req_id=' . urlencode($p['requisition_id']),
        'edit_url' => 'edit_product_req.php?req_id=' . urlencode($p['requisition_id']),
        'created_at' => $p['created_at'] ?? $p['req_date']
    ];
}

// Process Email Requisitions
foreach ($email_raw_records as $e) {
    $req_id = $e['requisition_id'];
    $eb_rows = $all_email_beneficiaries_by_req[$req_id] ?? [];

    $eb_summary = [];
    if (!empty($eb_rows)) {
        foreach ($eb_rows as $eb_item) {
            $eb_summary[] = [
                'name' => $eb_item['beneficiary_name'],
                'emp_id' => $eb_item['beneficiary_emp_id'],
                'designation' => $eb_item['beneficiary_designation'] ?? 'N/A'
            ];
            if (!empty($eb_item['beneficiary_emp_id'])) {
                $distinct_beneficiary_ids[$eb_item['beneficiary_emp_id']] = true;
            }
        }
    } else {
        $b_name = !empty($e['beneficiary_name']) ? $e['beneficiary_name'] : ($e['requested_by'] ?? '');
        $b_emp = !empty($e['beneficiary_emp_id']) ? $e['beneficiary_emp_id'] : ($e['emp_id'] ?? '');
        $b_desig = !empty($e['beneficiary_designation']) ? $e['beneficiary_designation'] : ($e['designation'] ?? '');
        $eb_summary[] = [
            'name' => $b_name,
            'emp_id' => $b_emp,
            'designation' => $b_desig
        ];
        if (!empty($b_emp)) {
            $distinct_beneficiary_ids[$b_emp] = true;
        }
    }

    $primary_b_name = !empty($eb_rows[0]['beneficiary_name']) ? $eb_rows[0]['beneficiary_name'] : (!empty($e['beneficiary_name']) ? $e['beneficiary_name'] : ($e['requested_by'] ?? ''));
    $primary_b_emp = !empty($eb_rows[0]['beneficiary_emp_id']) ? $eb_rows[0]['beneficiary_emp_id'] : (!empty($e['beneficiary_emp_id']) ? $e['beneficiary_emp_id'] : ($e['emp_id'] ?? ''));
    $primary_b_desig = !empty($eb_rows[0]['beneficiary_designation']) ? $eb_rows[0]['beneficiary_designation'] : (!empty($e['beneficiary_designation']) ? $e['beneficiary_designation'] : ($e['designation'] ?? ''));
    $primary_b_dept = !empty($eb_rows[0]['beneficiary_dept']) ? $eb_rows[0]['beneficiary_dept'] : (!empty($e['beneficiary_dept']) ? $e['beneficiary_dept'] : ($e['dept'] ?? ''));
    $primary_b_sec = !empty($eb_rows[0]['beneficiary_section']) ? $eb_rows[0]['beneficiary_section'] : (!empty($e['beneficiary_section']) ? $e['beneficiary_section'] : ($e['section'] ?? ''));

    $details_parts = [];
    if (!empty($e['suggested_email'])) {
        $email_addr = (strpos($e['suggested_email'], '@') === false) ? $e['suggested_email'] . '@purbanigroup.com' : $e['suggested_email'];
        $details_parts[] = "Suggested Email: " . $email_addr;
    }
    if (!empty($e['group_access'])) {
        $details_parts[] = "Group Access: " . $e['group_access'];
    }
    if (!empty($e['justification'])) {
        $details_parts[] = "Justification: " . $e['justification'];
    }

    $cat_meta = classify_requisition_category([], '', true);

    $all_requisitions[] = [
        'type' => 'Email Requisition',
        'is_email' => true,
        'category_meta' => $cat_meta,
        'requisition_id' => $e['requisition_id'],
        'req_date' => $e['req_date'],
        'beneficiary_name' => $primary_b_name,
        'beneficiary_emp_id' => $primary_b_emp,
        'beneficiary_designation' => $primary_b_desig,
        'beneficiary_dept' => $primary_b_dept,
        'beneficiary_section' => $primary_b_sec,
        'beneficiaries_list' => $eb_summary,
        'items_list' => [],
        'details' => !empty($details_parts) ? implode("\n", $details_parts) : 'N/A',
        'print_url' => 'print_email_req.php?req_id=' . urlencode($e['requisition_id']),
        'edit_url' => 'edit_email_req.php?req_id=' . urlencode($e['requisition_id']),
        'created_at' => $e['created_at'] ?? $e['req_date']
    ];
}

// Fallback for Beneficiary Profile if not found in employee_info
if ($is_search_mode && !$beneficiary_profile && !empty($all_requisitions)) {
    $first = $all_requisitions[0];
    $beneficiary_profile = [
        'name' => $first['beneficiary_name'],
        'emp_id' => $first['beneficiary_emp_id'],
        'designation' => $first['beneficiary_designation'],
        'department' => $first['beneficiary_dept'],
        'section' => $first['beneficiary_section']
    ];
}

// Sort all records chronologically (Newest first)
usort($all_requisitions, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// --------------------------------------------------------------------
// 5. CATEGORY COUNTS & TAB DEFINITION
// --------------------------------------------------------------------
$tab_counts = [
    'all' => count($all_requisitions),
    'laptop' => 0,
    'desktop' => 0,
    'printer_scanner' => 0,
    'server' => 0,
    'network' => 0,
    'accessories' => 0,
    'email' => 0,
    'others' => 0
];

$product_count_total = 0;
$email_count_total = 0;

foreach ($all_requisitions as $req) {
    if ($req['is_email']) {
        $email_count_total++;
    } else {
        $product_count_total++;
    }
    $k = $req['category_meta']['key'];
    if (isset($tab_counts[$k])) {
        $tab_counts[$k]++;
    } else {
        $tab_counts['others']++;
    }
}

// Master Tab Definitions
$category_tabs = [
    'all' => [
        'label' => 'All Categories',
        'icon' => 'fas fa-layer-group',
        'count' => $tab_counts['all']
    ],
    'laptop' => [
        'label' => 'Laptops',
        'icon' => 'fas fa-laptop',
        'count' => $tab_counts['laptop']
    ],
    'desktop' => [
        'label' => 'Desktops',
        'icon' => 'fas fa-desktop',
        'count' => $tab_counts['desktop']
    ],
    'printer_scanner' => [
        'label' => 'Printers & Scanners',
        'icon' => 'fas fa-print',
        'count' => $tab_counts['printer_scanner']
    ],
    'server' => [
        'label' => 'Servers & Storage',
        'icon' => 'fas fa-server',
        'count' => $tab_counts['server']
    ],
    'network' => [
        'label' => 'Network & Security',
        'icon' => 'fas fa-network-wired',
        'count' => $tab_counts['network']
    ],
    'accessories' => [
        'label' => 'Peripherals / Parts',
        'icon' => 'fas fa-tools',
        'count' => $tab_counts['accessories']
    ],
    'email' => [
        'label' => 'Email Requisitions',
        'icon' => 'fas fa-envelope',
        'count' => $tab_counts['email']
    ],
    'others' => [
        'label' => 'General Hardware',
        'icon' => 'fas fa-box',
        'count' => $tab_counts['others']
    ]
];

// Validate selected category
if (!isset($category_tabs[$selected_cat])) {
    $selected_cat = 'all';
}

// --------------------------------------------------------------------
// 6. FILTERING & SERVER-SIDE PAGINATION
// --------------------------------------------------------------------
$filtered_requisitions = [];
foreach ($all_requisitions as $req) {
    // 1. Category Tab Filter
    if ($selected_cat !== 'all' && $req['category_meta']['key'] !== $selected_cat) {
        continue;
    }

    // 2. Keyword Filter (if any)
    if ($filter_q !== '') {
        $haystack = strtolower(
            $req['requisition_id'] . ' ' .
            $req['beneficiary_name'] . ' ' .
            $req['beneficiary_emp_id'] . ' ' .
            $req['beneficiary_designation'] . ' ' .
            $req['details'] . ' ' .
            $req['category_meta']['name']
        );
        if (strpos($haystack, strtolower($filter_q)) === false) {
            continue;
        }
    }

    $filtered_requisitions[] = $req;
}

$total_records = count($filtered_requisitions);
$total_pages   = max(1, (int)ceil($total_records / $per_page));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset        = ($page - 1) * $per_page;
$paged_records = array_slice($filtered_requisitions, $offset, $per_page);

// URL Generator Helper for Tabs & Pagination
function build_req_url($new_params = []) {
    global $search_id, $selected_cat, $per_page, $filter_q;
    $params = [
        'search_id' => $search_id,
        'category'  => $selected_cat,
        'per_page'  => $per_page,
        'q'         => $filter_q,
    ];
    $merged = array_merge($params, $new_params);
    
    // Clean up defaults
    if (empty($merged['search_id'])) unset($merged['search_id']);
    if (empty($merged['category']) || $merged['category'] === 'all') unset($merged['category']);
    if (empty($merged['q'])) unset($merged['q']);
    if (isset($merged['page']) && $merged['page'] <= 1) unset($merged['page']);
    if (isset($merged['per_page']) && (int)$merged['per_page'] === 10) unset($merged['per_page']);

    return 'requisition_history.php' . (!empty($merged) ? '?' . http_build_query($merged) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Requisition History &amp; Master Ledger | IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
    
    :root {
      --primary: #2563eb;
      --primary-dark: #1d4ed8;
      --primary-light: #eff6ff;
      --navy: #0f172a;
      --slate: #475569;
      --muted: #64748b;
      --border: #e2e8f0;
      --card-bg: #ffffff;
      --page-bg: #f8fafc;
    }

    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background-color: var(--page-bg);
      color: #1e293b;
      font-size: 0.84rem;
      line-height: 1.45;
    }

    /* Container Spacing */
    .app-container {
      max-width: 1440px;
      margin: 0 auto;
      padding: 16px 20px 40px;
    }

    /* Header Bar */
    .compact-header {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 12px 18px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
      box-shadow: 0 1px 2px rgba(0,0,0,0.02);
    }
    .compact-header-title {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 0;
    }
    .compact-header-title .icon-box {
      width: 34px;
      height: 34px;
      background: var(--primary-light);
      color: var(--primary);
      border: 1px solid #dbeafe;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0.95rem;
    }
    .compact-header-title h1 {
      font-size: 1.12rem;
      font-weight: 700;
      color: var(--navy);
      margin: 0;
      letter-spacing: -0.01em;
    }
    .compact-header-title span {
      font-size: 0.75rem;
      color: var(--muted);
      font-weight: 400;
      display: block;
    }

    /* Search Bar Inline */
    .search-form-inline {
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .search-input-wrap {
      position: relative;
      width: 260px;
    }
    .search-input-wrap i {
      position: absolute;
      left: 10px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
      font-size: 0.8rem;
      pointer-events: none;
    }
    .search-input-wrap input {
      height: 33px;
      padding-left: 30px;
      padding-right: 10px;
      font-size: 0.8rem;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      width: 100%;
      background: #ffffff;
      transition: all 0.15s;
    }
    .search-input-wrap input:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 2px rgba(37,99,235,0.12);
      outline: none;
    }
    .btn-search {
      height: 33px;
      padding: 0 12px;
      font-size: 0.78rem;
      font-weight: 600;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    /* Beneficiary Profile Strip (Search Mode) */
    .beneficiary-strip {
      background: #ffffff;
      border: 1px solid #bfdbfe;
      border-left: 4px solid var(--primary);
      border-radius: 8px;
      padding: 10px 16px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
      box-shadow: 0 1px 3px rgba(37,99,235,0.04);
    }
    .beneficiary-info-box {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .b-avatar {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: linear-gradient(135deg, #2563eb, #4f46e5);
      color: #ffffff;
      font-weight: 700;
      font-size: 0.95rem;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .b-name {
      font-size: 0.92rem;
      font-weight: 700;
      color: var(--navy);
      margin-bottom: 1px;
    }
    .b-meta-row {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
      font-size: 0.76rem;
      color: var(--slate);
    }
    .b-meta-tag {
      background: #f1f5f9;
      padding: 1px 7px;
      border-radius: 4px;
      border: 1px solid #e2e8f0;
      font-weight: 500;
    }
    .b-meta-tag strong {
      color: var(--navy);
    }

    /* Summary KPI Strip */
    .summary-strip {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 12px;
    }
    .kpi-pill {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 6px;
      padding: 5px 11px;
      font-size: 0.77rem;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      color: var(--slate);
      box-shadow: 0 1px 2px rgba(0,0,0,0.015);
    }
    .kpi-pill i { font-size: 0.8rem; }
    .kpi-pill .val {
      font-weight: 700;
      color: var(--navy);
      font-size: 0.82rem;
    }
    .kpi-pill.blue i { color: #2563eb; }
    .kpi-pill.emerald i { color: #16a34a; }
    .kpi-pill.purple i { color: #9333ea; }
    .kpi-pill.amber i { color: #d97706; }

    /* Tab Filter Bar */
    .tab-filter-container {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 6px 8px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      gap: 4px;
      overflow-x: auto;
      white-space: nowrap;
      scrollbar-width: thin;
      box-shadow: 0 1px 2px rgba(0,0,0,0.015);
    }
    .cat-tab-btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 11px;
      font-size: 0.78rem;
      font-weight: 600;
      color: #475569;
      background: transparent;
      border: 1px solid transparent;
      border-radius: 6px;
      text-decoration: none;
      transition: all 0.15s ease;
      cursor: pointer;
    }
    .cat-tab-btn:hover {
      background: #f1f5f9;
      color: #0f172a;
    }
    .cat-tab-btn.active {
      background: #0f172a;
      color: #ffffff;
      border-color: #0f172a;
    }
    .cat-tab-btn .tab-badge {
      font-size: 0.7rem;
      font-weight: 700;
      padding: 1px 6px;
      border-radius: 10px;
      background: #e2e8f0;
      color: #334155;
    }
    .cat-tab-btn.active .tab-badge {
      background: rgba(255, 255, 255, 0.25);
      color: #ffffff;
    }
    .cat-tab-btn.is-empty {
      opacity: 0.6;
    }

    /* Main Table Card */
    .table-card {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.02);
      overflow: hidden;
    }
    .table-card .table-responsive {
      max-height: 480px;
      overflow-y: auto;
    }

    /* Table Toolbar */
    .table-toolbar {
      padding: 6px 12px;
      background: #f8fafc;
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 8px;
    }
    .table-toolbar-left {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 0.78rem;
      color: var(--muted);
      font-weight: 500;
    }
    .table-toolbar-right {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .table-quick-filter {
      position: relative;
      width: 220px;
    }
    .table-quick-filter input {
      height: 27px;
      padding-left: 26px;
      padding-right: 8px;
      font-size: 0.74rem;
      border-radius: 5px;
      border: 1px solid #cbd5e1;
      width: 100%;
    }
    .table-quick-filter i {
      position: absolute;
      left: 8px;
      top: 50%;
      transform: translateY(-50%);
      font-size: 0.70rem;
      color: #94a3b8;
    }

    /* Compact Table */
    .compact-table {
      width: 100%;
      margin-bottom: 0;
      border-collapse: separate;
      border-spacing: 0;
      font-size: 0.78rem;
    }
    .compact-table th {
      background: #f8fafc;
      color: #475569;
      font-size: 0.70rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      padding: 6px 10px;
      border-bottom: 1.5px solid var(--border);
      white-space: nowrap;
      position: sticky;
      top: 0;
      z-index: 2;
      box-shadow: inset 0 -1px 0 var(--border);
    }
    .compact-table td {
      padding: 5px 10px;
      vertical-align: middle;
      border-bottom: 1px solid #f1f5f9;
      color: #334155;
    }
    .compact-table tbody tr:hover td {
      background-color: #fbfcfe;
    }

    /* Category Badges */
    .badge-cat {
      display: inline-flex;
      align-items: center;
      gap: 3px;
      padding: 2px 6px;
      border-radius: 4px;
      font-size: 0.69rem;
      font-weight: 600;
      white-space: nowrap;
    }
    .badge-cat-laptop { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .badge-cat-desktop { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
    .badge-cat-printer { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .badge-cat-server { background: #faf5ff; color: #7e22ce; border: 1px solid #e9d5ff; }
    .badge-cat-network { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
    .badge-cat-accessories { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .badge-cat-email { background: #faf5ff; color: #6b21a8; border: 1px solid #e9d5ff; }
    .badge-cat-others { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }

    /* Requisition ID Badge */
    .req-code {
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      font-size: 0.74rem;
      font-weight: 700;
      color: #0f172a;
      background: #f1f5f9;
      border: 1px solid #cbd5e1;
      padding: 1px 5px;
      border-radius: 3px;
      text-decoration: none;
      display: inline-block;
    }
    .req-code:hover {
      background: #e2e8f0;
      color: var(--primary);
    }

    /* Beneficiary Chips */
    .b-cell-item {
      display: flex;
      flex-direction: column;
      gap: 1px;
    }
    .b-cell-name {
      font-weight: 600;
      color: #0f172a;
      font-size: 0.76rem;
      line-height: 1.2;
    }
    .b-cell-name a {
      color: inherit;
      text-decoration: none;
    }
    .b-cell-name a:hover {
      color: var(--primary);
      text-decoration: underline;
    }
    .b-cell-meta {
      font-size: 0.68rem;
      color: #64748b;
      line-height: 1.1;
    }
    .b-more-pill {
      font-size: 0.66rem;
      font-weight: 700;
      color: #2563eb;
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      border-radius: 3px;
      padding: 0 4px;
      cursor: pointer;
      display: inline-block;
      margin-top: 1px;
      width: fit-content;
    }
    .b-more-pill:hover {
      background: #dbeafe;
    }

    /* Details Snippet */
    .details-snippet {
      font-size: 0.72rem;
      color: #334155;
      line-height: 1.22;
      max-width: 380px;
      white-space: pre-line;
      background: #fafafa;
      padding: 2px 6px;
      border-radius: 4px;
      border: 1px solid #f1f5f9;
      max-height: 38px;
      overflow-y: auto;
    }

    /* Action Buttons */
    .btn-act {
      height: 22px;
      padding: 0 6px;
      font-size: 0.69rem;
      font-weight: 600;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 3px;
      text-decoration: none;
      transition: all 0.15s;
    }
    .btn-act-print {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }
    .btn-act-print:hover {
      background: #dbeafe;
      color: #1e40af;
    }
    .btn-act-edit {
      background: #f8fafc;
      color: #475569;
      border: 1px solid #cbd5e1;
    }
    .btn-act-edit:hover {
      background: #e2e8f0;
      color: #0f172a;
    }
    .btn-act-delete {
      background: #fff1f2;
      color: #e11d48;
      border: 1px solid #fecdd3;
    }
    .btn-act-delete:hover {
      background: #ffe4e6;
      color: #be123c;
    }

    /* Pagination Bar */
    .pagination-bar {
      padding: 10px 16px;
      background: #ffffff;
      border-top: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
    }
    .pagination-info {
      font-size: 0.77rem;
      color: var(--muted);
      font-weight: 500;
    }
    .pagination-nav {
      display: flex;
      align-items: center;
      gap: 3px;
      margin: 0;
      padding: 0;
      list-style: none;
    }
    .page-link-btn {
      min-width: 28px;
      height: 28px;
      padding: 0 6px;
      font-size: 0.76rem;
      font-weight: 600;
      color: var(--slate);
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      text-decoration: none;
      transition: all 0.15s;
    }
    .page-link-btn:hover:not(.disabled) {
      background: #f1f5f9;
      color: var(--navy);
      border-color: #94a3b8;
    }
    .page-link-btn.active {
      background: var(--primary);
      color: #ffffff;
      border-color: var(--primary);
      box-shadow: 0 1px 3px rgba(37,99,235,0.25);
    }
    .page-link-btn.disabled {
      color: #cbd5e1;
      pointer-events: none;
      background: #f8fafc;
      border-color: #e2e8f0;
    }

    /* Empty State */
    .empty-state {
      padding: 40px 20px;
      text-align: center;
      color: var(--muted);
    }
    .empty-state i {
      font-size: 2.2rem;
      color: #cbd5e1;
      margin-bottom: 8px;
      display: block;
    }
    .empty-state-title {
      font-size: 0.95rem;
      font-weight: 700;
      color: var(--navy);
      margin-bottom: 4px;
    }
    .empty-state-desc {
      font-size: 0.78rem;
      max-width: 400px;
      margin: 0 auto;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR -->
<?php include 'sidebar.php'; ?>

<!-- MAIN CONTENT -->
<div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto; background-color: #f8fafc;">
<div class="app-container">
  
  <!-- 1. COMPACT TOP HEADER BAR -->
  <div class="compact-header">
    <div class="compact-header-title">
      <div class="icon-box">
        <i class="fas fa-history"></i>
      </div>
      <div>
        <h1>Requisition History &amp; Master Ledger</h1>
        <span>Centralized product &amp; email requisitions audit ledger</span>
      </div>
    </div>

    <!-- Search Form (Search by Employee ID) -->
    <form action="requisition_history.php" method="GET" class="search-form-inline">
      <?php if (!empty($selected_cat) && $selected_cat !== 'all'): ?>
        <input type="hidden" name="category" value="<?= htmlspecialchars($selected_cat) ?>">
      <?php endif; ?>
      <div class="search-input-wrap">
        <i class="fas fa-id-card"></i>
        <input type="text" name="search_id" value="<?= htmlspecialchars($search_id) ?>" placeholder="Search Beneficiary ID (e.g. 18003835)">
      </div>
      <button type="submit" class="btn btn-primary btn-search">
        <i class="fas fa-search"></i> Search
      </button>
      <?php if ($is_search_mode): ?>
        <a href="requisition_history.php<?= !empty($selected_cat) && $selected_cat !== 'all' ? '?category=' . urlencode($selected_cat) : '' ?>" class="btn btn-outline-secondary btn-search" title="Clear Employee Search">
          <i class="fas fa-times"></i> Clear
        </a>
      <?php endif; ?>
    </form>
  </div>

  <!-- Flash Messages -->
  <?php if (!empty($flash_success)): ?>
    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-3" role="alert" style="font-size: 0.82rem; padding: 10px 14px; border-radius: 8px;">
      <i class="fas fa-check-circle me-2 fs-6"></i>
      <div><?= $flash_success ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 12px;"></button>
    </div>
  <?php endif; ?>
  <?php if (!empty($flash_error)): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-3" role="alert" style="font-size: 0.82rem; padding: 10px 14px; border-radius: 8px;">
      <i class="fas fa-exclamation-circle me-2 fs-6"></i>
      <div><?= htmlspecialchars($flash_error) ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 12px;"></button>
    </div>
  <?php endif; ?>

  <!-- 2. BENEFICIARY PROFILE STRIP (If Search Mode Active) -->
  <?php if ($is_search_mode): ?>
    <div class="beneficiary-strip">
      <div class="beneficiary-info-box">
        <div class="b-avatar">
          <?= strtoupper(substr($beneficiary_profile['name'] ?? ($search_id ? 'E' : 'U'), 0, 1)) ?>
        </div>
        <div>
          <div class="b-name">
            <?= htmlspecialchars($beneficiary_profile['name'] ?? 'Beneficiary Record') ?>
          </div>
          <div class="b-meta-row">
            <span class="b-meta-tag">ID: <strong><?= htmlspecialchars($search_id) ?></strong></span>
            <?php if (!empty($beneficiary_profile['designation']) && $beneficiary_profile['designation'] !== 'N/A'): ?>
              <span class="b-meta-tag">Desig: <strong><?= htmlspecialchars($beneficiary_profile['designation']) ?></strong></span>
            <?php endif; ?>
            <?php if (!empty($beneficiary_profile['department']) && $beneficiary_profile['department'] !== 'N/A'): ?>
              <span class="b-meta-tag">Dept: <strong><?= htmlspecialchars($beneficiary_profile['department']) ?></strong></span>
            <?php endif; ?>
            <?php if (!empty($beneficiary_profile['section']) && $beneficiary_profile['section'] !== 'N/A'): ?>
              <span class="b-meta-tag">Section: <strong><?= htmlspecialchars($beneficiary_profile['section']) ?></strong></span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1.5" style="font-size:0.75rem;">
          <i class="fas fa-filter me-1"></i> Beneficiary Filter Active
        </span>
        <a href="requisition_history.php" class="btn btn-sm btn-outline-primary" style="font-size:0.75rem; padding: 3px 9px;">
          <i class="fas fa-globe me-1"></i> View All Requisitions
        </a>
      </div>
    </div>
  <?php endif; ?>

  <!-- 3. COMPACT SUMMARY METRICS STRIP -->
  <div class="summary-strip">
    <div class="kpi-pill blue">
      <i class="fas fa-clipboard-list"></i>
      <span>Total:</span>
      <span class="val"><?= count($all_requisitions) ?></span>
    </div>
    <div class="kpi-pill emerald">
      <i class="fas fa-laptop"></i>
      <span>Product:</span>
      <span class="val"><?= $product_count_total ?></span>
    </div>
    <div class="kpi-pill purple">
      <i class="fas fa-envelope"></i>
      <span>Email:</span>
      <span class="val"><?= $email_count_total ?></span>
    </div>
    <div class="kpi-pill amber">
      <i class="fas fa-users"></i>
      <span>Beneficiaries:</span>
      <span class="val"><?= count($distinct_beneficiary_ids) ?></span>
    </div>
    <?php if ($selected_cat !== 'all'): ?>
      <div class="kpi-pill" style="border-color: #cbd5e1; background: #f1f5f9;">
        <i class="fas fa-filter text-primary"></i>
        <span>Filtered [<?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?>]:</span>
        <span class="val text-primary"><?= $total_records ?></span>
      </div>
    <?php endif; ?>
  </div>

  <!-- 4. TAB-BASED CATEGORY & EMAIL FILTERING -->
  <div class="tab-filter-container">
    <?php foreach ($category_tabs as $cat_k => $tab): 
        $is_active = ($selected_cat === $cat_k);
        $tab_url = build_req_url(['category' => $cat_k, 'page' => 1]);
        $empty_cls = ($tab['count'] === 0) ? 'is-empty' : '';
    ?>
      <a href="<?= htmlspecialchars($tab_url) ?>" class="cat-tab-btn <?= $is_active ? 'active' : '' ?> <?= $empty_cls ?>" title="Filter by <?= htmlspecialchars($tab['label']) ?>">
        <i class="<?= $tab['icon'] ?>"></i>
        <span><?= htmlspecialchars($tab['label']) ?></span>
        <span class="tab-badge"><?= $tab['count'] ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- 5. MAIN REQUISITION LEDGER TABLE CARD -->
  <div class="table-card">
    
    <!-- Table Toolbar (Quick Filter + Records Count) -->
    <div class="table-toolbar">
      <div class="table-toolbar-left">
        <span>
          Showing <strong><?= $total_records > 0 ? ($offset + 1) : 0 ?></strong> - <strong><?= min($offset + $per_page, $total_records) ?></strong> of <strong><?= $total_records ?></strong> records
          <?php if ($selected_cat !== 'all'): ?>
            in <span class="badge bg-secondary-subtle text-secondary border"><?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?></span>
          <?php endif; ?>
        </span>
      </div>

      <div class="table-toolbar-right">
        <!-- Client-Side Quick Live Filter -->
        <div class="table-quick-filter">
          <i class="fas fa-search"></i>
          <input type="text" id="liveTableSearch" placeholder="Filter this page...">
        </div>

        <!-- Per-Page Selector -->
        <select class="form-select form-select-sm" style="width: auto; font-size: 0.74rem; height: 27px; padding-top: 2px; padding-bottom: 2px;" onchange="location = this.value;">
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 10, 'page' => 1])) ?>" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 15, 'page' => 1])) ?>" <?= $per_page == 15 ? 'selected' : '' ?>>15 / page</option>
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 25, 'page' => 1])) ?>" <?= $per_page == 25 ? 'selected' : '' ?>>25 / page</option>
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 50, 'page' => 1])) ?>" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
        </select>

        <!-- Delete All Requisition History Button -->
        <?php if (!empty($all_requisitions)): ?>
          <a href="requisition_history.php?delete_all=1" 
             class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" 
             style="font-size: 0.73rem; height: 27px; padding: 0 9px; font-weight: 600; white-space: nowrap;" 
             onclick="return confirm('⚠️ DANGER: Are you sure you want to permanently delete ALL requisition history?\n\nThis will erase all product requisitions, email requisitions, items, beneficiaries, and related requisition notifications.\n\nThis action CANNOT be undone!');" 
             title="Delete all requisition records permanently">
            <i class="fas fa-trash-alt"></i> Delete All History
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Responsive Table -->
    <div class="table-responsive">
      <table class="table compact-table" id="requisitionTable">
        <thead>
          <tr>
            <th width="3%" class="text-center">#</th>
            <th width="14%">Req ID &amp; Date</th>
            <th width="13%">Category</th>
            <th width="23%">Beneficiary / User</th>
            <th width="31%">Requisition Details</th>
            <th width="16%" class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($paged_records)): ?>
            <tr>
              <td colspan="6">
                <div class="empty-state">
                  <i class="fas fa-inbox"></i>
                  <div class="empty-state-title">No Requisitions Found</div>
                  <div class="empty-state-desc">
                    <?php if ($is_search_mode): ?>
                      No requisitions match Beneficiary ID <strong><?= htmlspecialchars($search_id) ?></strong> in category <strong><?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?></strong>.
                    <?php else: ?>
                      No requisitions found in <strong><?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?></strong>.
                    <?php endif; ?>
                  </div>
                  <div class="mt-2">
                    <a href="<?= htmlspecialchars(build_req_url(['category' => 'all', 'search_id' => ''])) ?>" class="btn btn-sm btn-outline-primary" style="font-size:0.75rem;">
                      <i class="fas fa-redo me-1"></i> Reset All Filters
                    </a>
                  </div>
                </div>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($paged_records as $idx => $req): 
                $row_num = $offset + $idx + 1;
                $cat = $req['category_meta'];
                $b_list = $req['beneficiaries_list'];
                $total_b = count($b_list);
            ?>
              <tr class="req-row">
                <td class="text-center text-muted fw-bold" style="font-size:0.75rem;"><?= $row_num ?></td>
                <td>
                  <a href="<?= $req['print_url'] ?>" target="_blank" class="req-code" title="View Document">
                    <?= htmlspecialchars($req['requisition_id']) ?>
                  </a>
                  <div class="text-muted mt-1" style="font-size: 0.72rem;">
                    <i class="far fa-calendar-alt me-1"></i><?= !empty($req['req_date']) ? date('M d, Y', strtotime($req['req_date'])) : 'N/A' ?>
                  </div>
                </td>
                <td>
                  <span class="badge-cat <?= $cat['badge_class'] ?>">
                    <i class="<?= $cat['icon'] ?>"></i> <?= htmlspecialchars($cat['name']) ?>
                  </span>
                </td>
                <td>
                  <div class="b-cell-item" id="b_stack_<?= $idx ?>">
                    <?php 
                    $visible_limit = 1;
                    foreach ($b_list as $b_i => $b_item): 
                      $is_hidden = ($b_i >= $visible_limit);
                    ?>
                      <div class="b-item-entry <?= $is_hidden ? 'd-none b-hidden-item' : '' ?>">
                        <div class="b-cell-name">
                          <a href="requisition_history.php?search_id=<?= urlencode($b_item['emp_id']) ?>" title="Filter by this employee">
                            <?= htmlspecialchars($b_item['name']) ?>
                          </a>
                        </div>
                        <div class="b-cell-meta">
                          ID: <strong><?= htmlspecialchars($b_item['emp_id']) ?></strong>
                          <?php if (!empty($b_item['designation']) && $b_item['designation'] !== 'N/A'): ?>
                            &bull; <?= htmlspecialchars($b_item['designation']) ?>
                          <?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>

                    <?php if ($total_b > $visible_limit): ?>
                      <div class="b-more-pill" onclick="toggleBeneficiaryList(this, 'b_stack_<?= $idx ?>')">
                        +<?= $total_b - $visible_limit ?> more beneficiaries
                      </div>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <div class="details-snippet">
                    <?= nl2br(htmlspecialchars($req['details'])) ?>
                  </div>
                </td>
                <td class="text-end">
                  <div class="d-inline-flex gap-1 justify-content-end flex-nowrap">
                    <a href="<?= $req['print_url'] ?>" target="_blank" class="btn-act btn-act-print" title="Print Requisition">
                      <i class="fas fa-print"></i> Print
                    </a>
                    <a href="<?= $req['edit_url'] ?>" class="btn-act btn-act-edit" title="Edit Requisition">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                    <a href="<?= htmlspecialchars(build_req_url(['delete_req_id' => $req['requisition_id'], 'req_type' => $req['is_email'] ? 'email' : 'product', 'page' => $page])) ?>" 
                       class="btn-act btn-act-delete" 
                       onclick="return confirm('Are you sure you want to permanently delete requisition &quot;<?= htmlspecialchars($req['requisition_id'], ENT_QUOTES) ?>&quot;? This action cannot be undone.');" 
                       title="Delete Requisition">
                      <i class="fas fa-trash-alt"></i> Delete
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- 6. CLEAN RESPONSIVE PAGINATION BAR -->
    <?php if ($total_pages > 1): ?>
      <div class="pagination-bar">
        <div class="pagination-info">
          Page <strong><?= $page ?></strong> of <strong><?= $total_pages ?></strong> (<?= $total_records ?> total items)
        </div>

        <ul class="pagination-nav">
          <!-- First Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => 1])) ?>" class="page-link-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="First Page">
              <i class="fas fa-angle-double-left"></i>
            </a>
          </li>

          <!-- Previous Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => $page - 1])) ?>" class="page-link-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="Previous Page">
              <i class="fas fa-angle-left"></i>
            </a>
          </li>

          <!-- Numeric Pages (Window of 5 around current page) -->
          <?php
            $start_p = max(1, $page - 2);
            $end_p   = min($total_pages, $start_p + 4);
            if ($end_p - $start_p < 4) {
                $start_p = max(1, $end_p - 4);
            }

            if ($start_p > 1): ?>
              <li><a href="<?= htmlspecialchars(build_req_url(['page' => 1])) ?>" class="page-link-btn">1</a></li>
              <?php if ($start_p > 2): ?>
                <li><span class="page-link-btn disabled" style="border:none; background:none;">&hellip;</span></li>
              <?php endif; ?>
          <?php endif; ?>

          <?php for ($p_i = $start_p; $p_i <= $end_p; $p_i++): ?>
            <li>
              <a href="<?= htmlspecialchars(build_req_url(['page' => $p_i])) ?>" class="page-link-btn <?= $p_i == $page ? 'active' : '' ?>">
                <?= $p_i ?>
              </a>
            </li>
          <?php endfor; ?>

          <?php if ($end_p < $total_pages): ?>
            <?php if ($end_p < $total_pages - 1): ?>
              <li><span class="page-link-btn disabled" style="border:none; background:none;">&hellip;</span></li>
            <?php endif; ?>
            <li><a href="<?= htmlspecialchars(build_req_url(['page' => $total_pages])) ?>" class="page-link-btn"><?= $total_pages ?></a></li>
          <?php endif; ?>

          <!-- Next Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => $page + 1])) ?>" class="page-link-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" title="Next Page">
              <i class="fas fa-angle-right"></i>
            </a>
          </li>

          <!-- Last Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => $total_pages])) ?>" class="page-link-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" title="Last Page">
              <i class="fas fa-angle-double-right"></i>
            </a>
          </li>
        </ul>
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
// Expand / Collapse Multiple Beneficiaries inside table cells
function toggleBeneficiaryList(btn, containerId) {
    const $container = $('#' + containerId);
    const $hidden = $container.find('.b-hidden-item');
    if ($hidden.hasClass('d-none')) {
        $hidden.removeClass('d-none');
        $(btn).text('Show less');
    } else {
        $hidden.addClass('d-none');
        const count = $hidden.length;
        $(btn).text('+' + count + ' more beneficiaries');
    }
}

// Client-side quick filter on current page rows
document.addEventListener('DOMContentLoaded', () => {
    const liveSearch = document.getElementById('liveTableSearch');
    if (liveSearch) {
        liveSearch.addEventListener('input', () => {
            const term = liveSearch.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#requisitionTable tbody tr.req-row');
            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                row.style.display = text.includes(term) ? '' : 'none';
            });
        });
    }
});
</script>
</body>
</html>
