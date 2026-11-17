<?php
// product_journey.php - Centralized Asset Lifecycle & Journey Hub
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header("Location: login.php");
    exit;
}

require_once 'config.php';
require_once __DIR__ . '/product_journey_helper.php';

$is_super_admin = is_super_admin();
$user_company   = get_user_company();
$is_admin       = is_company_admin() || $is_super_admin;
$factory_names  = get_factory_names();

$search_term = trim($_GET['search'] ?? ($_GET['serial'] ?? ($_GET['q'] ?? '')));
$enforced_company = $is_super_admin ? null : $user_company;

$matches = [];
$journey = null;
$error_message = '';

if ($search_term !== '') {
    // First attempt direct journey lookup
    $journey = get_product_complete_journey($pdo, $search_term, $enforced_company);
    
    // If not exact or if user entered a partial query, check matches
    if (!$journey) {
        $matches = find_matching_assets($pdo, $search_term, $enforced_company);
        if (count($matches) === 1) {
            $single_serial = !empty($matches[0]['purbani_serial_number']) ? $matches[0]['purbani_serial_number'] : $matches[0]['prd_serial_number'];
            $journey = get_product_complete_journey($pdo, $single_serial, $enforced_company);
            $matches = [];
        } elseif (empty($matches)) {
            $error_message = "No asset found matching \"$search_term\". Please check the Asset Tag, Hardware Serial, or Challan Number.";
        }
    }
} else {
    // Recent assets for quick access
    $recent_assets = find_matching_assets($pdo, '', $enforced_company);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset Journey Hub | Purbani Group</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/dashboard.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap');

        body {
            font-family: 'Plus Jakarta Sans', 'Inter', system-ui, sans-serif;
            background-color: #F8FAFC;
            color: #1E293B;
            font-size: 0.86rem;
            min-height: 100vh;
        }

        .journey-header-bar {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #ffffff;
            border-radius: 12px;
            padding: 1.5rem 1.75rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
        }

        .search-hero-box {
            background: #ffffff;
            border-radius: 10px;
            padding: 4px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
            border: 1px solid #E2E8F0;
        }

        .search-hero-box input {
            border: none;
            outline: none;
            font-size: 0.95rem;
            padding: 0.65rem 1rem;
            box-shadow: none !important;
        }

        .card-custom {
            background: #ffffff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
            margin-bottom: 1.25rem;
            overflow: hidden;
        }

        .card-custom-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #F1F5F9;
            background-color: #FAFAFC;
            font-weight: 700;
            font-size: 0.88rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .card-custom-body {
            padding: 1.25rem;
        }

        /* Asset Hero Identity */
        .asset-hero-card {
            background: #ffffff;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1.25rem;
        }

        .asset-avatar-box {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            background: #EEF2FF;
            color: #4F46E5;
            border: 1px solid #E0E7FF;
        }

        .tag-pill {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            padding: 0.25rem 0.65rem;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.82rem;
            letter-spacing: 0.02em;
        }

        .tag-purbani {
            background: #ECFDF5;
            color: #065F46;
            border: 1px solid #A7F3D0;
        }

        .tag-hardware {
            background: #F1F5F9;
            color: #334155;
            border: 1px solid #CBD5E1;
        }

        /* Timeline Styling */
        .journey-timeline {
            position: relative;
            padding-left: 2rem;
            margin-top: 0.5rem;
        }

        .journey-timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 10px;
            bottom: 20px;
            width: 2px;
            background: #E2E8F0;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 2rem;
        }

        .timeline-item:last-child {
            margin-bottom: 0;
        }

        .timeline-icon-marker {
            position: absolute;
            left: -2rem;
            top: 0;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #ffffff;
            border: 2px solid #CBD5E1;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.06);
            z-index: 2;
        }

        .timeline-item.active .timeline-icon-marker {
            border-color: #3B82F6;
            color: #3B82F6;
            background: #EFF6FF;
        }

        .timeline-card {
            background: #ffffff;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 1.15rem 1.25rem;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.02);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .timeline-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border-color: #CBD5E1;
        }

        .spec-table th {
            width: 38%;
            font-weight: 600;
            color: #64748B;
            font-size: 0.78rem;
            text-transform: uppercase;
            padding: 0.45rem 0.5rem;
            border-bottom: 1px solid #F1F5F9;
        }

        .spec-table td {
            font-weight: 500;
            color: #1E293B;
            padding: 0.45rem 0.5rem;
            border-bottom: 1px solid #F1F5F9;
        }

        .employee-badge-box {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
        }

        .emp-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: #4F46E5;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1rem;
        }

        @media print {
            .no-print, .journey-header-bar, .search-hero-box, .btn-action-group, #mainSidebar, .sidebar-container {
                display: none !important;
            }
            body, .container-fluid, main {
                padding: 0 !important;
                margin: 0 !important;
                background: #ffffff !important;
            }
            .card-custom, .asset-hero-card, .timeline-card {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
            }
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <?php include 'sidebar.php'; ?>
    <main class="col-md-9 col-lg-10 p-3 p-md-4">

      <!-- Header Section -->
      <div class="journey-header-bar no-print">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
          <div>
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="badge bg-primary bg-opacity-25 text-white px-2 py-1 rounded">
                <i class="fas fa-route me-1"></i> Common Lifecycle Hub
              </span>
              <span class="text-white-50 small">|</span>
              <span class="text-white-50 small"><?= htmlspecialchars($factory_names[$user_company] ?? $user_company) ?></span>
            </div>
            <h4 class="fw-bold mb-1 text-white">Product Journey & Lifecycle Hub</h4>
            <p class="text-white-50 mb-0 small">Track the entire history of an asset: Requisition ➔ Stock-In & Purchase ➔ Registration & Specs ➔ Current Custody ➔ Transfers ➔ Repairs.</p>
          </div>
          <div>
            <button type="button" class="btn btn-outline-light btn-sm rounded-2 px-3 py-1.5" onclick="window.print()">
              <i class="fas fa-print me-1"></i> Print / Export Journey
            </button>
          </div>
        </div>

        <!-- Search Bar -->
        <div class="mt-3">
          <form method="GET" action="product_journey.php" class="d-flex gap-2">
            <div class="input-group search-hero-box flex-grow-1">
              <span class="input-group-text bg-transparent border-0 text-muted ps-3">
                <i class="fas fa-search"></i>
              </span>
              <input type="text" name="search" class="form-control" 
                     placeholder="Enter Asset Tag (e.g. HO-LAP-12), Hardware S/N, or Challan No..." 
                     value="<?= htmlspecialchars($search_term) ?>" autofocus required>
              <button class="btn btn-primary px-4 fw-semibold rounded-2" type="submit">
                Track Journey
              </button>
            </div>
          </form>
        </div>
      </div>

      <?php if (!empty($error_message)): ?>
        <div class="alert alert-warning border border-warning-subtle d-flex align-items-center gap-2 mb-4" role="alert">
          <i class="fas fa-exclamation-triangle text-warning fs-5"></i>
          <div><?= htmlspecialchars($error_message) ?></div>
        </div>
      <?php endif; ?>

      <!-- Case 1: Multiple Matches Found -->
      <?php if (!empty($matches)): ?>
        <div class="card-custom">
          <div class="card-custom-header">
            <span><i class="fas fa-list-check text-primary me-2"></i>Multiple Matching Assets Found (<?= count($matches) ?>)</span>
            <span class="text-muted small">Click any asset to view its complete journey</span>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                  <th class="ps-3">Asset Tag</th>
                  <th>Hardware S/N</th>
                  <th>Brand / Model</th>
                  <th>Category</th>
                  <th>Company</th>
                  <th>Status</th>
                  <th>Current User / Custody</th>
                  <th class="text-end pe-3">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($matches as $m): 
                    $sn = !empty($m['purbani_serial_number']) ? $m['purbani_serial_number'] : $m['prd_serial_number'];
                ?>
                  <tr>
                    <td class="ps-3">
                      <span class="tag-pill tag-purbani"><?= htmlspecialchars($m['purbani_serial_number'] ?: 'N/A') ?></span>
                    </td>
                    <td>
                      <span class="tag-pill tag-hardware"><?= htmlspecialchars($m['prd_serial_number'] ?: 'N/A') ?></span>
                    </td>
                    <td class="fw-semibold text-dark"><?= htmlspecialchars($m['brand_model'] ?: $m['item_name']) ?></td>
                    <td>
                      <i class="<?= htmlspecialchars($m['category_icon'] ?? 'fas fa-box') ?> text-muted me-1"></i>
                      <?= htmlspecialchars($m['category_name'] ?: 'Asset') ?>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($m['company_code']) ?></span></td>
                    <td>
                      <span class="badge <?= stripos($m['status'] ?? '', 'stock') !== false ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?>">
                        <?= htmlspecialchars($m['status'] ?? 'Active') ?>
                      </span>
                    </td>
                    <td>
                      <?php if (!empty($m['user_name'])): ?>
                        <div class="fw-medium text-dark"><?= htmlspecialchars($m['user_name']) ?></div>
                        <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($m['user_dept'] ?? '') ?></div>
                      <?php else: ?>
                        <span class="text-muted small">Warehouse Stock</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end pe-3">
                      <a href="product_journey.php?search=<?= urlencode($sn) ?>" class="btn btn-sm btn-primary px-3 py-1 rounded-2">
                        View Journey <i class="fas fa-arrow-right ms-1"></i>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>

      <!-- Case 2: Journey Found & Displayed -->
      <?php if ($journey): 
          $id = $journey['identity'];
          $custody = $journey['custody'];
          $specs = $journey['specs'];
      ?>
        <!-- Asset Identity Hero Card -->
        <div class="asset-hero-card">
          <div class="d-flex align-items-center gap-3">
            <div class="asset-avatar-box">
              <i class="<?= htmlspecialchars($id['category_icon'] ?: 'fas fa-laptop') ?>"></i>
            </div>
            <div>
              <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-0.5 rounded">
                  <?= htmlspecialchars($id['category_name']) ?>
                </span>
                <span class="tag-pill tag-purbani"><i class="fas fa-tag me-1"></i><?= htmlspecialchars($id['purbani_serial_number']) ?></span>
                <?php if (!empty($id['prd_serial_number'])): ?>
                  <span class="tag-pill tag-hardware"><i class="fas fa-barcode me-1"></i><?= htmlspecialchars($id['prd_serial_number']) ?></span>
                <?php endif; ?>
                <span class="badge <?= stripos($id['status'], 'stock') !== false ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-purple-subtle text-purple border border-purple-subtle' ?>">
                  <?= htmlspecialchars($id['status']) ?>
                </span>
              </div>
              <h3 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($id['brand_model'] ?: $id['item_name']) ?></h3>
              <div class="text-muted small mt-0.5">
                <i class="fas fa-building me-1 text-secondary"></i> Branch: <strong><?= htmlspecialchars($id['company_code']) ?></strong>
                <?php if (!empty($id['purchase_date'])): ?>
                  <span class="mx-1.5">•</span> <i class="fas fa-calendar-alt me-1 text-secondary"></i> Acquired: <?= htmlspecialchars($id['purchase_date']) ?>
                <?php endif; ?>
                <?php if (!empty($id['unit_price']) && (float)$id['unit_price'] > 0): ?>
                  <span class="mx-1.5">•</span> <i class="fas fa-receipt me-1 text-secondary"></i> ৳ <?= number_format((float)$id['unit_price'], 2) ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div class="d-flex align-items-center gap-2 no-print btn-action-group">
            <?php if (!empty($id['purbani_serial_number'])): ?>
              <a href="repair_management.php?serial=<?= urlencode($id['purbani_serial_number']) ?>" class="btn btn-outline-danger btn-sm rounded-2 py-1.5 px-2.5" title="Log or View Repairs">
                <i class="fas fa-wrench me-1"></i> Repair Record
              </a>
              <a href="transfer_center.php?search=<?= urlencode($id['purbani_serial_number']) ?>" class="btn btn-outline-warning btn-sm rounded-2 py-1.5 px-2.5 text-dark" title="Transfer Device">
                <i class="fas fa-exchange-alt me-1"></i> Transfer Asset
              </a>
            <?php endif; ?>
            <a href="product_journey.php" class="btn btn-light border btn-sm rounded-2 py-1.5 px-2.5 text-secondary">
              <i class="fas fa-arrow-left me-1"></i> New Search
            </a>
          </div>
        </div>

        <div class="row g-3">
          <!-- Left Column: Custody & Hardware Specs -->
          <div class="col-lg-4">
            <!-- Active Custody Card -->
            <div class="card-custom">
              <div class="card-custom-header">
                <span><i class="fas fa-user-shield text-primary me-2"></i>Current Custody & Location</span>
                <span class="badge bg-light text-muted border"><?= htmlspecialchars($custody['type'] === 'assigned' ? 'Assigned' : 'In Stock') ?></span>
              </div>
              <div class="card-custom-body">
                <?php if ($custody['type'] === 'assigned' && !empty($custody['emp_name'])): ?>
                  <div class="employee-badge-box mb-3">
                    <div class="emp-avatar">
                      <?= strtoupper(substr($custody['emp_name'], 0, 1)) ?>
                    </div>
                    <div class="overflow-hidden">
                      <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($custody['emp_name']) ?></div>
                      <div class="text-muted small text-truncate"><?= htmlspecialchars($custody['emp_designation'] ?: 'Employee') ?></div>
                      <div class="text-primary fw-semibold" style="font-size: 0.76rem;">ID: <?= htmlspecialchars($custody['emp_id'] ?: 'N/A') ?></div>
                    </div>
                  </div>
                  <table class="table spec-table table-sm mb-0">
                    <tbody>
                      <tr>
                        <th>Department</th>
                        <td><?= htmlspecialchars($custody['emp_dept'] ?: 'N/A') ?></td>
                      </tr>
                      <?php if (!empty($custody['emp_section'])): ?>
                        <tr>
                          <th>Section</th>
                          <td><?= htmlspecialchars($custody['emp_section']) ?></td>
                        </tr>
                      <?php endif; ?>
                      <tr>
                        <th>Company</th>
                        <td><?= htmlspecialchars($custody['emp_company'] ?: $custody['company_code']) ?></td>
                      </tr>
                      <?php if (!empty($custody['emp_email'])): ?>
                        <tr>
                          <th>Email</th>
                          <td class="text-truncate" style="max-width: 140px;"><?= htmlspecialchars($custody['emp_email']) ?></td>
                        </tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                <?php else: ?>
                  <div class="p-3 text-center bg-light rounded-3 border">
                    <i class="fas fa-boxes-stacked text-success fs-2 mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">In Stock (Warehouse)</h6>
                    <p class="text-muted small mb-0">This device is currently unassigned and ready in inventory storage at <strong><?= htmlspecialchars($custody['company_code']) ?></strong>.</p>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Hardware Specifications Card -->
            <div class="card-custom">
              <div class="card-custom-header">
                <span><i class="fas fa-microchip text-primary me-2"></i>Asset Specifications</span>
                <span class="text-muted small"><?= htmlspecialchars($id['category_name']) ?></span>
              </div>
              <div class="card-custom-body p-0">
                <table class="table spec-table table-sm mb-0">
                  <tbody>
                    <tr>
                      <th>Brand / Model</th>
                      <td class="fw-semibold text-dark"><?= htmlspecialchars($id['brand_model'] ?: 'N/A') ?></td>
                    </tr>
                    <?php if (!empty($specs['processor'])): ?>
                      <tr>
                        <th>Processor</th>
                        <td><?= htmlspecialchars($specs['processor']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <?php if (!empty($specs['ram'])): ?>
                      <tr>
                        <th>RAM</th>
                        <td><?= htmlspecialchars($specs['ram']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <?php if (!empty($specs['storage_ssd']) || !empty($specs['storage_nvme']) || !empty($specs['storage_hdd'])): ?>
                      <tr>
                        <th>Storage</th>
                        <td>
                          <?php 
                            $storage_parts = [];
                            if (!empty($specs['storage_nvme'])) $storage_parts[] = "NVMe: {$specs['storage_nvme']}";
                            if (!empty($specs['storage_ssd'])) $storage_parts[] = "SSD: {$specs['storage_ssd']}";
                            if (!empty($specs['storage_hdd'])) $storage_parts[] = "HDD: {$specs['storage_hdd']}";
                            echo htmlspecialchars(implode(', ', $storage_parts));
                          ?>
                        </td>
                      </tr>
                    <?php endif; ?>
                    <?php if (!empty($specs['display_size'])): ?>
                      <tr>
                        <th>Display</th>
                        <td><?= htmlspecialchars($specs['display_size']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <tr>
                      <th>Warranty</th>
                      <td><?= htmlspecialchars($id['warranty_period'] ?: 'N/A') ?></td>
                    </tr>
                    <tr>
                      <th>Supplier / Vendor</th>
                      <td><?= htmlspecialchars($id['purchase_from'] ?: 'N/A') ?></td>
                    </tr>
                    <?php if (!empty($specs['raw_spec'])): ?>
                      <tr>
                        <th>Details</th>
                        <td><?= htmlspecialchars($specs['raw_spec']) ?></td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Attached Documents Card -->
            <?php if (!empty($journey['stock_in_documents'])): ?>
              <div class="card-custom">
                <div class="card-custom-header">
                  <span><i class="fas fa-paperclip text-primary me-2"></i>Procurement Documents</span>
                  <span class="badge bg-light text-muted border"><?= count($journey['stock_in_documents']) ?></span>
                </div>
                <div class="card-custom-body p-2">
                  <div class="list-group list-group-flush">
                    <?php foreach ($journey['stock_in_documents'] as $doc): ?>
                      <a href="<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between p-2 rounded mb-1">
                        <div class="d-flex align-items-center gap-2 overflow-hidden">
                          <i class="fas fa-file-pdf text-danger fs-5"></i>
                          <div class="overflow-hidden">
                            <div class="fw-semibold text-dark text-truncate" style="font-size: 0.8rem;"><?= htmlspecialchars($doc['original_file_name']) ?></div>
                            <div class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($doc['document_type']) ?> • <?= htmlspecialchars(date('d M Y', strtotime($doc['uploaded_at']))) ?></div>
                          </div>
                        </div>
                        <i class="fas fa-external-link-alt text-muted small"></i>
                      </a>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <!-- Right Column: Visual Lifecycle Journey Timeline -->
          <div class="col-lg-8">
            <div class="card-custom">
              <div class="card-custom-header">
                <div>
                  <i class="fas fa-timeline text-primary me-2"></i>
                  <span>End-to-End Asset Journey Timeline</span>
                </div>
                <div class="text-muted small">
                  <?= count($journey['timeline_events']) ?> Recorded Milestone<?= count($journey['timeline_events']) > 1 ? 's' : '' ?>
                </div>
              </div>
              <div class="card-custom-body">
                <div class="journey-timeline">
                  <?php foreach ($journey['timeline_events'] as $idx => $event): 
                      $is_last = ($idx === count($journey['timeline_events']) - 1);
                  ?>
                    <div class="timeline-item <?= $is_last ? 'active' : '' ?>">
                      <div class="timeline-icon-marker">
                        <i class="<?= htmlspecialchars($event['icon']) ?>"></i>
                      </div>
                      <div class="timeline-card">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                          <div class="d-flex align-items-center gap-2">
                            <span class="badge <?= htmlspecialchars($event['badge_class']) ?>">
                              <?= htmlspecialchars($event['badge']) ?>
                            </span>
                            <h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($event['title']) ?></h6>
                          </div>
                          <?php if (!empty($event['date'])): ?>
                            <span class="text-muted small fw-semibold">
                              <i class="far fa-clock me-1 text-secondary"></i><?= htmlspecialchars(date('d M Y', strtotime($event['date']))) ?>
                            </span>
                          <?php endif; ?>
                        </div>

                        <p class="text-secondary mb-2" style="font-size: 0.84rem;">
                          <?= htmlspecialchars($event['summary']) ?>
                        </p>

                        <!-- Key-Value Metadata Grid -->
                        <?php if (!empty($event['details'])): ?>
                          <div class="bg-light p-2.5 rounded-2 border mb-2">
                            <div class="row g-2">
                              <?php foreach ($event['details'] as $lbl => $val): if ($val === '' || $val === null) continue; ?>
                                <div class="col-sm-6">
                                  <div class="text-muted" style="font-size: 0.72rem; font-weight: 600; text-transform: uppercase;"><?= htmlspecialchars($lbl) ?></div>
                                  <div class="fw-semibold text-dark" style="font-size: 0.82rem;"><?= htmlspecialchars($val) ?></div>
                                </div>
                              <?php endforeach; ?>
                            </div>
                          </div>
                        <?php endif; ?>

                        <!-- Attached documents in timeline step -->
                        <?php if (!empty($event['documents'])): ?>
                          <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
                            <span class="text-muted small fw-semibold"><i class="fas fa-paperclip me-1"></i>Challan Copy:</span>
                            <?php foreach ($event['documents'] as $edoc): ?>
                              <a href="<?= htmlspecialchars($edoc['file_path']) ?>" target="_blank" class="badge bg-white text-primary border py-1 px-2 text-decoration-none">
                                <i class="fas fa-file-pdf text-danger me-1"></i><?= htmlspecialchars($edoc['original_file_name']) ?>
                              </a>
                            <?php endforeach; ?>
                          </div>
                        <?php endif; ?>

                        <!-- Direct Action Link -->
                        <?php if (!empty($event['action_url'])): ?>
                          <div class="mt-2 text-end no-print">
                            <a href="<?= htmlspecialchars($event['action_url']) ?>" target="_blank" class="btn btn-sm btn-outline-primary py-0.5 px-2 rounded-2" style="font-size: 0.74rem;">
                              <?= htmlspecialchars($event['action_label'] ?? 'View Record') ?> <i class="fas fa-external-link-alt ms-1"></i>
                            </a>
                          </div>
                        <?php endif; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>

                  <!-- Live Active Health / Final Step -->
                  <div class="timeline-item active">
                    <div class="timeline-icon-marker" style="border-color: #10B981; color: #10B981; background: #ECFDF5;">
                      <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="timeline-card" style="border-color: #A7F3D0; background: #F0FDF4;">
                      <div class="d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2">
                          <span class="badge bg-success text-white">Live State</span>
                          <h6 class="fw-bold mb-0 text-success-emphasis">Current Operational Condition</h6>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold">
                          <?= htmlspecialchars($id['status']) ?>
                        </span>
                      </div>
                      <p class="text-secondary small mt-1 mb-0">
                        Asset is currently tracked as <strong><?= htmlspecialchars($id['status']) ?></strong> in <strong><?= htmlspecialchars($id['company_code']) ?></strong>
                        <?= !empty($custody['emp_name']) ? "under custody of <strong>" . htmlspecialchars($custody['emp_name']) . "</strong>." : "available in stock storage." ?>
                      </p>
                    </div>
                  </div>

                </div>
              </div>
            </div>
          </div>
        </div>

      <!-- Case 3: Empty Default State (Instructions & Fast Suggestions) -->
      <?php elseif (empty($matches) && empty($error_message)): ?>
        <div class="row justify-content-center">
          <div class="col-lg-8">
            <div class="card-custom text-center py-5 px-4">
              <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-circle" style="width: 72px; height: 72px; font-size: 2rem;">
                  <i class="fas fa-route"></i>
                </span>
              </div>
              <h4 class="fw-bold text-dark mb-2">Track Any Product's Complete Journey</h4>
              <p class="text-muted mx-auto mb-4" style="max-width: 540px;">
                Enter any <strong>Purbani Serial (e.g. HO-LAP-12)</strong>, <strong>Hardware Serial Number</strong>, or <strong>Challan Number</strong> in the search bar above to see its chronological journey from Requisition and Procurement to its current User and Maintenance logs.
              </p>

              <?php if (!empty($recent_assets)): ?>
                <div class="text-start mt-2 border-top pt-4">
                  <h6 class="fw-bold text-dark mb-3"><i class="fas fa-bolt text-warning me-1.5"></i> Recently Active Assets</h6>
                  <div class="row g-2">
                    <?php foreach (array_slice($recent_assets, 0, 6) as $ra): 
                        $sn = !empty($ra['purbani_serial_number']) ? $ra['purbani_serial_number'] : $ra['prd_serial_number'];
                    ?>
                      <div class="col-md-6">
                        <a href="product_journey.php?search=<?= urlencode($sn) ?>" class="card p-2.5 text-decoration-none border rounded-3 h-100 hover-shadow transition">
                          <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="tag-pill tag-purbani" style="font-size:0.75rem;"><?= htmlspecialchars($ra['purbani_serial_number'] ?: 'Asset') ?></span>
                            <span class="badge bg-light text-muted border" style="font-size:0.7rem;"><?= htmlspecialchars($ra['company_code']) ?></span>
                          </div>
                          <div class="fw-bold text-dark text-truncate" style="font-size:0.85rem;"><?= htmlspecialchars($ra['brand_model'] ?: $ra['item_name']) ?></div>
                          <div class="text-muted text-truncate" style="font-size:0.75rem;">
                            <?= !empty($ra['user_name']) ? "Assigned: " . htmlspecialchars($ra['user_name']) : "Status: " . htmlspecialchars($ra['status'] ?? 'In Stock') ?>
                          </div>
                        </a>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endif; ?>

    </main>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
