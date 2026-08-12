<?php
require 'config.php';
session_start();

if (isset($_GET['action']) && $_GET['action'] == 'get_employee') {
    header('Content-Type: application/json');
    $emp_id = (int)$_GET['emp_id'];
    try {
        $stmt = $pdo->prepare("SELECT name, designation, department, section, company FROM employee_info WHERE emp_id = ?");
        $stmt->execute([$emp_id]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($emp) {
            echo json_encode(['status' => 'success', 'employee' => $emp]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Employee not found']);
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_tracking_info') {
    header('Content-Type: application/json');
    $product_id = (int)$_GET['product_id'];
    $company_code = trim($_GET['company_code'] ?? 'HO');
    
    $stmt = $pdo->prepare("SELECT tracking_type, category FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($product) {
        $category = $product['category'] ?? '';
        $tracking_type = $product['tracking_type'] ?? 'Quantity Only';
        $table = get_table_for_category($pdo, $category);
        $short_name = get_shortname_for_category($pdo, $category);
        
        $next_serial = 1;
        if ($table) {
            $stmt_s = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM `$table` WHERE company_code = ?");
            $stmt_s->execute([$company_code]);
            $res = $stmt_s->fetch(PDO::FETCH_ASSOC);
            $next_serial = ($res['max_s'] ?? 0) + 1;
        }
        
        echo json_encode([
            'status' => 'success',
            'tracking_type' => $tracking_type,
            'category' => $category,
            'table' => $table,
            'short_name' => $short_name,
            'next_serial' => $next_serial
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Product not found']);
    }
    exit;
}

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

// 1. DATABASE MIGRATION (Silent Execution)
$new_columns = [
    "company_code VARCHAR(100)", "unique_id VARCHAR(100)", "sl_no VARCHAR(100)",
    "product_prd_serial_number VARCHAR(150)", "brand_model VARCHAR(150)", "specification TEXT",
    "prd_serial_number VARCHAR(150)", "sr_date DATE", "consignee_company VARCHAR(150)",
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
    $company_code = $is_admin ? trim($_POST['company_code'] ?? '') : $user_branch;
    $product_id = (int)($_POST['product_id'] ?? 0);
    $brand_model = trim($_POST['brand_model'] ?? '');

    // Dynamic specification extraction
    if (isset($_POST['specification']) && trim($_POST['specification']) !== '') {
        $specification = trim($_POST['specification']);
    } else {
        $spec_parts = [];
        $spec_keys = ['processor', 'ram', 'ssd', 'hdd', 'nv', 'display_size', 'motherboard', 'casing', 'psu', 'graphics_card', 'color_bw', 'toner_cartiage', 'mode', 'channel', 'port_count', 'camera_type'];
        foreach ($spec_keys as $k) {
            if (!empty($_POST[$k])) {
                $spec_parts[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . trim($_POST[$k]);
            }
        }
        $specification = !empty($spec_parts) ? implode(' | ', $spec_parts) : '';
    }

    $quantity = (int)($_POST['quantity'] ?? 1);
    $sr_date = trim($_POST['sr_date'] ?? date('Y-m-d'));
    $consignee_company = trim($_POST['consignee_company'] ?? '');
    $challan_no = trim($_POST['challan_no'] ?? '');
    $purchase_from = trim($_POST['purchase_from'] ?? '');
    $replacement_warranty = trim($_POST['replacement_warranty'] ?? '');
    $service_warranty = trim($_POST['service_warranty'] ?? '');
    $purchase_for_user = trim($_POST['purchase_for_user'] ?? '');
    $purchased_for_user_id = trim($_POST['purchased_for_user_id'] ?? '');
    $purchased_user_designation = trim($_POST['purchased_user_designation'] ?? '');
    $purchased_user_dept = trim($_POST['purchased_user_dept'] ?? '');
    $purchased_user_section = trim($_POST['purchased_user_section'] ?? '');
    $existing_user_company = trim($_POST['existing_user_company'] ?? '');
    $present_status = trim($_POST['present_status'] ?? '');
    $comments = trim($_POST['comments'] ?? '');

    try {
        $pdo->beginTransaction();

        // Fetch product information
        $stmt_p = $pdo->prepare("SELECT tracking_type, category, product_name FROM products WHERE id = ?");
        $stmt_p->execute([$product_id]);
        $product_info = $stmt_p->fetch(PDO::FETCH_ASSOC);
        if (!$product_info) {
            throw new Exception("Master Product not found.");
        }
        $tracking_type = $product_info['tracking_type'] ?? 'Quantity Only';
        $category = $product_info['category'] ?? '';
        $product_name = $product_info['product_name'] ?? '';

        if ($tracking_type === 'Serialized Asset') {
            $table_name = get_table_for_category($pdo, $category);
            if (!$table_name) {
                throw new Exception("No asset table mapped for category: " . htmlspecialchars($category));
            }
            
            // Validate that we have N serial arrays matching quantity
            if (!isset($_POST['prd_serial_number']) || count($_POST['prd_serial_number']) !== $quantity) {
                throw new Exception("Mismatch between quantity and entered serial numbers.");
            }
            
            // Get the first item details for stock_in row
            $unique_id = !empty($_POST['unique_id']) ? trim($_POST['unique_id']) : ($_POST['serial_unique_id'][0] ?? '');
            $sl_no = $_POST['serial_sl_no'][0] ?? '';
            $product_prd_serial_number = $_POST['serial_product_prd_serial_number'][0] ?? '';
            $prd_serial_number = $_POST['prd_serial_number'][0] ?? '';
            
            if ($quantity > 1) {
                $comments_with_audit = "[Multi-Asset Stock In of $quantity items. First item shown here. All assets created in $table_name] " . $comments;
            } else {
                $comments_with_audit = $comments;
            }
        } else {
            // Quantity Only
            $unique_id = isset($_POST['unique_id']) ? trim($_POST['unique_id']) : '';
            $sl_no = isset($_POST['sl_no']) ? trim($_POST['sl_no']) : '';
            $product_prd_serial_number = isset($_POST['product_prd_serial_number']) ? trim($_POST['product_prd_serial_number']) : '';
            $prd_serial_number = isset($_POST['prd_serial_number']) ? trim($_POST['prd_serial_number']) : '';
            $comments_with_audit = $comments;
        }

        $sql_insert = "INSERT INTO stock_in (
            company_code, unique_id, sl_no, product_prd_serial_number, product_id, 
            brand_model, specification, prd_serial_number, quantity, sr_date, 
            consignee_company, challan_no, purchase_from, replacement_warranty, 
            service_warranty, purchase_for_user, purchased_for_user_id, 
            purchased_user_designation, purchased_user_dept, purchased_user_section, existing_user_company, 
            present_status, comments
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )";
        
        $stmt = $pdo->prepare($sql_insert);
        $stmt->execute([
            $company_code, $unique_id, $sl_no, $product_prd_serial_number, $product_id, 
            $brand_model, $specification, $prd_serial_number, $quantity, $sr_date, 
            $consignee_company, $challan_no, $purchase_from, $replacement_warranty, 
            $service_warranty, $purchase_for_user, $purchased_for_user_id, 
            $purchased_user_designation, $purchased_user_dept, $purchased_user_section, $existing_user_company, 
            $present_status, $comments_with_audit
        ]);
        $stock_in_id = $pdo->lastInsertId();

        $stmt_master = $pdo->prepare("UPDATE products SET current_stock = current_stock + ? WHERE id = ?");
        $stmt_master->execute([$quantity, $product_id]);

        $stmt_branch = $pdo->prepare("INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE current_stock = current_stock + ?");
        $stmt_branch->execute([$product_id, $company_code, $quantity, $quantity]);

        if ($tracking_type === 'Serialized Asset') {
            for ($i = 0; $i < $quantity; $i++) {
                $asset_data = [
                    'company_code' => $company_code,
                    'unique_id' => $_POST['serial_unique_id'][$i] ?? '',
                    'sl_no' => $_POST['serial_sl_no'][$i] ?? '',
                    'product_prd_serial_number' => $_POST['serial_product_prd_serial_number'][$i] ?? '',
                    'prd_serial_number' => $_POST['prd_serial_number'][$i] ?? '',
                    'brand_model' => $brand_model,
                    'specification' => $specification,
                    'sr_date' => $sr_date,
                    'purchase_from' => $purchase_from,
                    'replacement_warranty' => $replacement_warranty,
                    'service_warranty' => $service_warranty,
                    'purchase_for_user' => $purchase_for_user,
                    'purchased_for_user_id' => $purchased_for_user_id,
                    'purchased_user_designation' => $purchased_user_designation,
                    'purchased_user_dept' => $purchased_user_dept,
                    'present_status' => $present_status,
                    'comments' => $comments,
                    'item_name' => $product_name,
                    'product_id' => $product_id
                ];
                insert_asset_record($pdo, $table_name, $asset_data, $_SESSION['emp_id'] ?? 0);
            }
        }

        // 5. Secure File Uploads for Procurement Documents
        $uploaded_paths = [];
        if (isset($_FILES['document_file']) && is_array($_FILES['document_file']['name']) && !empty($stock_in_id)) {
            $file_count = count($_FILES['document_file']['name']);
            define('MAX_DOC_FILE_SIZE', 20 * 1024 * 1024); // 20 MB configurable limit
            
            for ($k = 0; $k < $file_count; $k++) {
                $error = $_FILES['document_file']['error'][$k];
                if ($error === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($error !== UPLOAD_ERR_OK) {
                    throw new Exception("Error uploading file: code " . $error);
                }
                
                $original_name = $_FILES['document_file']['name'][$k];
                $tmp_name = $_FILES['document_file']['tmp_name'][$k];
                $mime_type = $_FILES['document_file']['type'][$k];
                $file_size = $_FILES['document_file']['size'][$k];
                $doc_type = $_POST['document_type'][$k] ?? 'Other';
                $remarks = $_POST['document_remarks'][$k] ?? '';
                
                // Validate size
                if ($file_size > MAX_DOC_FILE_SIZE) {
                    throw new Exception("File size for '$original_name' exceeds the maximum limit of 20MB.");
                }
                
                // Validate extension
                $file_ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
                $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png'];
                if (!in_array($file_ext, $allowed_exts)) {
                    throw new Exception("File type '$file_ext' is not allowed. Only PDF, JPG, JPEG, PNG are permitted.");
                }
                
                // Validate MIME type securely
                $allowed_mimes = ['application/pdf', 'image/jpeg', 'image/png'];
                $real_mime = $mime_type;
                if (function_exists('finfo_open')) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo !== false) {
                        $real_mime = finfo_file($finfo, $tmp_name);
                    }
                }
                if (!in_array($real_mime, $allowed_mimes)) {
                    throw new Exception("MIME type '$real_mime' for '$original_name' is not allowed.");
                }
                
                // Prevent Directory Traversal in filename
                $original_name_clean = basename($original_name);
                
                // Generate secure unique filename: COMPANY_STOCKIN_YYYYMMDD_HHMMSS_RANDHEX.ext
                $random_hex = strtoupper(bin2hex(random_bytes(3)));
                $stored_name = $company_code . '_STOCKIN_' . date('Ymd_His') . '_' . $random_hex . '.' . $file_ext;
                
                // Dynamic secure path directory
                $year_folder = date('Y');
                $month_folder = date('m');
                $rel_path = "uploads/stock_documents/$year_folder/$month_folder/$company_code/";
                $upload_dir = __DIR__ . '/' . $rel_path;
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $dest_path = $upload_dir . $stored_name;
                
                if (!move_uploaded_file($tmp_name, $dest_path)) {
                    throw new Exception("Failed to save uploaded file '$original_name'.");
                }
                $uploaded_paths[] = $dest_path;
                
                // Insert into stock_in_documents table
                $sql_doc = "INSERT INTO stock_in_documents (
                    stock_in_id, document_type, original_file_name, stored_file_name,
                    file_extension, mime_type, file_size, file_path, uploaded_by, status, remarks
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?
                )";
                $stmt_doc = $pdo->prepare($sql_doc);
                $stmt_doc->execute([
                    $stock_in_id, $doc_type, $original_name_clean, $stored_name,
                    $file_ext, $real_mime, $file_size, $rel_path . $stored_name,
                    $_SESSION['emp_id'] ?? 'unknown', $remarks
                ]);
            }
        }

        $pdo->commit();

        require_once 'notification_helper.php';
        create_notification(
            $pdo,
            'Stock In',
            'Stock In Completed',
            "Received {$quantity} unit(s) into {$company_code} inventory",
            'ID #' . $stock_in_id,
            'Stock In',
            $stock_in_id,
            $_SESSION['emp_id'] ?? 'Admin User',
            'product_list.php'
        );

        $message = "<div class='alert alert-success'><i class='fas fa-check-circle'></i> Massive Stock In entry recorded successfully for <b>$company_code</b>!</div>";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        // Clean up uploaded files to prevent orphans on transaction rollback
        if (isset($uploaded_paths) && is_array($uploaded_paths)) {
            foreach ($uploaded_paths as $path) {
                if (file_exists($path)) {
                    @unlink($path);
                }
            }
        }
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
            color: #111827 !important;
            font-size: 1.5rem;
            font-weight: 700;
        }
        .page-title i {
            color: #2563eb;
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
    
        <form method="POST" action="" enctype="multipart/form-data">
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
                            <select name="product_id" id="product_id" class="form-select border-primary" required>
                                <option value="">Select Product...</option>
                                <?php
                                $products_stmt = $pdo->query("SELECT id, product_name, current_stock, tracking_type, category FROM products ORDER BY product_name ASC");
                                while ($row = $products_stmt->fetch(PDO::FETCH_ASSOC)): 
                                ?>
                                    <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['product_name']) ?> (Stock: <?= $row['current_stock'] ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-primary">Unique Code *</label>
                            <select name="unique_id" id="unique_id" class="form-select border-primary text-center fw-bold" required>
                                <option value="">Select Code...</option>
                                <?php
                                $list_stmt = $pdo->query("SELECT item_name, short_name FROM list ORDER BY short_name ASC");
                                while ($l_row = $list_stmt->fetch(PDO::FETCH_ASSOC)):
                                ?>
                                    <option value="<?= htmlspecialchars($l_row['short_name']) ?>"><?= htmlspecialchars($l_row['short_name']) ?> (<?= htmlspecialchars($l_row['item_name']) ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-primary">Quantity *</label>
                            <input type="number" name="quantity" id="quantity" class="form-control border-primary" min="1" value="1" required>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Dynamic Category Specification Section -->
            <div class="section-card" id="spec-section-card">
                <div class="section-header text-primary" style="background-color: #f8fafc;">
                    <i class="fas fa-microchip me-2"></i> Asset Specifications
                    <span id="spec-category-badge" class="badge bg-secondary ms-2" style="font-size: 0.75rem;">General Asset</span>
                </div>
                <div class="section-body">
                    <div class="row g-2" id="dynamic-spec-container">
                        <div class="col-md-4">
                            <label class="form-label text-primary">Brand / Model *</label>
                            <input type="text" name="brand_model" id="brand_model" class="form-control border-primary" placeholder="Enter Brand / Model" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Specification</label>
                            <input type="text" name="specification" class="form-control" placeholder="General Specification">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Serial & Tracking Numbers -->
            <div class="section-card" id="serial-section-card" style="display: none;">
                <div class="section-header"><i class="fas fa-barcode me-2"></i> 2. Serial & Tracking Numbers</div>
                <div class="section-body" id="serial-section-body">
                    <!-- Dynamic Serial Rows will be rendered here for Serialized Assets -->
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
                        <div class="col-md-3">
                            <label class="form-label">User Section</label>
                            <input type="text" name="purchased_user_section" class="form-control" placeholder="e.g. Software / Network">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Existing User Company</label>
                            <input type="text" name="existing_user_company" class="form-control" placeholder="e.g. HO">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Present Status</label>
                            <select name="present_status" class="form-select">
                                <option value="In Stock">In Stock</option>
                                <option value="Assigned">Assigned</option>
                                <option value="Damaged">Damaged</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Comments</label>
                            <input type="text" name="comments" class="form-control" placeholder="Any additional notes...">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 5: Procurement Documents -->
            <div class="section-card">
                <div class="section-header"><i class="fas fa-file-alt me-2"></i> 5. Procurement Documents</div>
                <div class="section-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle text-center" id="documents-table" style="font-size: 0.85rem; margin-bottom: 0;">
                            <thead class="table-light">
                                <tr>
                                    <th width="25%">Document Type *</th>
                                    <th width="35%">Document Upload *</th>
                                    <th width="35%">Remarks</th>
                                    <th width="5%">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="document-row">
                                    <td>
                                        <select name="document_type[]" class="form-select form-select-sm" required>
                                            <option value="Challan">Supplier Challan</option>
                                            <option value="Invoice">Purchase Invoice</option>
                                            <option value="Warranty">Warranty Card</option>
                                            <option value="Purchase Order">Purchase Order</option>
                                            <option value="Delivery Note">Delivery Note</option>
                                            <option value="Other">Other</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="file" name="document_file[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                                    </td>
                                    <td>
                                        <input type="text" name="document_remarks[]" class="form-control form-control-sm" placeholder="Optional notes">
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-doc-row"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-2 text-start">
                        <button type="button" class="btn btn-sm btn-submit px-3 py-1" id="add-doc-row" style="background:#635bff;"><i class="fas fa-plus me-1"></i> Add Another Document</button>
                    </div>
                    <div class="mt-3 text-muted text-start" style="font-size: 0.75rem;">
                        <i class="fas fa-info-circle me-1"></i> <strong>Supported File Types:</strong> PDF, JPG, JPEG, PNG | <strong>Maximum File Size:</strong> 20 MB per file.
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
<script>
$(document).ready(function() {
    function updateSerialFields() {
        var productId = $('#product_id').val();
        var quantity = parseInt($('#quantity').val()) || 1;
        var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
        
        if (!productId) {
            $('#serial-section-card').hide();
            return;
        }
        
        $.ajax({
            url: 'stock_in.php',
            type: 'GET',
            data: {
                action: 'get_tracking_info',
                product_id: productId,
                company_code: companyCode
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    var shortName = response.short_name || '';
                    var currentProduct = $('#product_id').val();
                    if (!$('#unique_id').val() || $('#product_id').data('prev_product') !== currentProduct) {
                        $('#unique_id').val(shortName);
                    }
                    $('#product_id').data('prev_product', currentProduct);
                    
                    var activeUniqueCode = $('#unique_id').val() || shortName;

                    if (response.tracking_type === 'Serialized Asset') {
                        $('#serial-section-card').show();
                        var html = '<div class="table-responsive"><table class="table table-bordered table-sm align-middle text-center" style="font-size: 0.85rem;">' +
                            '<thead class="table-light"><tr>' +
                            '<th width="5%">#</th>' +
                            '<th width="20%">Unique ID (Short Code)</th>' +
                            '<th width="15%">SL No</th>' +
                            '<th width="30%">Product Serial (Company Tag)</th>' +
                            '<th width="30%">Manufacturer Serial (Hardware S/N) *</th>' +
                            '</tr></thead><tbody>';
                        
                        var nextSerial = parseInt(response.next_serial);
                        
                        for (var i = 0; i < quantity; i++) {
                            var slNo = nextSerial + i;
                            var prodSerial = companyCode + '-' + activeUniqueCode + '-' + slNo;
                            html += '<tr>' +
                                '<td>' + (i + 1) + '</td>' +
                                '<td><input type="text" name="serial_unique_id[]" class="form-control form-control-sm text-center unique-id-input" value="' + activeUniqueCode + '" required></td>' +
                                '<td><input type="number" name="serial_sl_no[]" class="form-control form-control-sm text-center sl-no-input" value="' + slNo + '" required></td>' +
                                '<td><input type="text" name="serial_product_prd_serial_number[]" class="form-control form-control-sm text-center prod-serial-input" value="' + prodSerial + '" readonly required></td>' +
                                '<td><input type="text" name="prd_serial_number[]" class="form-control form-control-sm mfg-serial-input" placeholder="Enter hardware S/N" required></td>' +
                                '</tr>';
                        }
                        
                        html += '</tbody></table></div>';
                        $('#serial-section-body').html(html);
                    } else {
                        // Quantity Only
                        $('#serial-section-card').hide();
                        $('#serial-section-body').empty();
                    }
                }
            }
        });
    }
    
    // Listen for changes
    function updateCategorySpecFields() {
        var productId = $('#product_id').val();
        var uniqueId = $('#unique_id').val();
        
        if (!productId && !uniqueId) return;

        $.ajax({
            url: 'get_category_spec_fields.php',
            type: 'GET',
            data: {
                product_id: productId,
                unique_id: uniqueId
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success' && response.html) {
                    $('#dynamic-spec-container').html(response.html);
                    if (response.category) {
                        $('#spec-category-badge').text(response.category.toUpperCase()).removeClass('bg-secondary').addClass('bg-primary');
                    }
                }
            }
        });
    }

    $('#product_id').on('change', function() {
        updateSerialFields();
        updateCategorySpecFields();
    });
    $('#quantity').on('input change', updateSerialFields);
    $('select[name="company_code"]').on('change', updateSerialFields);
    
    // Synchronize Section 1 Unique Code dropdown with Serial Table Unique IDs & Dynamic Specs
    $(document).on('change input', '#unique_id', function() {
        updateCategorySpecFields();
        var newCode = $(this).val().trim();
        $('.unique-id-input').val(newCode);
        $('.unique-id-input').each(function() {
            var row = $(this).closest('tr');
            var slNo = row.find('.sl-no-input').val();
            var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
            row.find('.prod-serial-input').val(companyCode + '-' + newCode + '-' + slNo);
        });
    });

    // Live update of product serial tag if unique id or sl no is changed manually in table row
    $(document).on('input', '.unique-id-input, .sl-no-input', function() {
        var row = $(this).closest('tr');
        var shortName = row.find('.unique-id-input').val();
        var slNo = row.find('.sl-no-input').val();
        var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
        row.find('.prod-serial-input').val(companyCode + '-' + shortName + '-' + slNo);
    });

    // Prevent Enter key from submitting form inside input fields
    $(document).on('keydown', 'form input:not([type="submit"]):not([type="button"])', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            if ($(this).attr('name') === 'purchased_for_user_id') {
                $(this).trigger('change');
            }
            return false;
        }
    });

    // Auto-fill user details when Purchased For User ID changes
    $('input[name="purchased_for_user_id"]').on('input change', function() {
        var empId = $(this).val().trim();
        if (empId === '') {
            return;
        }
        $.ajax({
            url: 'stock_in.php',
            type: 'GET',
            data: { action: 'get_employee', emp_id: empId },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success' && response.employee) {
                    var emp = response.employee;
                    $('input[name="purchase_for_user"]').val(emp.name || '');
                    $('input[name="purchased_user_designation"]').val(emp.designation || '');
                    $('input[name="purchased_user_dept"]').val(emp.department || '');
                    $('input[name="purchased_user_section"]').val(emp.section || '');
                    $('input[name="existing_user_company"]').val(emp.company || '');
                }
            }
        });
    });

    // Add document row
    $('#add-doc-row').on('click', function() {
        var row = '<tr class="document-row">' +
            '<td>' +
            '<select name="document_type[]" class="form-select form-select-sm" required>' +
            '<option value="Challan">Supplier Challan</option>' +
            '<option value="Invoice">Purchase Invoice</option>' +
            '<option value="Warranty">Warranty Card</option>' +
            '<option value="Purchase Order">Purchase Order</option>' +
            '<option value="Delivery Note">Delivery Note</option>' +
            '<option value="Other">Other</option>' +
            '</select>' +
            '</td>' +
            '<td>' +
            '<input type="file" name="document_file[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>' +
            '</td>' +
            '<td>' +
            '<input type="text" name="document_remarks[]" class="form-control form-control-sm" placeholder="Optional notes">' +
            '</td>' +
            '<td>' +
            '<button type="button" class="btn btn-sm btn-outline-danger remove-doc-row"><i class="fas fa-trash"></i></button>' +
            '</td>' +
            '</tr>';
        $('#documents-table tbody').append(row);
    });

    // Remove document row
    $(document).on('click', '.remove-doc-row', function() {
        if ($('#documents-table tbody tr').length > 1) {
            $(this).closest('tr').remove();
        } else {
            var row = $(this).closest('tr');
            row.find('select').val('Challan');
            row.find('input[type="file"]').val('');
            row.find('input[type="text"]').val('');
        }
    });
});
</script>
</body>
</html>
