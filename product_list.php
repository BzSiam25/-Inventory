<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST' && isset($_POST['add_product'])) {
    $product_name = trim($_POST['product_name']);
    $category = $_POST['category'];
    $tracking_type = trim($_POST['tracking_type'] ?? 'Quantity Only');

    try {
        $stmt = $pdo->prepare("INSERT INTO products (product_name, category, current_stock, tracking_type) VALUES (?, ?, 0, ?)");
        $stmt->execute([$product_name, $category, $tracking_type]);
        $message = "<div class='alert alert-success alert-dismissible fade show'><i class='fas fa-check-circle'></i> Product added successfully!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $message = "<div class='alert alert-danger alert-dismissible fade show'><i class='fas fa-exclamation-triangle'></i> Error: " . $e->getMessage() . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// Dynamic SQL Query Logic Based on Role and Filter
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
$user_branch = $_SESSION['factory_name'] ?? 'HO';

// Fetch dynamic active categories from database
try {
    $cat_stmt = $pdo->query("SELECT id, name, slug FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
    $categories_list = $cat_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $categories_list = [];
}

$filter_branch = $_GET['filter_branch'] ?? '';
$filter_category = $_GET['filter_category'] ?? '';

$where_clauses = [];
$params = [];

if (!empty($filter_category)) {
    $where_clauses[] = "(p.category = ? OR LOWER(p.category) = LOWER(?))";
    $params[] = $filter_category;
    $params[] = $filter_category;
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

if ($is_admin) {
    if (!empty($filter_branch)) {
        $branch_where = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";
        $stmt = $pdo->prepare("SELECT p.id, p.category, p.product_name, p.tracking_type, IFNULL(b.current_stock, 0) as current_stock FROM products p LEFT JOIN branch_stocks b ON p.id = b.product_id AND b.company_name = ? $branch_where ORDER BY p.category ASC, p.product_name ASC");
        $stmt->execute(array_merge([$filter_branch], $params));
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM products p $where_sql ORDER BY p.category ASC, p.product_name ASC");
        $stmt->execute($params);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    // Regular user always sees their own branch stock
    $stmt = $pdo->prepare("SELECT p.id, p.category, p.product_name, p.tracking_type, IFNULL(b.current_stock, 0) as current_stock FROM products p LEFT JOIN branch_stocks b ON p.id = b.product_id AND b.company_name = ? $where_sql ORDER BY p.category ASC, p.product_name ASC");
    $stmt->execute(array_merge([$user_branch], $params));
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product List - Tracking Module</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <style>
        body { 
            background-color: #f6f9fc;
            font-family: 'Roboto', sans-serif; 
            color: #425466;
            min-height: 100vh;
        }
        h1, h2, h3, h4, h5, h6, .section-header {
            font-family: 'Roboto', sans-serif;
            color: #0a2540;
        }
        
        /* Compact Form Elements */
        .form-label { 
            font-weight: 700; 
            color: #425466; 
            font-size: 0.7rem; 
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-bottom: 3px;
        }
        .form-control, .form-select {
            border-radius: 4px;
            border: 1px solid #e6ebf1;
            padding: 5px 10px;
            font-size: 0.85rem;
            color: #0a2540;
            background-color: #ffffff;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(50,50,93,0.02);
            height: 32px;
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: #635bff;
            color: #0a2540;
            box-shadow: 0 0 0 1px #635bff, 0 1px 3px rgba(50,50,93,0.1);
            outline: none;
        }
        
        /* Compact Corporate Button */
        .btn-submit { 
            background: #635bff; 
            color: white; 
            border: none; 
            border-radius: 4px;
            font-weight: 700;
            font-size: 0.85rem;
            padding: 6px 16px;
            transition: all 0.15s ease; 
            box-shadow: 0 2px 4px rgba(50, 50, 93, 0.1);
        }
        .btn-submit:hover { 
            background: #5469d4;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(50, 50, 93, 0.1); 
            color: white; 
        }

        /* Compact Table */
        .table-container { 
            background: #ffffff; 
            border-radius: 6px; 
            box-shadow: 0 5px 15px rgba(50, 50, 93, 0.05);
            padding: 0; 
            margin-bottom: 20px; 
            border: 1px solid #e6ebf1;
            overflow: auto;
        }
        .table { margin-bottom: 0; color: #425466; }
        .bg-light { background-color: #f8fafc !important; }
        .table th { 
            background-color: #f8fafc; 
            color: #0a2540; 
            font-size: 0.65rem; 
            font-weight: 700; 
            text-transform: uppercase; 
            letter-spacing: 0.3px;
            padding: 10px 15px; 
            border-bottom: 1px solid #e6ebf1; 
        }
        .table td { 
            padding: 8px 15px; 
            font-size: 0.85rem; 
            color: #425466; 
            vertical-align: middle; 
            border-bottom: 1px solid #e6ebf1; 
        }
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        
        /* Subtle Compact Badges */
        .badge {
            font-weight: 700;
            padding: 4px 6px;
            border-radius: 3px;
            font-size: 0.65rem;
            text-transform: uppercase;
        }
        .badge-qty { 
            background: #e3fbed; 
            color: #00a650;
        }
        .badge-company { 
            background: #e0e6fd; 
            color: #4c52f8;
        }

        /* Page Title */
        .page-title {
            color: #111827 !important;
            font-size: 1.5rem;
            font-weight: 700;
        }
        .page-title i {
            color: #2563eb;
        }

        /* Modal Overrides */
        .modal-content {
            border: none;
            border-radius: 8px;
            box-shadow: 0 15px 35px rgba(50, 50, 93, 0.2);
        }
        .modal-header {
            background-color: #f8fafc;
            border-bottom: 1px solid #e6ebf1;
            color: #0a2540;
        }
        .modal-title {
            font-weight: 700;
            font-size: 1.05rem;
            color: #0a2540;
        }
        .modal-title i {
            color: #635bff;
        }
        .modal-footer {
            border-top: 1px solid #e6ebf1;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #adbdcc; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #8898aa; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="page-title fw-bold m-0"><i class="fas fa-boxes me-2 text-primary"></i> Product Master List & Inventory</h4>
                
                <div class="d-flex gap-2 align-items-center">
                    <form method="GET" action="product_list.php" class="d-flex gap-2 m-0 align-items-center">
                        <?php if(isset($_SESSION['is_admin']) && $_SESSION['is_admin']): ?>
                        <select name="filter_branch" class="form-select border-primary" onchange="this.form.submit()" style="width: 170px;">
                            <option value="">All Branches</option>
                            <?php
                            $companies = ['HO', 'STML', 'KSML', 'KTL', 'PFL', 'PYDL', 'PRSL', 'PSSL', 'PFS'];
                            $selected_filter = $_GET['filter_branch'] ?? '';
                            foreach($companies as $cmp) {
                                $sel = ($selected_filter == $cmp) ? 'selected' : '';
                                echo "<option value='$cmp' $sel>$cmp</option>";
                            }
                            ?>
                        </select>
                        <?php else: ?>
                        <span class="badge badge-company"><i class="fas fa-building me-1"></i> <?= htmlspecialchars($user_branch) ?></span>
                        <?php endif; ?>

                        <select name="filter_category" class="form-select border-primary" onchange="this.form.submit()" style="width: 170px;">
                            <option value="">All Categories</option>
                            <?php
                            $selected_cat = $_GET['filter_category'] ?? '';
                            foreach($categories_list as $c) {
                                $sel = ($selected_cat === $c['name'] || $selected_cat === strtoupper($c['name']) || $selected_cat === $c['slug']) ? 'selected' : '';
                                echo "<option value='" . htmlspecialchars($c['name']) . "' $sel>" . htmlspecialchars($c['name']) . "</option>";
                            }
                            ?>
                        </select>
                        <?php if(!empty($filter_branch) || !empty($filter_category)): ?>
                        <a href="product_list.php" class="btn btn-sm btn-outline-secondary" title="Reset Filters"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </form>
                    <button class="btn btn-submit text-nowrap" data-bs-toggle="modal" data-bs-target="#addProductModal"><i class="fas fa-plus me-1"></i> Add Product</button>
                </div>
            </div>
            
            <?= $message ?>
            
            <div class="table-container mt-3">
                <table class="table table-hover table-borderless text-center align-middle">
                    <thead class="bg-light">
                        <tr>
                            <th width="10%">Sl. No</th>
                            <th width="15%" class="text-start">Category</th>
                            <th width="35%" class="text-start">Product Name / Model</th>
                            <th width="20%">Tracking Type</th>
                            <th width="20%">Available Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($products) > 0): ?>
                        <?php $sl = 1; foreach ($products as $row): ?>
                        <?php
                        $stock_badge = $row['current_stock'] > 0 ? "<span class='badge badge-qty'>+{$row['current_stock']}</span>" : "<span class='badge' style='background:#ffebe6; color:#de350b;'>Out of Stock (0)</span>";
                        ?>
                        <tr>
                            <td class="text-muted fw-bold"><?= $sl++ ?></td>
                            <td class="text-start"><span class="badge badge-company"><?= htmlspecialchars($row['category'] ?? 'Uncategorized') ?></span></td>
                            <td class="text-start fw-bold text-primary"><?= htmlspecialchars($row['product_name']) ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($row['tracking_type'] ?? 'Quantity Only') ?></span></td>
                            <td><?= $stock_badge ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan='5' class='text-muted py-4'>No products found. Click 'Add Product' to get started.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i> Add New Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-start">
                    <div class="mb-3">
                        <label class="form-label text-primary">Category *</label>
                        <select name="category" class="form-select border-primary" required>
                            <option value="">Select Category...</option>
                            <?php
                            foreach ($categories_list as $cat) {
                                echo "<option value='" . htmlspecialchars($cat['name']) . "'>" . htmlspecialchars($cat['name']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-primary">Product Name / Model *</label>
                        <input type="text" name="product_name" class="form-control border-primary" style="height:40px; font-size:1rem;" placeholder="e.g. HP Probook 440 G8 Core i5" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-primary">Tracking Type *</label>
                        <select name="tracking_type" class="form-select border-primary" required>
                            <option value="Quantity Only">Quantity Only (Consumables)</option>
                            <option value="Serialized Asset">Serialized Asset (IT Assets)</option>
                        </select>
                        <small class="text-muted mt-2 d-block">Initial stock will automatically be set to 0. Use Stock In to add items.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <input type="hidden" name="add_product" value="1">
                    <button type="button" class="btn text-muted fw-bold" style="background:transparent; border:none; box-shadow:none;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-submit px-4">Save Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
