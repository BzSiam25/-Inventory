<?php
session_start();
require 'config.php';

// Check if user is logged in
if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit;
}

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');

$message = '';

// Handle operations
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($is_admin) {
        $action = $_POST['action'];
        
        if ($action === 'add_category') {
            $name = trim($_POST['name'] ?? '');
            $slug = trim($_POST['slug'] ?? '');
            $icon_class = trim($_POST['icon_class'] ?? 'fas fa-tags');
            $short_name = trim($_POST['unique_code'] ?? '');
            $status = trim($_POST['status'] ?? 'active');
            $is_cat = isset($_POST['is_category']);
            $is_lst = isset($_POST['is_list']);

            if (!empty($name)) {
                try {
                    $pdo->beginTransaction();
                    
                    if ($is_cat) {
                        if (empty($slug)) {
                            $slug = strtolower(str_replace(' ', '-', $name));
                        }
                        // Check unique slug
                        $check = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ?");
                        $check->execute([$slug]);
                        if ($check->fetchColumn() > 0) {
                            throw new Exception("A category with slug '{$slug}' already exists.");
                        }
                        
                        $stmt = $pdo->prepare("INSERT INTO categories (name, slug, icon_class, status) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$name, $slug, $icon_class, $status]);
                    }
                    
                    if ($is_lst && !empty($short_name)) {
                        $stmt = $pdo->prepare("INSERT INTO list (item_name, short_name) VALUES (?, ?)");
                        $stmt->execute([$name, $short_name]);
                    }
                    
                    $pdo->commit();
                    
                    // Create notification
                    require_once 'notification_helper.php';
                    create_notification(
                        $pdo,
                        'System',
                        'New Master Item Added',
                        "Added new master item {$name}",
                        $_SESSION['emp_id'],
                        'Category',
                        null,
                        $name,
                        'manage_categories.php'
                    );

                    $message = "<div class='alert alert-success'>Master item '{$name}' added successfully.</div>";
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $message = "<div class='alert alert-danger'>Error: " . htmlspecialchars($e->getMessage()) . "</div>";
                }
            } else {
                $message = "<div class='alert alert-warning'>Category Name is required.</div>";
            }
        } elseif ($action === 'edit_category') {
            $category_id = empty($_POST['category_id']) ? null : (int)$_POST['category_id'];
            $list_id = empty($_POST['list_id']) ? null : (int)$_POST['list_id'];
            $name = trim($_POST['name'] ?? '');
            $slug = trim($_POST['slug'] ?? '');
            $icon_class = trim($_POST['icon_class'] ?? 'fas fa-tags');
            $short_name = trim($_POST['unique_code'] ?? '');
            $status = trim($_POST['status'] ?? 'active');
            
            $is_cat = isset($_POST['is_category']);
            $is_lst = isset($_POST['is_list']);

            if (!empty($name)) {
                try {
                    $pdo->beginTransaction();
                    
                    // Update or Insert Category
                    if ($is_cat) {
                        if (empty($slug)) {
                            $slug = strtolower(str_replace(' ', '-', $name));
                        }
                        if ($category_id) {
                            $stmt = $pdo->prepare("UPDATE categories SET name = ?, slug = ?, icon_class = ?, status = ? WHERE id = ?");
                            $stmt->execute([$name, $slug, $icon_class, $status, $category_id]);
                        } else {
                            // Check unique slug before insert
                            $check = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ?");
                            $check->execute([$slug]);
                            if ($check->fetchColumn() > 0) {
                                throw new Exception("A category with slug '{$slug}' already exists.");
                            }
                            $stmt = $pdo->prepare("INSERT INTO categories (name, slug, icon_class, status) VALUES (?, ?, ?, ?)");
                            $stmt->execute([$name, $slug, $icon_class, $status]);
                        }
                    } elseif ($category_id) {
                        $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                        $stmt->execute([$category_id]);
                    }
                    
                    // Update or Insert Lookup List
                    if ($is_lst && !empty($short_name)) {
                        if ($list_id) {
                            $stmt = $pdo->prepare("UPDATE list SET item_name = ?, short_name = ? WHERE id = ?");
                            $stmt->execute([$name, $short_name, $list_id]);
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO list (item_name, short_name) VALUES (?, ?)");
                            $stmt->execute([$name, $short_name]);
                        }
                    } elseif ($list_id) {
                        $stmt = $pdo->prepare("DELETE FROM list WHERE id = ?");
                        $stmt->execute([$list_id]);
                    }
                    
                    $pdo->commit();
                    $message = "<div class='alert alert-success'>Master item '{$name}' updated successfully.</div>";
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $message = "<div class='alert alert-danger'>Error: " . htmlspecialchars($e->getMessage()) . "</div>";
                }
            }
        } elseif ($action === 'delete_category') {
            $category_id = empty($_POST['category_id']) ? null : (int)$_POST['category_id'];
            $list_id = empty($_POST['list_id']) ? null : (int)$_POST['list_id'];
            
            try {
                $pdo->beginTransaction();
                if ($category_id) {
                    $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                    $stmt->execute([$category_id]);
                }
                if ($list_id) {
                    $stmt = $pdo->prepare("DELETE FROM list WHERE id = ?");
                    $stmt->execute([$list_id]);
                }
                $pdo->commit();
                $message = "<div class='alert alert-success'>Master item deleted successfully.</div>";
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $message = "<div class='alert alert-danger'>Error deleting item: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        }
    } else {
        $message = "<div class='alert alert-danger'>Permission denied. Only administrators can manage configurations.</div>";
    }
}

// Fetch and unify categories & list items
try {
    $stmt_cats = $pdo->query("SELECT * FROM categories ORDER BY name ASC");
    $categories_raw = $stmt_cats->fetchAll(PDO::FETCH_ASSOC);

    $stmt_list = $pdo->query("SELECT * FROM list ORDER BY item_name ASC");
    $list_raw = $stmt_list->fetchAll(PDO::FETCH_ASSOC);

    $unified_items = [];

    foreach ($categories_raw as $cat) {
        $norm_key = strtolower(str_replace([' ', '-', '_'], '', $cat['name']));
        $unified_items[$norm_key] = [
            'category_id' => $cat['id'],
            'list_id' => null,
            'name' => $cat['name'],
            'slug' => $cat['slug'],
            'short_name' => '',
            'icon_class' => $cat['icon_class'],
            'status' => $cat['status'],
            'is_category' => true,
            'is_list' => false
        ];
    }

    foreach ($list_raw as $lst) {
        $norm_key = strtolower(str_replace([' ', '-', '_'], '', $lst['item_name']));
        if (isset($unified_items[$norm_key])) {
            $unified_items[$norm_key]['list_id'] = $lst['id'];
            $unified_items[$norm_key]['short_name'] = $lst['short_name'];
            $unified_items[$norm_key]['is_list'] = true;
        } else {
            $unified_items[$norm_key] = [
                'category_id' => null,
                'list_id' => $lst['id'],
                'name' => $lst['item_name'],
                'slug' => strtolower(str_replace(' ', '-', $lst['item_name'])),
                'short_name' => $lst['short_name'],
                'icon_class' => '',
                'status' => 'active',
                'is_category' => false,
                'is_list' => true
            ];
        }
    }
    
    // Sort unified list alphabetically by name
    usort($unified_items, function($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
} catch (PDOException $e) {
    $unified_items = [];
    $message .= "<div class='alert alert-danger'>Failed to load configuration items: " . htmlspecialchars($e->getMessage()) . "</div>";
}

$stat_total = count($unified_items);
$stat_cats = count(array_filter($unified_items, function($x) { return !empty($x['is_category']); }));
$stat_lists = count(array_filter($unified_items, function($x) { return !empty($x['is_list']); }));
$stat_active = count(array_filter($unified_items, function($x) { return ($x['status'] ?? '') === 'active'; }));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Categories - Purbani IT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        
        html, body {
            height: 100vh;
            overflow: hidden;
            background: #F8FAFC;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            color: #334155;
            margin: 0;
            padding: 0;
        }

        .main-content-cats {
            height: 100vh;
            overflow-y: auto;
            padding: 1.25rem 1.5rem;
        }

        .main-content-cats::-webkit-scrollbar {
            width: 6px;
        }
        .main-content-cats::-webkit-scrollbar-track {
            background: #F1F5F9;
        }
        .main-content-cats::-webkit-scrollbar-thumb {
            background: #CBD5E1;
            border-radius: 4px;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #E2E8F0;
        }

        .header-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-icon-badge {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            box-shadow: 0 3px 8px rgba(37,99,235,0.22);
        }

        .dashboard-title {
            font-size: 1.15rem;
            font-weight: 700;
            color: #0F172A;
            margin: 0;
            letter-spacing: -0.01em;
        }

        .dashboard-subtitle {
            font-size: 0.78rem;
            color: #64748B;
            margin: 0;
        }

        .btn-add-cat {
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #ffffff !important;
            font-weight: 600;
            font-size: 0.8rem;
            padding: 6px 14px;
            border-radius: 6px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
            transition: all 0.2s;
        }
        .btn-add-cat:hover {
            background: linear-gradient(135deg, #2563EB, #1D4ED8);
            transform: translateY(-1px);
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 992px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .stat-card {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            border-color: #CBD5E1;
        }
        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .icon-total { background: #EFF6FF; color: #2563EB; }
        .icon-cat { background: #FAF5FF; color: #9333EA; }
        .icon-list { background: #F0FDF4; color: #16A34A; }
        .icon-active { background: #FFF7ED; color: #EA580C; }
        .stat-info h5 { margin: 0; font-size: 0.72rem; color: #64748B; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; }
        .stat-info .value { font-size: 1.25rem; font-weight: 700; color: #0F172A; margin: 0; line-height: 1.2; }

        /* Search Box */
        .filter-section {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 0.65rem 1rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            margin-bottom: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .search-input-group {
            position: relative;
            flex: 1;
            max-width: 400px;
        }
        .search-input-group input {
            padding-left: 32px;
            height: 34px !important;
            border-radius: 6px !important;
            border: 1px solid #CBD5E1 !important;
            font-size: 0.82rem !important;
        }
        .search-input-group i {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: #94A3B8;
            font-size: 0.82rem;
        }

        /* Table */
        .table-container {
            background: #FFFFFF;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
            overflow: hidden;
            margin-bottom: 1rem;
        }
        .table-responsive {
            max-height: 60vh;
            overflow-y: auto;
        }
        .table {
            margin-bottom: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.82rem;
        }
        .table thead th {
            position: sticky;
            top: 0;
            background: #0F172A;
            color: #FFFFFF;
            font-weight: 600;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 7px 10px;
            border-bottom: none;
            white-space: nowrap;
            z-index: 10;
        }
        .table tbody td {
            padding: 6px 10px;
            vertical-align: middle;
            border-bottom: 1px solid #F1F5F9;
            color: #334155;
            white-space: nowrap;
        }
        .table tbody tr:hover {
            background-color: #F8FAFC !important;
        }

        .sn-chip {
            font-family: 'Consolas', monospace;
            font-size: 0.76rem;
            font-weight: 600;
            color: #2563EB;
            background: #EFF6FF;
            border: 1px solid #DBEAFE;
            padding: 1px 5px;
            border-radius: 4px;
            display: inline-block;
        }
        .slug-tag {
            font-family: 'Consolas', monospace;
            font-size: 0.76rem;
            color: #64748B;
            background: #F1F5F9;
            padding: 1px 5px;
            border-radius: 4px;
        }
        .badge-status {
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .status-active { background: #F0FDF4; color: #16A34A; border: 1px solid #DCFCE7; }
        .status-inactive { background: #FEF2F2; color: #DC2626; border: 1px solid #FEE2E2; }

        .btn-action-sm {
            width: 28px;
            height: 28px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.76rem;
            transition: all 0.2s;
            border: 1px solid #CBD5E1;
            background: #FFFFFF;
            color: #475569;
        }
        .btn-action-sm.btn-edit:hover { background: #EFF6FF; color: #2563EB; border-color: #BFDBFE; }
        .btn-action-sm.btn-delete:hover { background: #FEF2F2; color: #DC2626; border-color: #FEE2E2; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <!-- SIDEBAR -->
        <?php include 'sidebar.php'; ?>
        
        <!-- MAIN CONTENT -->
        <div class="col-md-9 col-lg-10 main-content-cats">
            <div style="max-width: 1150px; margin: 0 auto;">
                
                <!-- HEADER -->
                <div class="dashboard-header">
                    <div class="header-title-group">
                        <div class="header-icon-badge">
                            <i class="fas fa-tags"></i>
                        </div>
                        <div>
                            <h1 class="dashboard-title">Master Categories & Classification</h1>
                            <p class="dashboard-subtitle">Configure asset categories, URL slugs, unique prefix codes and lookup items</p>
                        </div>
                    </div>
                    <?php if ($is_admin): ?>
                    <button type="button" class="btn-add-cat" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                        <i class="fas fa-plus"></i> + Add Master Item
                    </button>
                    <?php endif; ?>
                </div>

                <?= $message ?>

                <!-- STATS CARDS -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon icon-total"><i class="fas fa-cubes"></i></div>
                        <div class="stat-info">
                            <h5>Total Master Items</h5>
                            <p class="value"><?= $stat_total ?></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon icon-cat"><i class="fas fa-tags"></i></div>
                        <div class="stat-info">
                            <h5>Asset Categories</h5>
                            <p class="value"><?= $stat_cats ?></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon icon-list"><i class="fas fa-list-check"></i></div>
                        <div class="stat-info">
                            <h5>Lookup Items</h5>
                            <p class="value"><?= $stat_lists ?></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon icon-active"><i class="fas fa-circle-check"></i></div>
                        <div class="stat-info">
                            <h5>Active Items</h5>
                            <p class="value"><?= $stat_active ?></p>
                        </div>
                    </div>
                </div>

                <!-- FILTER SECTION -->
                <div class="filter-section">
                    <div class="search-input-group">
                        <i class="fas fa-search"></i>
                        <input type="text" id="tableSearch" class="form-control" placeholder="Search categories, slugs, codes...">
                    </div>
                    <div class="text-muted" style="font-size: 0.78rem;">
                        Showing <strong><?= count($unified_items) ?></strong> master definitions
                    </div>
                </div>

                <!-- TABLE CONTAINER -->
                <div class="table-container">
                    <div class="table-responsive">
                        <table class="table" id="categoryTable">
                            <thead>
                                <tr>
                                    <th style="width: 70px;">ID Ref</th>
                                    <th>Category / Item Name</th>
                                    <th>URL Slug</th>
                                    <th>Unique Code</th>
                                    <th style="width: 70px; text-align: center;">Icon</th>
                                    <th style="width: 90px;">Status</th>
                                    <?php if ($is_admin): ?>
                                    <th style="width: 80px;" class="text-end">Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($unified_items)): ?>
                                    <tr>
                                        <td colspan="<?= $is_admin ? '7' : '6' ?>" class="text-center py-4 text-muted">
                                            <i class="fas fa-tags mb-1" style="font-size: 1.5rem; opacity: 0.4;"></i><br>
                                            No configuration records found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($unified_items as $item): ?>
                                        <tr class="cat-row">
                                            <td style="font-size: 0.74rem; color: #64748B;">
                                                <?= $item['category_id'] ? 'C#' . $item['category_id'] : '' ?>
                                                <?= $item['list_id'] ? ($item['category_id'] ? ' / ' : '') . 'L#' . $item['list_id'] : '' ?>
                                            </td>
                                            <td class="fw-semibold text-dark"><?= htmlspecialchars($item['name']) ?></td>
                                            <td><span class="slug-tag"><?= htmlspecialchars($item['slug']) ?></span></td>
                                            <td>
                                                <?php if ($item['short_name']): ?>
                                                    <span class="sn-chip"><?= htmlspecialchars($item['short_name']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: center;">
                                                <?php if ($item['icon_class']): ?>
                                                    <i class="<?= htmlspecialchars($item['icon_class']) ?> text-primary" style="font-size: 0.9rem;"></i>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge-status <?= $item['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">
                                                    <i class="fas <?= $item['status'] === 'active' ? 'fa-check' : 'fa-times' ?>"></i>
                                                    <?= htmlspecialchars(ucfirst($item['status'] ?? 'active')) ?>
                                                </span>
                                            </td>
                                            <?php if ($is_admin): ?>
                                            <td class="text-end">
                                                <div class="d-inline-flex gap-1">
                                                    <button type="button" class="btn-action-sm btn-edit" onclick="openEditModal(
                                                        '<?= $item['category_id'] ?>',
                                                        '<?= $item['list_id'] ?>',
                                                        '<?= htmlspecialchars($item['name'], ENT_QUOTES) ?>',
                                                        '<?= htmlspecialchars($item['slug'], ENT_QUOTES) ?>',
                                                        '<?= htmlspecialchars($item['short_name'], ENT_QUOTES) ?>',
                                                        '<?= htmlspecialchars($item['icon_class'], ENT_QUOTES) ?>',
                                                        '<?= $item['status'] ?>',
                                                        <?= $item['is_category'] ? 'true' : 'false' ?>,
                                                        <?= $item['is_list'] ? 'true' : 'false' ?>
                                                    )" title="Edit"><i class="fas fa-pencil-alt"></i></button>
                                                    
                                                    <form method="POST" action="manage_categories.php" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this configuration?');">
                                                        <input type="hidden" name="action" value="delete_category">
                                                        <input type="hidden" name="category_id" value="<?= $item['category_id'] ?>">
                                                        <input type="hidden" name="list_id" value="<?= $item['list_id'] ?>">
                                                        <button type="submit" class="btn-action-sm btn-delete" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                                    </form>
                                                </div>
                                            </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div> <!-- end container -->
        </div>
    </div>
</div>

<!-- ADD MODAL -->
<?php if ($is_admin): ?>
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;"><i class="fas fa-plus-circle text-primary me-1.5"></i> Add Master Item</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="manage_categories.php">
                <input type="hidden" name="action" value="add_category">
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="row g-2">
                        <div class="col-md-12">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Item Name *</label>
                            <input type="text" name="name" id="cat_name" class="form-control" style="height: 34px; font-size: 0.82rem;" placeholder="e.g. Laptop, Switch..." required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Slug (Auto)</label>
                            <input type="text" name="slug" id="cat_slug" class="form-control bg-light" style="height: 34px; font-size: 0.82rem;" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Unique Code</label>
                            <input type="text" name="unique_code" class="form-control" style="height: 34px; font-size: 0.82rem; text-transform: uppercase;" placeholder="e.g. LP, DC, SW">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Icon Class</label>
                            <div class="input-group">
                                <span class="input-group-text py-0" style="font-size: 0.8rem;"><i id="icon-preview" class="fas fa-tags"></i></span>
                                <input type="text" name="icon_class" id="icon_class" class="form-control" style="height: 34px; font-size: 0.82rem;" value="fas fa-tags">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Status</label>
                            <select name="status" class="form-select" style="height: 34px; font-size: 0.82rem;">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-12 pt-2 border-top mt-2">
                            <label class="form-label fw-semibold d-block mb-1" style="font-size: 0.72rem; text-transform: uppercase;">Register As</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="is_category" id="is_category" value="1" checked>
                                <label class="form-check-label" for="is_category">Asset Category</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="is_list" id="is_list" value="1" checked>
                                <label class="form-check-label" for="is_list">Lookup Item</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary" style="font-weight: 600;"><i class="fas fa-save me-1"></i> Save Configuration</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT MODAL -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;"><i class="fas fa-edit text-primary me-1.5"></i> Edit Configuration</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="manage_categories.php">
                <input type="hidden" name="action" value="edit_category">
                <input type="hidden" name="category_id" id="edit_category_id">
                <input type="hidden" name="list_id" id="edit_list_id">
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="row g-2">
                        <div class="col-md-12">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Item Name *</label>
                            <input type="text" name="name" id="edit_cat_name" class="form-control" style="height: 34px; font-size: 0.82rem;" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Slug (Auto)</label>
                            <input type="text" name="slug" id="edit_cat_slug" class="form-control bg-light" style="height: 34px; font-size: 0.82rem;" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Unique Code</label>
                            <input type="text" name="unique_code" id="edit_unique_code" class="form-control" style="height: 34px; font-size: 0.82rem; text-transform: uppercase;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Icon Class</label>
                            <div class="input-group">
                                <span class="input-group-text py-0" style="font-size: 0.8rem;"><i id="edit_icon_preview" class="fas fa-tags"></i></span>
                                <input type="text" name="icon_class" id="edit_icon_class" class="form-control" style="height: 34px; font-size: 0.82rem;">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Status</label>
                            <select name="status" id="edit_status" class="form-select" style="height: 34px; font-size: 0.82rem;">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-12 pt-2 border-top mt-2">
                            <label class="form-label fw-semibold d-block mb-1" style="font-size: 0.72rem; text-transform: uppercase;">Register As</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="is_category" id="edit_is_category" value="1">
                                <label class="form-check-label" for="edit_is_category">Asset Category</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="is_list" id="edit_is_list" value="1">
                                <label class="form-check-label" for="edit_is_list">Lookup Item</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary" style="font-weight: 600;"><i class="fas fa-save me-1"></i> Update Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto generate slug
function generateSlug(text) {
    return text.toString().toLowerCase()
        .replace(/\s+/g, '-')
        .replace(/[^\w\-]+/g, '')
        .replace(/\-\-+/g, '-')
        .replace(/^-+/, '')
        .replace(/-+$/, '');
}

document.getElementById('cat_name')?.addEventListener('input', function() {
    document.getElementById('cat_slug').value = generateSlug(this.value);
});

document.getElementById('edit_cat_name')?.addEventListener('input', function() {
    document.getElementById('edit_cat_slug').value = generateSlug(this.value);
});

// Dynamic Icon Preview
document.getElementById('icon_class')?.addEventListener('input', function() {
    document.getElementById('icon-preview').className = this.value || 'fas fa-tags';
});

document.getElementById('edit_icon_class')?.addEventListener('input', function() {
    document.getElementById('edit_icon_preview').className = this.value || 'fas fa-tags';
});

// Real-time table search
document.getElementById('tableSearch')?.addEventListener('input', function() {
    const term = this.value.toLowerCase().trim();
    document.querySelectorAll('.cat-row').forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(term) ? '' : 'none';
    });
});

// Modal Population
function openEditModal(catId, listId, name, slug, code, icon, status, isCat, isList) {
    document.getElementById('edit_category_id').value = catId || '';
    document.getElementById('edit_list_id').value = listId || '';
    document.getElementById('edit_cat_name').value = name;
    document.getElementById('edit_cat_slug').value = slug;
    document.getElementById('edit_unique_code').value = code;
    document.getElementById('edit_icon_class').value = icon;
    document.getElementById('edit_icon_preview').className = icon || 'fas fa-tags';
    document.getElementById('edit_status').value = status;
    document.getElementById('edit_is_category').checked = isCat;
    document.getElementById('edit_is_list').checked = isList;
    
    new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>
</body>
</html>
