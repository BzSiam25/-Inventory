<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';

$search_id = isset($_GET['search_id']) ? trim($_GET['search_id']) : '';

$beneficiary_info = null;
$all_requisitions = [];
$total_count = 0;
$product_count = 0;
$email_count = 0;

if (!empty($search_id)) {
    // 1. Attempt to fetch Beneficiary Info from employee_info
    try {
        $stmt_emp = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ? LIMIT 1");
        $stmt_emp->execute([$search_id]);
        $beneficiary_info = $stmt_emp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    // 2. Fetch Product Requisitions matching search_id in child table OR legacy table
    try {
        $sql_prod = "SELECT pr.*, 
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
        $stmt_prod = $pdo->prepare($sql_prod);
        $stmt_prod->execute([':id' => $search_id]);
        $product_requisitions = $stmt_prod->fetchAll(PDO::FETCH_ASSOC);

        // Fetch beneficiaries for each product requisition
        $stmt_b_list = $pdo->prepare("SELECT * FROM requisition_beneficiaries WHERE requisition_id = ? ORDER BY id ASC");

        foreach ($product_requisitions as $p) {
            $req_id = $p['requisition_id'];
            $stmt_b_list->execute([$req_id]);
            $b_rows = $stmt_b_list->fetchAll(PDO::FETCH_ASSOC);

            $b_summary_items = [];
            if (!empty($b_rows)) {
                foreach ($b_rows as $b_item) {
                    $b_summary_items[] = [
                        'name' => $b_item['beneficiary_name'],
                        'emp_id' => $b_item['beneficiary_emp_id'],
                        'designation' => $b_item['beneficiary_designation'] ?? 'N/A'
                    ];
                }
            } else {
                // Fallback to legacy fields
                $b_name = !empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? '');
                $b_emp = !empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? '');
                $b_desig = !empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? '');
                $b_summary_items[] = [
                    'name' => $b_name,
                    'emp_id' => $b_emp,
                    'designation' => $b_desig
                ];
            }

            $primary_b_name = !empty($b_rows[0]['beneficiary_name']) ? $b_rows[0]['beneficiary_name'] : (!empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? ''));
            $primary_b_emp = !empty($b_rows[0]['beneficiary_emp_id']) ? $b_rows[0]['beneficiary_emp_id'] : (!empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? ''));
            $primary_b_desig = !empty($b_rows[0]['beneficiary_designation']) ? $b_rows[0]['beneficiary_designation'] : (!empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? ''));
            $primary_b_dept = !empty($b_rows[0]['beneficiary_dept']) ? $b_rows[0]['beneficiary_dept'] : (!empty($p['beneficiary_dept']) ? $p['beneficiary_dept'] : ($p['dept'] ?? ''));
            $primary_b_sec = !empty($b_rows[0]['beneficiary_section']) ? $b_rows[0]['beneficiary_section'] : (!empty($p['beneficiary_section']) ? $p['beneficiary_section'] : ($p['section'] ?? ''));

            $all_requisitions[] = [
                'type' => 'Product Requisition',
                'requisition_id' => $p['requisition_id'],
                'req_date' => $p['req_date'],
                'beneficiary_name' => $primary_b_name,
                'beneficiary_emp_id' => $primary_b_emp,
                'beneficiary_designation' => $primary_b_desig,
                'beneficiary_dept' => $primary_b_dept,
                'beneficiary_section' => $primary_b_sec,
                'beneficiaries_list' => $b_summary_items,
                'details' => !empty($p['items_summary']) ? $p['items_summary'] : ($p['required_type'] ?? 'N/A'),
                'print_url' => 'print_product_req.php?req_id=' . urlencode($p['requisition_id']),
                'edit_url' => 'edit_product_req.php?req_id=' . urlencode($p['requisition_id']),
                'created_at' => $p['created_at'] ?? $p['req_date']
            ];
            $product_count++;
        }
    } catch (Exception $e) {}

    // 3. Fetch Email Requisitions matching search_id in child table OR legacy table
    try {
        $sql_email = "SELECT er.* FROM email_requisition er 
                      WHERE EXISTS (
                        SELECT 1 FROM email_requisition_beneficiaries erb 
                        WHERE erb.requisition_id = er.requisition_id AND erb.beneficiary_emp_id = :id
                      ) 
                      OR er.beneficiary_emp_id = :id 
                      OR (COALESCE(er.beneficiary_emp_id, '') = '' AND er.emp_id = :id)
                      ORDER BY er.id DESC";
        $stmt_email = $pdo->prepare($sql_email);
        $stmt_email->execute([':id' => $search_id]);
        $email_requisitions = $stmt_email->fetchAll(PDO::FETCH_ASSOC);

        // Fetch beneficiaries for each email requisition
        $stmt_eb_list = $pdo->prepare("SELECT * FROM email_requisition_beneficiaries WHERE requisition_id = ? ORDER BY id ASC");

        foreach ($email_requisitions as $e) {
            $req_id = $e['requisition_id'];
            $stmt_eb_list->execute([$req_id]);
            $eb_rows = $stmt_eb_list->fetchAll(PDO::FETCH_ASSOC);

            $eb_summary_items = [];
            if (!empty($eb_rows)) {
                foreach ($eb_rows as $eb_item) {
                    $eb_summary_items[] = [
                        'name' => $eb_item['beneficiary_name'],
                        'emp_id' => $eb_item['beneficiary_emp_id'],
                        'designation' => $eb_item['beneficiary_designation'] ?? 'N/A'
                    ];
                }
            } else {
                // Fallback to legacy fields
                $b_name = !empty($e['beneficiary_name']) ? $e['beneficiary_name'] : ($e['requested_by'] ?? '');
                $b_emp = !empty($e['beneficiary_emp_id']) ? $e['beneficiary_emp_id'] : ($e['emp_id'] ?? '');
                $b_desig = !empty($e['beneficiary_designation']) ? $e['beneficiary_designation'] : ($e['designation'] ?? '');
                $eb_summary_items[] = [
                    'name' => $b_name,
                    'emp_id' => $b_emp,
                    'designation' => $b_desig
                ];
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

            $all_requisitions[] = [
                'type' => 'Email Requisition',
                'requisition_id' => $e['requisition_id'],
                'req_date' => $e['req_date'],
                'beneficiary_name' => $primary_b_name,
                'beneficiary_emp_id' => $primary_b_emp,
                'beneficiary_designation' => $primary_b_desig,
                'beneficiary_dept' => $primary_b_dept,
                'beneficiary_section' => $primary_b_sec,
                'beneficiaries_list' => $eb_summary_items,
                'details' => !empty($details_parts) ? implode("\n", $details_parts) : 'N/A',
                'print_url' => 'print_email_req.php?req_id=' . urlencode($e['requisition_id']),
                'edit_url' => 'edit_email_req.php?req_id=' . urlencode($e['requisition_id']),
                'created_at' => $e['created_at'] ?? $e['req_date']
            ];
            $email_count++;
        }
    } catch (Exception $e) {}

    // Fallback if beneficiary_info is empty but we have requisition records
    if (!$beneficiary_info && !empty($all_requisitions)) {
        $first = $all_requisitions[0];
        $beneficiary_info = [
            'name' => $first['beneficiary_name'],
            'emp_id' => $first['beneficiary_emp_id'],
            'designation' => $first['beneficiary_designation'],
            'department' => $first['beneficiary_dept'],
            'section' => $first['beneficiary_section']
        ];
    }

    // Sort by created_at descending
    usort($all_requisitions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });

    $total_count = count($all_requisitions);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Requisition History | Enterprise Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
    body { font-family: 'Inter', system-ui, sans-serif; background-color: #f8fafc; color: #0f172a; }
    
    .page-title-box {
        margin-bottom: 24px;
    }
    .page-title {
        font-size: 1.5rem;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.025em;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .page-title i {
        color: #2563eb;
        background: #eff6ff;
        padding: 10px;
        border-radius: 10px;
        font-size: 1.25rem;
        border: 1px solid #dbeafe;
    }
    .page-subtitle {
        color: #64748b;
        font-size: 0.88rem;
        margin-top: 4px;
        margin-left: 48px;
    }

    /* Enterprise Card Component */
    .enterprise-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02), 0 4px 12px rgba(0,0,0,0.03);
        margin-bottom: 24px;
        overflow: hidden;
    }
    .enterprise-card-header {
        padding: 16px 24px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .enterprise-card-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: #1e293b;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .enterprise-card-subtitle {
        font-size: 0.8rem;
        color: #64748b;
        margin-top: 2px;
    }
    .enterprise-card-body {
        padding: 24px;
    }

    /* Search Component */
    .search-input-group {
        position: relative;
        display: flex;
        align-items: center;
        max-width: 600px;
    }
    .search-input-group i.search-icon {
        position: absolute;
        left: 14px;
        color: #94a3b8;
        font-size: 0.95rem;
        z-index: 4;
        pointer-events: none;
    }
    .search-control {
        padding-left: 40px !important;
        height: 46px;
        border-radius: 10px 0 0 10px !important;
        border: 1.5px solid #cbd5e1;
        font-size: 0.9rem;
        background: #ffffff;
    }
    .search-control:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37,99,235,0.12);
    }
    .btn-search {
        height: 46px;
        padding: 0 24px;
        border-radius: 0 10px 10px 0;
        background: linear-gradient(135deg, #2563eb, #1d4ed8);
        border: none;
        color: #ffffff;
        font-weight: 600;
        font-size: 0.88rem;
        transition: all 0.2s;
    }
    .btn-search:hover {
        background: linear-gradient(135deg, #1d4ed8, #1e40af);
        color: #ffffff;
    }

    /* Profile Component */
    .profile-container {
        display: flex;
        align-items: center;
        gap: 20px;
    }
    .profile-avatar {
        width: 64px;
        height: 64px;
        border-radius: 16px;
        background: linear-gradient(135deg, #eff6ff, #dbeafe);
        color: #2563eb;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.6rem;
        font-weight: 800;
        border: 1px solid #bfdbfe;
        flex-shrink: 0;
    }
    .profile-meta h4 {
        font-size: 1.15rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0 0 6px 0;
    }
    .profile-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
        gap: 16px;
        width: 100%;
    }
    .profile-meta-item {
        background: #f8fafc;
        padding: 10px 14px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
    }
    .profile-meta-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        letter-spacing: 0.5px;
    }
    .profile-meta-value {
        font-size: 0.88rem;
        font-weight: 600;
        color: #1e293b;
        margin-top: 2px;
        word-break: break-word;
    }

    /* KPI Summary Cards Row */
    .kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }
    .kpi-title {
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        letter-spacing: 0.5px;
    }
    .kpi-value {
        font-size: 1.5rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
        margin-top: 2px;
    }
    .kpi-icon {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
    }
    .kpi-blue { background: #eff6ff; color: #2563eb; border: 1px solid #dbeafe; }
    .kpi-purple { background: #faf5ff; color: #9333ea; border: 1px solid #f3e8ff; }
    .kpi-emerald { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }

    /* Modern Table Component */
    .table-responsive {
        border-radius: 0 0 12px 12px;
    }
    .enterprise-table {
        width: 100%;
        margin-bottom: 0;
        border-collapse: separate;
        border-spacing: 0;
    }
    .enterprise-table th {
        background: #f8fafc;
        color: #475569;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 14px 18px;
        border-bottom: 1.5px solid #e2e8f0;
        white-space: nowrap;
    }
    .enterprise-table td {
        padding: 16px 18px;
        vertical-align: top;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.88rem;
        color: #334155;
        background: #ffffff;
    }
    .enterprise-table tbody tr:hover td {
        background-color: #f8fafc;
    }

    /* Badges & Chips */
    .req-id-badge {
        font-family: monospace;
        font-size: 0.85rem;
        font-weight: 700;
        color: #0f172a;
        background: #f1f5f9;
        padding: 4px 10px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        display: inline-block;
    }
    .badge-product-req {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        font-size: 0.75rem;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 20px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .badge-email-req {
        background: #faf5ff;
        color: #7e22ce;
        border: 1px solid #e9d5ff;
        font-size: 0.75rem;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 20px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    /* Beneficiaries Stacked Display */
    .b-stack-container {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .b-card-chip {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        padding: 6px 10px;
        font-size: 0.82rem;
    }
    .b-card-name {
        font-weight: 700;
        color: #1e293b;
    }
    .b-card-sub {
        font-size: 0.75rem;
        color: #64748b;
    }
    .b-more-toggle {
        font-size: 0.75rem;
        font-weight: 700;
        color: #2563eb;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-radius: 6px;
        padding: 4px 8px;
        cursor: pointer;
        display: inline-block;
        margin-top: 2px;
        text-align: center;
    }
    .b-more-toggle:hover {
        background: #dbeafe;
    }

    /* Details Chip Layout */
    .details-compact-box {
        background: #fafafa;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 10px 12px;
        font-size: 0.82rem;
        line-height: 1.45;
        white-space: pre-line;
        color: #334155;
    }

    /* Actions */
    .btn-view-action {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #1e293b;
        font-weight: 600;
        font-size: 0.8rem;
        padding: 6px 12px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
        transition: all 0.2s;
    }
    .btn-view-action:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #0f172a;
    }
    .btn-edit-action {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
        font-weight: 600;
        font-size: 0.8rem;
        padding: 6px 12px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
        transition: all 0.2s;
    }
    .btn-edit-action:hover {
        background: #dbeafe;
        color: #1e40af;
    }

    /* Empty State */
    .empty-state-box {
        text-align: center;
        padding: 50px 20px;
    }
    .empty-state-icon {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #94a3b8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        margin: 0 auto 16px;
    }
    .empty-state-title {
        font-size: 1.1rem;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 6px;
    }
    .empty-state-text {
        font-size: 0.85rem;
        color: #64748b;
        max-width: 400px;
        margin: 0 auto;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
<div class="container-fluid max-w-6xl" style="max-width: 1200px;">

    <!-- Page Header -->
    <div class="page-title-box">
        <div class="page-title">
            <i class="fas fa-clipboard-list"></i>
            <span>Requisition History</span>
        </div>
        <div class="page-subtitle">
            Search and review all requisitions associated with a beneficiary employee.
        </div>
    </div>

    <!-- Search Card Component -->
    <div class="enterprise-card">
        <div class="enterprise-card-header">
            <div>
                <h3 class="enterprise-card-title"><i class="fas fa-search me-1 text-primary"></i> Search Beneficiary Requisitions</h3>
                <div class="enterprise-card-subtitle">Enter a beneficiary employee ID to view their complete requisition history.</div>
            </div>
        </div>
        <div class="enterprise-card-body">
            <form method="GET" action="">
                <label class="form-label fw-bold mb-2 text-secondary" style="font-size:0.8rem; text-transform:uppercase; letter-spacing:0.5px;">Beneficiary Employee ID</label>
                <div class="search-input-group">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" name="search_id" id="search_id" class="form-control search-control" placeholder="Enter employee ID (e.g. 18003835)" value="<?= htmlspecialchars($search_id) ?>" required>
                    <button type="submit" class="btn btn-search"><i class="fas fa-arrow-right me-1"></i> Search History</button>
                </div>
            </form>
        </div>
    </div>

<?php if (!empty($search_id)): ?>
    <?php if ($total_count > 0 || $beneficiary_info): ?>
        
        <!-- Beneficiary Profile Card & KPI Row -->
        <div class="row g-3 mb-4">
            <!-- Profile Card -->
            <div class="col-lg-7">
                <div class="enterprise-card mb-0 h-100">
                    <div class="enterprise-card-body">
                        <div class="profile-container">
                            <div class="profile-avatar">
                                <?= strtoupper(substr($beneficiary_info['name'] ?? ($search_id ? 'E' : 'U'), 0, 1)) ?>
                            </div>
                            <div class="profile-meta w-100">
                                <h4><?= htmlspecialchars($beneficiary_info['name'] ?? 'N/A') ?></h4>
                                <div class="profile-grid">
                                    <div class="profile-meta-item">
                                        <div class="profile-meta-label">Beneficiary ID</div>
                                        <div class="profile-meta-value"><?= htmlspecialchars($search_id) ?></div>
                                    </div>
                                    <div class="profile-meta-item">
                                        <div class="profile-meta-label">Designation</div>
                                        <div class="profile-meta-value"><?= htmlspecialchars($beneficiary_info['designation'] ?? 'N/A') ?></div>
                                    </div>
                                    <div class="profile-meta-item">
                                        <div class="profile-meta-label">Department</div>
                                        <div class="profile-meta-value"><?= htmlspecialchars($beneficiary_info['department'] ?? 'N/A') ?></div>
                                    </div>
                                    <div class="profile-meta-item">
                                        <div class="profile-meta-label">Section</div>
                                        <div class="profile-meta-value"><?= htmlspecialchars($beneficiary_info['section'] ?? 'N/A') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="col-lg-5">
                <div class="row g-3">
                    <div class="col-12">
                        <div class="kpi-card">
                            <div>
                                <div class="kpi-title">Total Requisitions</div>
                                <div class="kpi-value"><?= $total_count ?></div>
                            </div>
                            <div class="kpi-icon kpi-blue">
                                <i class="fas fa-boxes"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="kpi-card">
                            <div>
                                <div class="kpi-title">Product</div>
                                <div class="kpi-value"><?= $product_count ?></div>
                            </div>
                            <div class="kpi-icon kpi-emerald">
                                <i class="fas fa-laptop"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="kpi-card">
                            <div>
                                <div class="kpi-title">Email</div>
                                <div class="kpi-value"><?= $email_count ?></div>
                            </div>
                            <div class="kpi-icon kpi-purple">
                                <i class="fas fa-envelope"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Requisition History Data Table -->
        <div class="enterprise-card">
            <div class="enterprise-card-header">
                <div>
                    <h3 class="enterprise-card-title"><i class="fas fa-list me-1 text-primary"></i> Requisition History</h3>
                    <div class="enterprise-card-subtitle">Complete chronological record of product and email requisitions.</div>
                </div>
                <span class="badge bg-primary px-3 py-2 rounded-pill fw-bold" style="font-size:0.78rem;">
                    <?= $total_count ?> <?= $total_count === 1 ? 'Requisition' : 'Requisitions' ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table enterprise-table">
                    <thead>
                        <tr>
                            <th width="4%">#</th>
                            <th width="16%">Requisition ID</th>
                            <th width="13%">Type</th>
                            <th width="12%">Date</th>
                            <th width="26%">Beneficiaries</th>
                            <th width="20%">Requisition Details</th>
                            <th width="9%" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_requisitions as $index => $req): ?>
                        <tr>
                            <td class="fw-bold text-muted"><?= $index + 1 ?></td>
                            <td>
                                <span class="req-id-badge"><?= htmlspecialchars($req['requisition_id']) ?></span>
                            </td>
                            <td>
                                <?php if ($req['type'] == 'Product Requisition'): ?>
                                    <span class="badge-product-req"><i class="fas fa-laptop"></i> Product</span>
                                <?php else: ?>
                                    <span class="badge-email-req"><i class="fas fa-envelope"></i> Email</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-1 text-secondary" style="font-size:0.85rem;">
                                    <i class="far fa-calendar-alt me-1 text-muted"></i>
                                    <span><?= !empty($req['req_date']) ? date('M d, Y', strtotime($req['req_date'])) : 'N/A' ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="b-stack-container" id="b_stack_<?= $index ?>">
                                    <?php 
                                    $b_list = $req['beneficiaries_list'];
                                    $visible_count = 2;
                                    $total_b = count($b_list);
                                    foreach ($b_list as $b_idx => $b_item): 
                                        $hide_class = ($b_idx >= $visible_count) ? 'd-none b-hidden-item' : '';
                                    ?>
                                        <div class="b-card-chip <?= $hide_class ?>">
                                            <div class="b-card-name"><?= htmlspecialchars($b_item['name']) ?></div>
                                            <div class="b-card-sub">ID: <?= htmlspecialchars($b_item['emp_id']) ?> &bull; <?= htmlspecialchars($b_item['designation']) ?></div>
                                        </div>
                                    <?php endforeach; ?>

                                    <?php if ($total_b > $visible_count): ?>
                                        <div class="b-more-toggle" onclick="toggleMoreBeneficiaries(this, 'b_stack_<?= $index ?>')">
                                            +<?= $total_b - $visible_count ?> more beneficiaries
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="details-compact-box">
                                    <?= nl2br(htmlspecialchars($req['details'])) ?>
                                </div>
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-column gap-1 align-items-end">
                                    <a href="<?= $req['print_url'] ?>" target="_blank" class="btn-view-action" title="View / Print"><i class="fas fa-print"></i> Print</a>
                                    <a href="<?= $req['edit_url'] ?>" class="btn-edit-action" title="Edit Requisition"><i class="fas fa-edit"></i> Edit</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php else: ?>
        <!-- Searched but no results -->
        <div class="enterprise-card">
            <div class="enterprise-card-body">
                <div class="empty-state-box">
                    <div class="empty-state-icon">
                        <i class="fas fa-folder-open"></i>
                    </div>
                    <div class="empty-state-title">No Requisition History Found</div>
                    <div class="empty-state-text">No product or email requisitions were found for Beneficiary ID: <strong><?= htmlspecialchars($search_id) ?></strong>.</div>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php else: ?>
    <!-- Initial Empty State -->
    <div class="enterprise-card">
        <div class="enterprise-card-body">
            <div class="empty-state-box">
                <div class="empty-state-icon">
                    <i class="fas fa-search-location"></i>
                </div>
                <div class="empty-state-title">Search Beneficiary Requisition History</div>
                <div class="empty-state-text">Enter a beneficiary employee ID above to view their complete requisition history and profile metadata.</div>
            </div>
        </div>
    </div>
<?php endif; ?>

</div>
</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleMoreBeneficiaries(btn, stackId) {
    let $stack = $('#' + stackId);
    let $hidden = $stack.find('.b-hidden-item');
    if ($hidden.hasClass('d-none')) {
        $hidden.removeClass('d-none');
        $(btn).text('Show less');
    } else {
        $hidden.addClass('d-none');
        let count = $hidden.length;
        $(btn).text('+' + count + ' more beneficiaries');
    }
}
</script>
</body>
</html>
