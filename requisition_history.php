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

if (!empty($search_id)) {
    // 1. Attempt to fetch Beneficiary Info from employee_info
    try {
        $stmt_emp = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ? LIMIT 1");
        $stmt_emp->execute([$search_id]);
        $beneficiary_info = $stmt_emp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    // 2. Fetch Product Requisitions
    try {
        $sql_prod = "SELECT pr.*, 
                     (SELECT GROUP_CONCAT(CONCAT(ri.item_name, ' (Qty: ', ri.quantity, IF(ri.specification != '' AND ri.specification IS NOT NULL, CONCAT(', ', ri.specification), ''), ')') SEPARATOR '\n') 
                      FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) as items_summary
                     FROM product_requisition pr 
                     WHERE pr.beneficiary_emp_id = :id OR (COALESCE(pr.beneficiary_emp_id, '') = '' AND pr.emp_id = :id)
                     ORDER BY pr.id DESC";
        $stmt_prod = $pdo->prepare($sql_prod);
        $stmt_prod->execute([':id' => $search_id]);
        $product_requisitions = $stmt_prod->fetchAll(PDO::FETCH_ASSOC);

        foreach ($product_requisitions as $p) {
            $all_requisitions[] = [
                'type' => 'Product Requisition',
                'requisition_id' => $p['requisition_id'],
                'req_date' => $p['req_date'],
                'beneficiary_name' => !empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? ''),
                'beneficiary_emp_id' => !empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? ''),
                'beneficiary_designation' => !empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? ''),
                'beneficiary_dept' => !empty($p['beneficiary_dept']) ? $p['beneficiary_dept'] : ($p['dept'] ?? ''),
                'beneficiary_section' => !empty($p['beneficiary_section']) ? $p['beneficiary_section'] : ($p['section'] ?? ''),
                'details' => !empty($p['items_summary']) ? $p['items_summary'] : ($p['required_type'] ?? 'N/A'),
                'print_url' => 'print_product_req.php?req_id=' . urlencode($p['requisition_id']),
                'edit_url' => 'edit_product_req.php?req_id=' . urlencode($p['requisition_id']),
                'created_at' => $p['created_at'] ?? $p['req_date']
            ];
        }
    } catch (Exception $e) {}

    // 3. Fetch Email Requisitions
    try {
        $sql_email = "SELECT * FROM email_requisition 
                      WHERE beneficiary_emp_id = :id OR (COALESCE(beneficiary_emp_id, '') = '' AND emp_id = :id)
                      ORDER BY id DESC";
        $stmt_email = $pdo->prepare($sql_email);
        $stmt_email->execute([':id' => $search_id]);
        $email_requisitions = $stmt_email->fetchAll(PDO::FETCH_ASSOC);

        foreach ($email_requisitions as $e) {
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
                'beneficiary_name' => !empty($e['beneficiary_name']) ? $e['beneficiary_name'] : ($e['requested_by'] ?? ''),
                'beneficiary_emp_id' => !empty($e['beneficiary_emp_id']) ? $e['beneficiary_emp_id'] : ($e['emp_id'] ?? ''),
                'beneficiary_designation' => !empty($e['beneficiary_designation']) ? $e['beneficiary_designation'] : ($e['designation'] ?? ''),
                'beneficiary_dept' => !empty($e['beneficiary_dept']) ? $e['beneficiary_dept'] : ($e['dept'] ?? ''),
                'beneficiary_section' => !empty($e['beneficiary_section']) ? $e['beneficiary_section'] : ($e['section'] ?? ''),
                'details' => !empty($details_parts) ? implode("\n", $details_parts) : 'N/A',
                'print_url' => 'print_email_req.php?req_id=' . urlencode($e['requisition_id']),
                'edit_url' => 'edit_email_req.php?req_id=' . urlencode($e['requisition_id']),
                'created_at' => $e['created_at'] ?? $e['req_date']
            ];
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
  <title>Requisition History</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    body { font-family: 'Inter', sans-serif; background-color: #f4f7f6; color: #1e293b; }
    
    .section-label { 
        background: #f1f5f9; 
        padding: 12px 18px; 
        border-left: 4px solid #2563eb; 
        font-weight: 700; 
        margin-bottom: 20px; 
        font-size: 15px; 
        color: #1e293b;
        border-radius: 0 8px 8px 0;
    }
    
    .form-card { 
        background: #ffffff; 
        padding: 30px; 
        border-radius: 12px; 
        box-shadow: 0 5px 15px rgba(0,0,0,0.05); 
        border: 1px solid #e2e8f0;
    }
    
    .header-title { 
        font-size: 1.5rem; 
        font-weight: 700; 
        color: #111827; 
        margin-bottom: 20px; 
        display: flex; 
        align-items: center; 
        gap: 10px; 
    }
    .header-title i { color: #2563eb; }
    
    .search-box { max-width: 650px; }
    
    .form-control, .form-select {
        border-radius: 8px;
        padding: 12px 15px;
        border: 1px solid #e1e5eb;
        background-color: #f8fafc;
        transition: all 0.3s ease;
        font-size: 14.5px;
    }
    .form-control:focus, .form-select:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        background-color: #fff;
    }
    
    .btn-purple { 
        background: #2563eb; 
        color: white; 
        border: none; 
        padding: 12px 24px; 
        font-weight: 600; 
        border-radius: 8px;
        transition: all 0.3s ease;
    }
    .btn-purple:hover { background: #1d4ed8; color: white; transform: translateY(-1px); }
    
    .summary-card { 
        background: #ffffff; 
        border: 1px solid #e2e8f0; 
        border-radius: 12px; 
        padding: 24px; 
        margin-bottom: 25px; 
        box-shadow: 0 4px 12px rgba(0,0,0,0.03); 
    }
    .summary-card h4 { font-weight: 700; color: #0f172a; margin-bottom: 12px; }
    .summary-item { font-size: 0.95rem; color: #475569; margin-bottom: 6px; }
    .summary-item strong { color: #0f172a; font-weight: 600; }
    
    .badge-count { 
        background: #eff6ff; 
        color: #1d4ed8; 
        font-size: 1.05rem; 
        font-weight: 700;
        padding: 10px 20px; 
        border-radius: 30px; 
        border: 1px solid #bfdbfe; 
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    
    .table-container { 
        background: #ffffff; 
        border-radius: 12px; 
        border: 1px solid #e2e8f0; 
        overflow: hidden; 
        box-shadow: 0 4px 12px rgba(0,0,0,0.03); 
    }
    .table-custom { margin-bottom: 0; width: 100%; border-collapse: collapse; }
    .table-custom thead th { 
        background: #f8fafc; 
        color: #475569; 
        font-weight: 700; 
        padding: 14px 16px; 
        border-bottom: 2px solid #e2e8f0; 
        font-size: 0.82rem; 
        text-transform: uppercase; 
        letter-spacing: 0.5px; 
    }
    .table-custom tbody td { 
        padding: 16px; 
        vertical-align: middle; 
        border-bottom: 1px solid #f1f5f9; 
        font-size: 0.92rem; 
        color: #334155;
    }
    .table-custom tbody tr:hover { background-color: #f8fafc; }
    
    .badge-product { 
        background: #eff6ff; 
        color: #1d4ed8; 
        border: 1px solid #bfdbfe;
        padding: 6px 12px; 
        border-radius: 6px; 
        font-weight: 600; 
        font-size: 0.8rem; 
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .badge-email { 
        background: #f3e8ff; 
        color: #6b21a8; 
        border: 1px solid #e9d5ff;
        padding: 6px 12px; 
        border-radius: 6px; 
        font-weight: 600; 
        font-size: 0.8rem; 
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    
    .details-box { 
        background: #f8fafc; 
        padding: 12px 15px; 
        border-radius: 8px; 
        font-size: 0.88rem; 
        color: #334155; 
        border-left: 3px solid #2563eb; 
        white-space: pre-line; 
        border-top: 1px solid #e2e8f0;
        border-right: 1px solid #e2e8f0;
        border-bottom: 1px solid #e2e8f0;
    }
    
    .btn-action { 
        padding: 7px 14px; 
        font-size: 0.82rem; 
        font-weight: 600; 
        border-radius: 6px; 
        transition: all 0.2s;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
<div class="container mt-3 max-w-5xl" style="max-width: 1000px;">
<h3 class="header-title"><i class="fas fa-history"></i> Beneficiary Requisition History</h3>

<!-- Search Form Card -->
<div class="form-card mb-4">
    <div class="section-label mb-3">Search Beneficiary Requisitions</div>
    <form method="GET" action="" class="search-box">
        <label class="form-label fw-bold mb-2"><i class="fas fa-search me-1"></i> Beneficiary Employee ID</label>
        <div class="input-group">
            <input type="text" name="search_id" id="search_id" class="form-control" placeholder="Enter Employee ID (e.g. 18003835)" value="<?= htmlspecialchars($search_id) ?>" required>
            <button type="submit" class="btn btn-purple"><i class="fas fa-search me-1"></i> Search History</button>
        </div>
    </form>
</div>

<?php if (!empty($search_id)): ?>
    <?php if ($total_count > 0 || $beneficiary_info): ?>
        <!-- Beneficiary Summary Card -->
        <div class="summary-card">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h4><i class="fas fa-user-circle me-2 text-primary"></i><?= htmlspecialchars($beneficiary_info['name'] ?? 'N/A') ?></h4>
                    <div class="row mt-3">
                        <div class="col-sm-6 summary-item"><strong>Beneficiary ID:</strong> <?= htmlspecialchars($search_id) ?></div>
                        <div class="col-sm-6 summary-item"><strong>Designation:</strong> <?= htmlspecialchars($beneficiary_info['designation'] ?? 'N/A') ?></div>
                        <div class="col-sm-6 summary-item"><strong>Department:</strong> <?= htmlspecialchars($beneficiary_info['department'] ?? 'N/A') ?></div>
                        <div class="col-sm-6 summary-item"><strong>Section:</strong> <?= htmlspecialchars($beneficiary_info['section'] ?? 'N/A') ?></div>
                    </div>
                </div>
                <div class="col-md-4 text-md-end mt-3 mt-md-0">
                    <div class="badge-count">
                        <i class="fas fa-boxes me-1"></i> Total Requisitions: <strong><?= $total_count ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Requisitions List Table -->
        <div class="section-label mb-3"><i class="fas fa-list me-2"></i> Requisition History Records</div>
        <div class="table-container mb-4">
            <table class="table table-custom">
                <thead>
                    <tr>
                        <th width="5%">#</th>
                        <th width="18%">Requisition ID</th>
                        <th width="14%">Type</th>
                        <th width="13%">Date</th>
                        <th width="35%">Requisition Details</th>
                        <th width="15%" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($all_requisitions as $index => $req): ?>
                    <tr>
                        <td class="fw-bold text-secondary"><?= $index + 1 ?></td>
                        <td>
                            <strong class="text-dark"><?= htmlspecialchars($req['requisition_id']) ?></strong>
                        </td>
                        <td>
                            <?php if ($req['type'] == 'Product Requisition'): ?>
                                <span class="badge-product"><i class="fas fa-laptop me-1"></i> Product</span>
                            <?php else: ?>
                                <span class="badge-email"><i class="fas fa-envelope me-1"></i> Email</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($req['req_date'] ?? 'N/A') ?></td>
                        <td>
                            <div class="details-box">
                                <?= nl2br(htmlspecialchars($req['details'])) ?>
                            </div>
                        </td>
                        <td class="text-end">
                            <a href="<?= $req['print_url'] ?>" target="_blank" class="btn btn-sm btn-dark btn-action me-1" title="View Print Form"><i class="fas fa-print me-1"></i> Print</a>
                            <a href="<?= $req['edit_url'] ?>" class="btn btn-sm btn-primary btn-action" title="Edit Requisition"><i class="fas fa-edit me-1"></i> Edit</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>
        <div class="form-card text-center text-muted p-5">
            <i class="fas fa-exclamation-circle fa-3x mb-3 text-warning"></i>
            <h5 class="fw-bold text-dark">No Requisitions Found</h5>
            <p class="mb-0">No product or email requisitions have been created for Beneficiary ID: <strong><?= htmlspecialchars($search_id) ?></strong>.</p>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div class="form-card text-center text-muted py-5">
        <i class="fas fa-search-location fa-3x mb-3 text-secondary" style="opacity:0.4;"></i>
        <h5 class="fw-bold text-dark">Enter a Beneficiary ID to Search</h5>
        <p class="small mb-0">Search will automatically list all Product and Email Requisitions linked to the specified Beneficiary ID.</p>
    </div>
<?php endif; ?>

</div>
</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
