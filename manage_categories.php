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
            $short_name = trim($_POST['short_name'] ?? '');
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
            $short_name = trim($_POST['short_name'] ?? '');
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Control Panel — IT Asset Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <style>
        .premium-card {
            background: #fff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .card-header-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 0.75rem;
        }
        .table-container { background: #fff; border-radius: 8px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); overflow: hidden; margin-bottom: 1rem; }
        .table-responsive { max-height: 60vh; overflow-y: auto; overflow-x: auto; }
        .table { margin-bottom: 0; width: 100%; border-collapse: separate; border-spacing: 0; }
        .table thead th { position: sticky; top: 0; background: #f8fafc; color: #374151; font-weight: 600; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.65rem 0.8rem; border-bottom: 2px solid #e5e7eb; white-space: nowrap; z-index: 10; }
        .table tbody tr:nth-of-type(odd) { background-color: #ffffff; }
        .table tbody tr:nth-of-type(even) { background-color: #f9fafb; }
        .table tbody tr:hover { background-color: #eef2ff !important; transition: background-color 0.15s ease-in-out; }
        .table tbody td { padding: 0.55rem 0.8rem; vertical-align: middle; border-bottom: 1px solid #f3f4f6; font-size: 0.8rem; color: #4b5563; white-space: nowrap; }
        .btn-gradient {
            background: linear-gradient(135deg, #2563eb, #4f46e5);
            color: #fff;
            border: none;
            transition: all 0.25s;
        }
        .btn-gradient:hover {
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }
        .page-header {
            margin-bottom: 1.5rem;
        }
        .page-title {
            font-size: 1.5rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.5px;
            margin: 0;
        }
        .page-subtitle {
            color: #64748b;
            font-size: 0.85rem;
            margin: 0.25rem 0 0 0;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <!-- SIDEBAR -->
        <?php include 'sidebar.php'; ?>
        
        <!-- MAIN CONTENT -->
        <div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto; background-color: #f4f7f6;">
            <?php $page_icon = 'fas fa-tags'; include 'header.php'; ?>
            
            <div class="container-fluid my-3 px-4">
                
                <!-- HEADER -->
                <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h1 class="page-title"><i class="fas fa-sliders-h text-primary me-2"></i>Master Control Panel</h1>
                        <p class="page-subtitle">Configure asset classifications, URL slugs, and lookup codes from a single interface.</p>
                    </div>
                </div>

                <?= $message ?>

                <div class="row">
                    <!-- Add Master Config Form -->
                    <?php if ($is_admin): ?>
                    <div class="col-lg-4">
                        <div class="premium-card">
                            <div class="card-header-title"><i class="fas fa-plus-circle me-2"></i>Add Configuration</div>
                            <form method="POST" action="manage_categories.php" class="row g-3">
                                <input type="hidden" name="action" value="add_category">
                                
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Item Name</label>
                                    <input type="text" name="name" id="cat_name" class="form-control" placeholder="e.g. Smart Watch" required>
                                </div>
                                
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Slug (URL Slug)</label>
                                    <input type="text" name="slug" id="cat_slug" class="form-control" placeholder="e.g. smart-watch" required readonly>
                                    <div class="form-text text-muted">Automatically generated from category name.</div>
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Short Code (Serial Code)</label>
                                    <input type="text" name="short_name" class="form-control" placeholder="e.g. SW" style="text-transform: uppercase;">
                                    <div class="form-text text-muted">Optional code for generating serial numbers.</div>
                                </div>
                                
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Icon Class (FontAwesome)</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i id="icon-preview" class="fas fa-tags"></i></span>
                                        <input type="text" name="icon_class" id="icon_class" class="form-control" placeholder="e.g. fas fa-clock" value="fas fa-tags">
                                    </div>
                                    <div class="form-text text-muted">Find classes on FontAwesome (e.g. <code>fas fa-tv</code>).</div>
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>

                                <div class="col-md-12 my-2">
                                    <label class="form-label fw-semibold d-block">Register As</label>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" name="is_category" id="is_category" value="1" checked>
                                        <label class="form-check-label" for="is_category">Asset Category</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" name="is_list" id="is_list" value="1" checked>
                                        <label class="form-check-label" for="is_list">Lookup Item</label>
                                    </div>
                                </div>
                                
                                <div class="col-12 mt-3">
                                    <button type="submit" class="btn btn-gradient w-100"><i class="fas fa-save me-2"></i>Save Configuration</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Configurations List Table -->
                    <div class="<?= $is_admin ? 'col-lg-8' : 'col-12' ?>">
                        <div class="premium-card">
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                <div class="card-header-title mb-0 border-bottom-0 pb-0"><i class="fas fa-list me-2"></i>Master Configurations</div>
                                <div style="max-width: 250px; width: 100%;">
                                    <input type="text" id="tableSearch" class="form-control form-control-sm" placeholder="Search master items...">
                                </div>
                            </div>
                            
                            <div class="table-container">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle" id="categoryTable">
                                        <thead>
                                            <tr>
                                                <th style="width: 80px;">ID</th>
                                                <th>Name</th>
                                                <th>Slug</th>
                                                <th>Short Code</th>
                                                <th style="width: 80px; text-align: center;">Icon</th>
                                                <th>Status</th>
                                                <?php if ($is_admin): ?><th style="width: 150px; text-align: center;">Actions</th><?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($unified_items)): ?>
                                                <tr>
                                                    <td colspan="7" class="text-center py-4 text-muted">No configuration records found.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($unified_items as $item): ?>
                                                    <tr>
                                                        <td>
                                                            <small class="text-muted">
                                                                Cat: <?= $item['category_id'] ? $item['category_id'] : '—' ?><br>
                                                                List: <?= $item['list_id'] ? $item['list_id'] : '—' ?>
                                                            </small>
                                                        </td>
                                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($item['name']) ?></td>
                                                        <td><code><?= htmlspecialchars($item['slug']) ?></code></td>
                                                        <td>
                                                            <?php if ($item['short_name']): ?>
                                                                <span class="badge bg-primary bg-opacity-10 text-primary px-2 py-1"><?= htmlspecialchars($item['short_name']) ?></span>
                                                            <?php else: ?>
                                                                <span class="text-muted small">—</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td style="text-align: center;">
                                                            <?php if ($item['icon_class']): ?>
                                                                <i class="<?= htmlspecialchars($item['icon_class']) ?> fa-lg text-secondary"></i>
                                                            <?php else: ?>
                                                                <span class="text-muted small">—</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-<?= $item['status'] === 'active' ? 'success' : 'danger' ?> bg-opacity-10 text-<?= $item['status'] === 'active' ? 'success' : 'danger' ?> rounded-pill px-2 py-1" style="font-size: 0.75rem;">
                                                                <?= htmlspecialchars(ucfirst($item['status'] ?? 'active')) ?>
                                                            </span>
                                                        </td>
                                                        <?php if ($is_admin): ?>
                                                        <td style="text-align: center;">
                                                            <div class="btn-group gap-1">
                                                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="openEditModal(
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
                                                                
                                                                <form method="POST" action="manage_categories.php" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this configuration? This cannot be undone.');">
                                                                    <input type="hidden" name="action" value="delete_category">
                                                                    <input type="hidden" name="category_id" value="<?= $item['category_id'] ?>">
                                                                    <input type="hidden" name="list_id" value="<?= $item['list_id'] ?>">
                                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="fas fa-trash-alt"></i></button>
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
                        </div>
                    </div>
                </div>

            </div> <!-- end container-fluid -->

            <!-- Edit Modal -->
            <?php if ($is_admin): ?>
            <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="editModalLabel"><i class="fas fa-edit me-2 text-primary"></i>Edit Configuration</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form method="POST" action="manage_categories.php">
                            <div class="modal-body row g-3">
                                <input type="hidden" name="action" value="edit_category">
                                <input type="hidden" name="category_id" id="edit_category_id">
                                <input type="hidden" name="list_id" id="edit_list_id">

                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Item Name</label>
                                    <input type="text" name="name" id="edit_cat_name" class="form-control" placeholder="e.g. Smart Watch" required>
                                </div>
                                
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Slug (URL Slug)</label>
                                    <input type="text" name="slug" id="edit_cat_slug" class="form-control" placeholder="e.g. smart-watch" required readonly>
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Short Code (Serial Code)</label>
                                    <input type="text" name="short_name" id="edit_short_name" class="form-control" placeholder="e.g. SW" style="text-transform: uppercase;">
                                </div>
                                
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Icon Class (FontAwesome)</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i id="edit_icon_preview" class="fas fa-tags"></i></span>
                                        <input type="text" name="icon_class" id="edit_icon_class" class="form-control" placeholder="e.g. fas fa-clock">
                                    </div>
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Status</label>
                                    <select name="status" id="edit_status" class="form-select">
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>

                                <div class="col-md-12 my-2">
                                    <label class="form-label fw-semibold d-block">Register As</label>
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
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>

<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var catName = document.getElementById('cat_name');
    var catSlug = document.getElementById('cat_slug');
    var iconClass = document.getElementById('icon_class');
    var iconPreview = document.getElementById('icon-preview');
    
    var editCatName = document.getElementById('edit_cat_name');
    var editCatSlug = document.getElementById('edit_cat_slug');
    var editIconClass = document.getElementById('edit_icon_class');
    var editIconPreview = document.getElementById('edit_icon_preview');
    
    // Auto-slugifier functions
    function slugify(text) {
        return text.toLowerCase()
            .trim()
            .replace(/[^\w\s-]/g, '')
            .replace(/[\s_]+/g, '-')
            .replace(/-+/g, '-');
    }

    if (catName && catSlug) {
        catName.addEventListener('input', function() {
            catSlug.value = slugify(catName.value);
        });
    }
    
    if (iconClass && iconPreview) {
        iconClass.addEventListener('input', function() {
            iconPreview.className = iconClass.value || 'fas fa-tags';
        });
    }

    if (editCatName && editCatSlug) {
        editCatName.addEventListener('input', function() {
            editCatSlug.value = slugify(editCatName.value);
        });
    }

    if (editIconClass && editIconPreview) {
        editIconClass.addEventListener('input', function() {
            editIconPreview.className = editIconClass.value || 'fas fa-tags';
        });
    }

    // Client-side search logic
    var searchInput = document.getElementById('tableSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            var filter = searchInput.value.toLowerCase();
            var rows = document.querySelectorAll('#categoryTable tbody tr');
            rows.forEach(function(row) {
                var text = row.textContent.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        });
    }
});

function openEditModal(catId, listId, name, slug, shortName, iconClass, status, isCat, isLst) {
    document.getElementById('edit_category_id').value = catId || '';
    document.getElementById('edit_list_id').value = listId || '';
    document.getElementById('edit_cat_name').value = name || '';
    document.getElementById('edit_cat_slug').value = slug || '';
    document.getElementById('edit_short_name').value = shortName || '';
    document.getElementById('edit_icon_class').value = iconClass || 'fas fa-tags';
    document.getElementById('edit_icon_preview').className = iconClass || 'fas fa-tags';
    document.getElementById('edit_status').value = status || 'active';
    
    document.getElementById('edit_is_category').checked = isCat;
    document.getElementById('edit_is_list').checked = isLst;
    
    var modalEl = document.getElementById('editModal');
    if (modalEl) {
        var editModal = new bootstrap.Modal(modalEl);
        editModal.show();
    }
}
</script>
</body>
</html>
