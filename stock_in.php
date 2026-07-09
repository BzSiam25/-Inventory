<?php
require 'config.php';
session_start();

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

// 1. DATABASE MIGRATION (Silent Execution)
$new_columns = [
    "company_code VARCHAR(100)", "unique_id VARCHAR(100)", "sl_no VARCHAR(100)",
    "product_serial_number VARCHAR(150)", "brand_model VARCHAR(150)", "specification TEXT",
    "serial_number VARCHAR(150)", "sr_date DATE", "consignee_company VARCHAR(150)",
    "challan_no VARCHAR(100)", "purchase_from VARCHAR(150)", "replacement_warranty VARCHAR(100)",
    "service_warranty VARCHAR(100)", "purchase_for_user VARCHAR(150)", "purchased_for_user_id VARCHAR(100)",
    "purchased_user_designation VARCHAR(150)", "purchased_user_dept VARCHAR(150)",
    "existing_user_company VARCHAR(150)", "present_status VARCHAR(100)", "comments TEXT"
];

foreach ($new_columns as $col) {
    $col_name = explode(" ", $col)[0];
    try {
        $pdo->exec("ALTER TABLE stock_in ADD COLUMN IF NOT EXISTS $col");
    } catch (PDOException $e) { }
}

$old_columns = ['in_date', 'supplier', 'invoice_no', 'remarks', 'company_name'];
foreach ($old_columns as $old_col) {
    try {
        $pdo->exec("ALTER TABLE stock_in DROP COLUMN IF EXISTS $old_col");
    } catch (PDOException $e) { }
}

$message = '';

// 2. HANDLE NEW FORM SUBMISSION
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_stock_in'])) {
    $company_code = $is_admin ? trim($_POST['company_code']) : $user_branch;
    $unique_id = trim($_POST['unique_id']);
    $sl_no = trim($_POST['sl_no']);
    $product_serial_number = trim($_POST['product_serial_number']);
    $product_id = (int)$_POST['product_id'];
    $brand_model = trim($_POST['brand_model']);
    $specification = trim($_POST['specification']);
    $serial_number = trim($_POST['serial_number']);
    $quantity = (int)$_POST['quantity'];
    $sr_date = trim($_POST['sr_date']);
    $consignee_company = trim($_POST['consignee_company']);
    $challan_no = trim($_POST['challan_no']);
    $purchase_from = trim($_POST['purchase_from']);
    $replacement_warranty = trim($_POST['replacement_warranty']);
    $service_warranty = trim($_POST['service_warranty']);
    $purchase_for_user = trim($_POST['purchase_for_user']);
    $purchased_for_user_id = trim($_POST['purchased_for_user_id']);
    $purchased_user_designation = trim($_POST['purchased_user_designation']);
    $purchased_user_dept = trim($_POST['purchased_user_dept']);
    $existing_user_company = trim($_POST['existing_user_company']);
    $present_status = trim($_POST['present_status']);
    $comments = trim($_POST['comments']);

    try {
        $pdo->beginTransaction();

        $sql_insert = "INSERT INTO stock_in (
            company_code, unique_id, sl_no, product_serial_number, product_id, 
            brand_model, specification, serial_number, quantity, sr_date, 
            consignee_company, challan_no, purchase_from, replacement_warranty, 
            service_warranty, purchase_for_user, purchased_for_user_id, 
            purchased_user_designation, purchased_user_dept, existing_user_company, 
            present_status, comments
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )";
        
        $stmt = $pdo->prepare($sql_insert);
        $stmt->execute([
            $company_code, $unique_id, $sl_no, $product_serial_number, $product_id, 
            $brand_model, $specification, $serial_number, $quantity, $sr_date, 
            $consignee_company, $challan_no, $purchase_from, $replacement_warranty, 
            $service_warranty, $purchase_for_user, $purchased_for_user_id, 
            $purchased_user_designation, $purchased_user_dept, $existing_user_company, 
            $present_status, $comments
        ]);

        $stmt_master = $pdo->prepare("UPDATE products SET current_stock = current_stock + ? WHERE id = ?");
        $stmt_master->execute([$quantity, $product_id]);

        $stmt_branch = $pdo->prepare("INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE current_stock = current_stock + ?");
        $stmt_branch->execute([$product_id, $company_code, $quantity, $quantity]);

        $pdo->commit();
        $message = "<div class='alert alert-success'><i class='fas fa-check-circle'></i> Massive Stock In entry recorded successfully for <b>$company_code</b>!</div>";
    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = "<div class='alert alert-danger alert-dismissible fade show'><i class='fas fa-exclamation-triangle'></i> Error: " . $e->getMessage() . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

$products_result = $pdo->query("SELECT id, product_name, current_stock FROM products ORDER BY product_name ASC");

// Fetch dynamic category counts for the bottom dashboard
$dash_counts = [];
try {
    $dash_query = $pdo->query("SELECT category, SUM(current_stock) as total_stock FROM products GROUP BY category");
    if ($dash_query) {
        while ($row = $dash_query->fetch(PDO::FETCH_ASSOC)) {
            $cat = strtoupper(trim($row['category']));
            $dash_counts[$cat] = $row['total_stock'] ?? 0;
        }
    }
} catch (PDOException $e) {}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Detailed Asset Stock In</title>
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
        
        /* Compact SAAS Cards */
        .section-card {
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(50, 50, 93, 0.05), 0 2px 5px rgba(0, 0, 0, 0.05);
            margin-bottom: 12px;
            border: 1px solid #e6ebf1;
            overflow: hidden;
            transition: all 0.2s ease;
        }
        
        .section-header {
            background-color: #f8fafc;
            padding: 10px 15px 8px 15px;
            color: #0a2540; 
            font-weight: 700;
            font-size: 0.95rem;
            border-bottom: 1px solid #e6ebf1;
            display: flex;
            align-items: center;
        }
        .section-header i {
            color: #635bff;
            margin-right: 10px !important;
            font-size: 0.95rem;
        }
        .section-body {
            padding: 12px 15px;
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
        .form-control::placeholder {
            color: #adbdcc;
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: #635bff;
            color: #0a2540;
            box-shadow: 0 0 0 1px #635bff, 0 1px 3px rgba(50,50,93,0.1);
            outline: none;
        }
        
        /* Accents */
        .border-danger { border-color: #ff2c55 !important; }
        .text-danger { color: #ff2c55 !important; }
        .border-success { border-color: #00d924 !important; }
        .text-success { color: #00d924 !important; }
        .border-primary { border-color: #635bff !important; }
        .text-primary { color: #635bff !important; }
        
        /* Compact Corporate Button */
        .btn-purple { 
            background: #0f172a; 
            color: white; 
            border: none; 
            border-radius: 8px;
            font-weight: bold;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: all 0.15s ease; 
            box-shadow: 0 2px 4px rgba(50, 50, 93, 0.1);
        }
        .btn-purple:hover { 
            background: #360a38;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(50, 50, 93, 0.1); 
            color: white; 
        }
        .btn-outline-purple {
            transition: all 0.2s ease;
        }
        .btn-outline-purple:hover {
            background: #0f172a !important;
            color: white !important;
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
        .bg-light { background-color: #f6f9fc !important; }
        .table th { 
            background-color: #f6f9fc; 
            color: #0a2540; 
            font-size: 0.65rem; 
            font-weight: 700; 
            text-transform: uppercase; 
            letter-spacing: 0.3px;
            padding: 8px 12px; 
            border-bottom: 1px solid #e6ebf1; 
        }
        .table td { 
            padding: 6px 12px; 
            font-size: 0.8rem; 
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
            color: #0a2540 !important;
            font-size: 1.3rem;
            font-weight: 700;
        }
        .page-title i {
            color: #635bff;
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
    
    <h4 class="mb-4 page-title fw-bold"><i class="fas fa-cubes me-2 text-primary"></i> Detailed Asset Stock In</h4>
    <?= $message ?>
    
        <form method="POST" action="">
            <!-- Section 1 -->
            <div class="section-card">
                <div class="section-header"><i class="fas fa-info-circle me-2"></i> 1. Basic & Identity Information</div>
                <div class="section-body">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <?php if($is_admin): ?>
                                <label class="form-label text-danger">Company Code *</label>
                                <select name="company_code" class="form-select border-danger" required>
                                    <option value="">-- Select Company --</option>
                                    <?php
                                    $companies = ['HO', 'STML', 'KSML', 'KTL', 'PFL', 'PYDL', 'PRSL', 'PSSL', 'PFS'];
                                    foreach($companies as $cmp) echo "<option value='$cmp'>$cmp</option>";
                                    ?>
                                </select>
                            <?php else: ?>
                                <label class="form-label text-success">Company Code (Auto)</label>
                                <input type="text" class="form-control border-success" value="<?= htmlspecialchars($user_branch) ?>" disabled>
                                <input type="hidden" name="company_code" value="<?= htmlspecialchars($user_branch) ?>">
                            <?php endif; ?>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-primary">Master Product *</label>
                            <select name="product_id" class="form-select border-primary" required>
                                <option value="">Select Product...</option>
                                <?php while ($row = $products_result->fetch(PDO::FETCH_ASSOC)): ?>
                                    <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['product_name']) ?> (Stock: <?= $row['current_stock'] ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Brand/Model</label>
                            <input type="text" name="brand_model" class="form-control" placeholder="e.g. Dell Latitude 3420">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-primary">Quantity *</label>
                            <input type="number" name="quantity" class="form-control border-primary" min="1" value="1" required>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Specification</label>
                            <input type="text" name="specification" class="form-control">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2 -->
            <div class="section-card">
                <div class="section-header"><i class="fas fa-barcode me-2"></i> 2. Serial & Tracking Numbers</div>
                <div class="section-body">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label">Unique ID</label>
                            <input type="text" name="unique_id" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Serial No. (SL)</label>
                            <input type="text" name="sl_no" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Product Serial No.</label>
                            <input type="text" name="product_serial_number" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Serial Number</label>
                            <input type="text" name="serial_number" class="form-control" placeholder="Hardware S/N">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3 -->
            <div class="section-card">
                <div class="section-header"><i class="fas fa-file-invoice-dollar me-2"></i> 3. Purchase & Warranty Details</div>
                <div class="section-body">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label text-primary">SR Date *</label>
                            <input type="date" name="sr_date" class="form-control border-primary" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Consignee Company</label>
                            <input type="text" name="consignee_company" class="form-control" placeholder="Delivered to">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Challan / Invoice No.</label>
                            <input type="text" name="challan_no" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Purchase From</label>
                            <input type="text" name="purchase_from" class="form-control" placeholder="Vendor Name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Replacement Warranty</label>
                            <input type="text" name="replacement_warranty" class="form-control" placeholder="e.g. 1 Year">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Service Warranty</label>
                            <input type="text" name="service_warranty" class="form-control" placeholder="e.g. 2 Years">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4 -->
            <div class="section-card">
                <div class="section-header"><i class="fas fa-user-check me-2"></i> 4. Assignment & Status</div>
                <div class="section-body">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label">Purchase For User</label>
                            <input type="text" name="purchase_for_user" class="form-control" placeholder="Employee Name">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Purchased For User ID</label>
                            <input type="text" name="purchased_for_user_id" class="form-control" placeholder="Emp ID">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">User Designation</label>
                            <input type="text" name="purchased_user_designation" class="form-control" placeholder="e.g. Executive">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">User Department</label>
                            <input type="text" name="purchased_user_dept" class="form-control" placeholder="e.g. IT">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Existing User Company</label>
                            <input type="text" name="existing_user_company" class="form-control" placeholder="e.g. HO">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Present Status</label>
                            <select name="present_status" class="form-select">
                                <option value="In Stock">In Stock</option>
                                <option value="Assigned">Assigned</option>
                                <option value="Damaged">Damaged</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Comments</label>
                            <input type="text" name="comments" class="form-control" placeholder="Any additional notes...">
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row mt-4 mb-5">
                <div class="col-12 text-end">
                    <a href="view_stock_in.php" class="btn btn-outline-purple px-4 py-2 me-2 shadow-sm" style="border-radius: 8px; font-weight: bold; border: 2px solid #0f172a; color: #0f172a; background: transparent; font-size: 14px; text-transform: uppercase; letter-spacing: 1px;"><i class="fas fa-table me-2"></i> View Stock In</a>
                    <button type="submit" name="submit_stock_in" class="btn btn-purple px-5 py-2"><i class="fas fa-save"></i> Save Complete Entry</button>
                </div>
            </div>
        </form>

        <style>
        .dash-card { border: 1px solid #7a4b94; border-radius: 8px; padding: 15px; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,0.02); transition: 0.3s; height: 100%; }
        .dash-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(15, 23, 42, 0.1); }
        .dash-title { font-size: 11px; font-weight: 800; color: #0f172a; text-transform: uppercase; }
        .dash-icon { color: #a58ebb; font-size: 16px; }
        .dash-count { font-size: 26px; font-weight: bold; color: #0f172a; margin-top: 10px; }
        </style>

        <h6 class="fw-bold mt-5 mb-3" style="color: #0f172a; text-transform: uppercase; font-size: 13px; letter-spacing: 1px;"><i class="fas fa-chart-pie me-2"></i> Real-Time Live Stock Overview</h6>
        <div class="row g-3 mb-5">
        <?php
        $categories = [
            'SERVER' => 'fa-server', 'LAPTOP' => 'fa-laptop', 'DESKTOP' => 'fa-desktop',
            'PRINTER' => 'fa-print', 'SCANNER' => 'fa-qrcode', 'ROUTER-AP' => 'fa-wifi',
            'SWITCH' => 'fa-exchange-alt', 'CCTV' => 'fa-video', 'DVR-NVR' => 'fa-camera',
            'PROJECTOR' => 'fa-film', 'PABX' => 'fa-phone', 'ATTENDANCE' => 'fa-fingerprint'
        ];
        foreach($categories as $cat_name => $icon):
            $count = isset($dash_counts[$cat_name]) ? $dash_counts[$cat_name] : 0;
        ?>
        <div class="col-md-2 col-sm-4 col-6">
            <div class="dash-card">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="dash-title"><?= htmlspecialchars($cat_name) ?></span>
                    <i class="fas <?= htmlspecialchars($icon) ?> dash-icon"></i>
                </div>
                <div class="dash-count"><?= number_format($count) ?></div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>


    </div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
