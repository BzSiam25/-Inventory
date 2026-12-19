<?php
// manage_companies.php
// Dynamic Company Management System
session_start();
require 'config.php';

// Check authentication
if (!isset($_SESSION['emp_id'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

if (!is_super_admin()) {
    $_SESSION['error'] = "Permission denied. Only Super Administrators can manage companies.";
    header("Location: dashboard.php");
    exit;
}

$is_admin = true;

// Handle POST operations
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (true) {
        $action = $_POST['action'];
        
        if ($action === 'add_company') {
            $company_code = strtoupper(trim($_POST['company_code'] ?? ''));
            $company_name = trim($_POST['company_name'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $contact_person = trim($_POST['contact_person'] ?? '');
            $contact_email = trim($_POST['contact_email'] ?? '');
            $contact_phone = trim($_POST['contact_phone'] ?? '');
            $is_active = isset($_POST['is_active']) ? 1 : 0;

            if (!empty($company_code) && !empty($company_name)) {
                try {
                    // Check duplicate code
                    $chk = $pdo->prepare("SELECT COUNT(*) FROM companies WHERE company_code = ?");
                    $chk->execute([$company_code]);
                    if ($chk->fetchColumn() > 0) {
                        throw new Exception("A company with code '{$company_code}' already exists.");
                    }

                    $stmt = $pdo->prepare("
                        INSERT INTO companies (company_code, company_name, address, contact_person, contact_email, contact_phone, is_active)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$company_code, $company_name, $address, $contact_person, $contact_email, $contact_phone, $is_active]);

                    // Create system notification if helper exists
                    if (file_exists('notification_helper.php')) {
                        require_once 'notification_helper.php';
                        if (function_exists('create_notification')) {
                            create_notification($pdo, 'System', 'New Company Added', "Added new company {$company_name} ({$company_code})", $_SESSION['emp_id'], 'Company', null, $company_name, 'manage_companies.php');
                        }
                    }

                    $_SESSION['success'] = "Company '{$company_name} ({$company_code})' added successfully.";
                    header("Location: manage_companies.php");
                    exit;
                } catch (Exception $e) {
                    $_SESSION['error'] = "Error: " . $e->getMessage();
                    header("Location: manage_companies.php");
                    exit;
                }
            } else {
                $_SESSION['error'] = "Company Code and Company Name are required.";
                header("Location: manage_companies.php");
                exit;
            }
        } elseif ($action === 'edit_company') {
            $id = (int)($_POST['company_id'] ?? 0);
            $company_code = strtoupper(trim($_POST['company_code'] ?? ''));
            $company_name = trim($_POST['company_name'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $contact_person = trim($_POST['contact_person'] ?? '');
            $contact_email = trim($_POST['contact_email'] ?? '');
            $contact_phone = trim($_POST['contact_phone'] ?? '');
            $is_active = isset($_POST['is_active']) ? 1 : 0;

            if ($id > 0 && !empty($company_code) && !empty($company_name)) {
                try {
                    // Check duplicate code on other IDs
                    $chk = $pdo->prepare("SELECT COUNT(*) FROM companies WHERE company_code = ? AND id != ?");
                    $chk->execute([$company_code, $id]);
                    if ($chk->fetchColumn() > 0) {
                        throw new Exception("Another company with code '{$company_code}' already exists.");
                    }

                    // Get old company code
                    $old_stmt = $pdo->prepare("SELECT company_code FROM companies WHERE id = ?");
                    $old_stmt->execute([$id]);
                    $old_code = $old_stmt->fetchColumn();

                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        UPDATE companies
                        SET company_code = ?, company_name = ?, address = ?, contact_person = ?, contact_email = ?, contact_phone = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$company_code, $company_name, $address, $contact_person, $contact_email, $contact_phone, $is_active, $id]);

                    // If company code changed, update assets table company_code
                    if (!empty($old_code) && $old_code !== $company_code) {
                        $upd_assets = $pdo->prepare("UPDATE assets SET company_code = ? WHERE company_code = ?");
                        $upd_assets->execute([$company_code, $old_code]);
                    }

                    $pdo->commit();
                    $_SESSION['success'] = "Company '{$company_name} ({$company_code})' updated successfully.";
                    header("Location: manage_companies.php");
                    exit;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $_SESSION['error'] = "Error: " . $e->getMessage();
                    header("Location: manage_companies.php");
                    exit;
                }
            }
        } elseif ($action === 'toggle_status') {
            $id = (int)($_POST['company_id'] ?? 0);
            if ($id > 0) {
                try {
                    $stmt = $pdo->prepare("UPDATE companies SET is_active = IF(is_active=1, 0, 1) WHERE id = ?");
                    $stmt->execute([$id]);
                    $_SESSION['success'] = "Company status toggled successfully.";
                    header("Location: manage_companies.php");
                    exit;
                } catch (Exception $e) {
                    $_SESSION['error'] = "Error: " . $e->getMessage();
                    header("Location: manage_companies.php");
                    exit;
                }
            }
        } elseif ($action === 'delete_company') {
            $id = (int)($_POST['company_id'] ?? 0);
            if ($id > 0) {
                try {
                    // Check if company has assets using safe scalar query
                    $chk = $pdo->prepare("
                        SELECT c.company_code, c.company_name,
                               (SELECT COUNT(*) FROM assets a WHERE a.company_code COLLATE utf8mb4_general_ci = c.company_code COLLATE utf8mb4_general_ci AND a.delete_flag = 0) as asset_count
                        FROM companies c
                        WHERE c.id = ?
                    ");
                    $chk->execute([$id]);
                    $info = $chk->fetch(PDO::FETCH_ASSOC);

                    if (!$info) {
                        throw new Exception("Company not found.");
                    }

                    if ((int)$info['asset_count'] > 0) {
                        throw new Exception("Cannot delete '{$info['company_name']}' because it has {$info['asset_count']} active assets assigned to it. Please reassign or transfer the assets first.");
                    }

                    $del = $pdo->prepare("DELETE FROM companies WHERE id = ?");
                    $del->execute([$id]);

                    $_SESSION['success'] = "Company '{$info['company_name']}' deleted successfully.";
                    header("Location: manage_companies.php");
                    exit;
                } catch (Exception $e) {
                    $_SESSION['error'] = $e->getMessage();
                    header("Location: manage_companies.php");
                    exit;
                }
            }
        }
    } else {
        $_SESSION['error'] = "Permission denied. Only administrators can manage companies.";
        header("Location: manage_companies.php");
        exit;
    }
}

// Fetch all companies with 100% collation-safe scalar subquery
$companies_list = [];
$total_companies = 0;
$active_companies = 0;
$total_assigned_assets = 0;

try {
    $stmt = $pdo->query("
        SELECT c.*,
               (SELECT COUNT(*) FROM assets a WHERE a.company_code COLLATE utf8mb4_general_ci = c.company_code COLLATE utf8mb4_general_ci AND a.delete_flag = 0 AND a.scrap_flag = 0) as asset_count
        FROM companies c
        ORDER BY c.id ASC
    ");
    $companies_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_companies = count($companies_list);
    foreach ($companies_list as $c) {
        if ($c['is_active']) $active_companies++;
        $total_assigned_assets += (int)$c['asset_count'];
    }
} catch (Exception $e) {
    $companies_list = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Companies - Purbani IT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

        .main-content-comp {
            height: 100vh;
            overflow-y: auto;
            padding: 1.25rem 1.5rem;
        }

        .main-content-comp::-webkit-scrollbar {
            width: 6px;
        }
        .main-content-comp::-webkit-scrollbar-track {
            background: #F1F5F9;
        }
        .main-content-comp::-webkit-scrollbar-thumb {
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

        .btn-add-comp {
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
        .btn-add-comp:hover {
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
        .icon-active { background: #F0FDF4; color: #16A34A; }
        .icon-inactive { background: #FEF2F2; color: #DC2626; }
        .icon-assets { background: #FAF5FF; color: #9333EA; }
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
        .btn-action-sm.btn-toggle:hover { background: #F1F5F9; color: #0F172A; }
        .btn-action-sm.btn-delete:hover { background: #FEF2F2; color: #DC2626; border-color: #FEE2E2; }
    </style>
    <link rel="stylesheet" href="css/admin_workspace_premium.css?v=20261028-3">
</head>
<body class="premium-admin-page">
<div class="container-fluid p-0">
  <div class="row g-0">
      <?php include 'sidebar.php'; ?>
      
      <div class="col-md-9 col-lg-10 main-content-comp">
          <div style="max-width: 1200px; margin: 0 auto;">
              
              <!-- Header Bar -->
              <div class="dashboard-header">
                  <div class="header-title-group">
                      <div class="header-icon-badge">
                          <i class="fas fa-building"></i>
                      </div>
                      <div>
                          <h1 class="dashboard-title">Company Units & Factories</h1>
                          <p class="dashboard-subtitle">Manage company codes, facilities, contact persons, and asset assignments</p>
                      </div>
                  </div>
                  <?php if ($is_admin): ?>
                  <button type="button" class="btn-add-comp" data-bs-toggle="modal" data-bs-target="#addCompanyModal">
                      <i class="fas fa-plus"></i> + Add New Company
                  </button>
                  <?php endif; ?>
              </div>

              <!-- Notifications -->
              <?php if (!empty($_SESSION['success'])): ?>
                  <div class="alert alert-success alert-dismissible fade show py-2 px-3 rounded-2 mb-3" style="font-size: 0.82rem;" role="alert">
                      <i class="fas fa-check-circle me-1.5"></i> <?= htmlspecialchars($_SESSION['success']) ?>
                      <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                  </div>
                  <?php unset($_SESSION['success']); ?>
              <?php endif; ?>

              <?php if (!empty($_SESSION['error'])): ?>
                  <div class="alert alert-danger alert-dismissible fade show py-2 px-3 rounded-2 mb-3" style="font-size: 0.82rem;" role="alert">
                      <i class="fas fa-exclamation-circle me-1.5"></i> <?= htmlspecialchars($_SESSION['error']) ?>
                      <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                  </div>
                  <?php unset($_SESSION['error']); ?>
              <?php endif; ?>

              <!-- Summary Stat Cards -->
              <div class="stats-grid">
                  <div class="stat-card">
                      <div class="stat-icon icon-total"><i class="fas fa-building"></i></div>
                      <div class="stat-info">
                          <h5>Total Companies</h5>
                          <p class="value"><?= number_format($total_companies) ?></p>
                      </div>
                  </div>
                  <div class="stat-card">
                      <div class="stat-icon icon-active"><i class="fas fa-circle-check"></i></div>
                      <div class="stat-info">
                          <h5>Active Units</h5>
                          <p class="value"><?= number_format($active_companies) ?></p>
                      </div>
                  </div>
                  <div class="stat-card">
                      <div class="stat-icon icon-inactive"><i class="fas fa-ban"></i></div>
                      <div class="stat-info">
                          <h5>Inactive Units</h5>
                          <p class="value"><?= number_format($total_companies - $active_companies) ?></p>
                      </div>
                  </div>
                  <div class="stat-card">
                      <div class="stat-icon icon-assets"><i class="fas fa-boxes"></i></div>
                      <div class="stat-info">
                          <h5>Total Assets</h5>
                          <p class="value"><?= number_format($total_assigned_assets) ?></p>
                      </div>
                  </div>
              </div>

              <!-- Filter / Search Section -->
              <div class="filter-section">
                  <div class="search-input-group">
                      <i class="fas fa-search"></i>
                      <input type="text" id="companySearch" class="form-control" placeholder="Search company code, name, location...">
                  </div>
                  <div class="text-muted" style="font-size: 0.78rem;">
                      Showing <strong><?= count($companies_list) ?></strong> business units
                  </div>
              </div>

              <!-- Companies Data Table -->
              <div class="table-container">
                  <div class="table-responsive">
                      <table class="table" id="companyTable">
                          <thead>
                              <tr>
                                  <th style="width: 40px;">#</th>
                                  <th style="width: 95px;">Code</th>
                                  <th>Company Full Name</th>
                                  <th>Address / Unit Location</th>
                                  <th>Contact Person</th>
                                  <th class="text-center" style="width: 80px;">Assets</th>
                                  <th class="text-center" style="width: 90px;">Status</th>
                                  <?php if ($is_admin): ?>
                                  <th class="text-end" style="width: 95px;">Actions</th>
                                  <?php endif; ?>
                              </tr>
                          </thead>
                          <tbody>
                              <?php if (!empty($companies_list)): ?>
                                  <?php foreach ($companies_list as $idx => $comp): ?>
                                  <tr class="comp-row">
                                      <td class="text-muted" style="font-size: 0.76rem;"><?= $idx + 1 ?></td>
                                      <td><span class="sn-chip"><?= htmlspecialchars($comp['company_code']) ?></span></td>
                                      <td>
                                          <div class="fw-semibold text-dark"><?= htmlspecialchars($comp['company_name']) ?></div>
                                          <div class="text-muted" style="font-size: 0.7rem;">Ref ID: <?= $comp['id'] ?></div>
                                      </td>
                                      <td class="text-muted"><?= htmlspecialchars($comp['address'] ?: '—') ?></td>
                                      <td>
                                          <?php if ($comp['contact_person'] || $comp['contact_phone']): ?>
                                              <div class="fw-medium text-dark"><?= htmlspecialchars($comp['contact_person'] ?: '—') ?></div>
                                              <small class="text-muted"><?= htmlspecialchars($comp['contact_phone'] ?: '') ?></small>
                                          <?php else: ?>
                                              <span class="text-muted">—</span>
                                          <?php endif; ?>
                                      </td>
                                      <td class="text-center">
                                          <span class="badge bg-light text-primary border px-2 py-1" style="font-size: 0.74rem;">
                                              <i class="fas fa-boxes me-1"></i> <?= number_format($comp['asset_count']) ?>
                                          </span>
                                      </td>
                                      <td class="text-center">
                                          <span class="badge-status <?= $comp['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                              <i class="fas <?= $comp['is_active'] ? 'fa-check' : 'fa-ban' ?>"></i>
                                              <?= $comp['is_active'] ? 'Active' : 'Inactive' ?>
                                          </span>
                                      </td>
                                      <?php if ($is_admin): ?>
                                      <td class="text-end">
                                          <div class="d-inline-flex gap-1">
                                              <!-- Edit Button -->
                                              <button type="button" class="btn-action-sm btn-edit edit-company-btn"
                                                      data-id="<?= $comp['id'] ?>"
                                                      data-code="<?= htmlspecialchars($comp['company_code']) ?>"
                                                      data-name="<?= htmlspecialchars($comp['company_name']) ?>"
                                                      data-address="<?= htmlspecialchars($comp['address'] ?: '') ?>"
                                                      data-person="<?= htmlspecialchars($comp['contact_person'] ?: '') ?>"
                                                      data-email="<?= htmlspecialchars($comp['contact_email'] ?: '') ?>"
                                                      data-phone="<?= htmlspecialchars($comp['contact_phone'] ?: '') ?>"
                                                      data-active="<?= $comp['is_active'] ?>"
                                                      title="Edit Company">
                                                  <i class="fas fa-pencil-alt"></i>
                                              </button>

                                              <!-- Toggle Status Form -->
                                              <form method="POST" class="d-inline" onsubmit="return confirm('Toggle status for <?= htmlspecialchars($comp['company_name']) ?>?');">
                                                  <input type="hidden" name="action" value="toggle_status">
                                                  <input type="hidden" name="company_id" value="<?= $comp['id'] ?>">
                                                  <button type="submit" class="btn-action-sm btn-toggle" title="Toggle Active/Inactive">
                                                      <i class="fas fa-power-off"></i>
                                                  </button>
                                              </form>

                                              <!-- Delete Form -->
                                              <?php if ((int)$comp['asset_count'] === 0): ?>
                                              <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to permanently delete <?= htmlspecialchars($comp['company_name']) ?>?');">
                                                  <input type="hidden" name="action" value="delete_company">
                                                  <input type="hidden" name="company_id" value="<?= $comp['id'] ?>">
                                                  <button type="submit" class="btn-action-sm btn-delete" title="Delete Company">
                                                      <i class="fas fa-trash"></i>
                                                  </button>
                                              </form>
                                              <?php else: ?>
                                              <button type="button" class="btn-action-sm btn-delete" disabled title="Cannot delete: <?= $comp['asset_count'] ?> assets assigned">
                                                  <i class="fas fa-trash" style="opacity: 0.3;"></i>
                                              </button>
                                              <?php endif; ?>
                                          </div>
                                      </td>
                                      <?php endif; ?>
                                  </tr>
                                  <?php endforeach; ?>
                              <?php else: ?>
                                  <tr><td colspan="8" class="text-center text-muted py-4">No companies found in database.</td></tr>
                              <?php endif; ?>
                          </tbody>
                      </table>
                  </div>
              </div>

          </div>
      </div>
  </div>
</div>

<!-- MODAL: ADD NEW COMPANY -->
<div class="modal fade" id="addCompanyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <form method="POST">
                <input type="hidden" name="action" value="add_company">
                <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                    <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;"><i class="fas fa-building text-primary me-1.5"></i> Add New Company Unit</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Company Code *</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem; text-transform: uppercase;" name="company_code" placeholder="e.g. PFL" required maxlength="20">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Company Full Name *</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="company_name" placeholder="e.g. Purbani Fabrics LTD." required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Address / Unit Location</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="address" placeholder="e.g. Gazipur, Dhaka">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Contact Person</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="contact_person" placeholder="Name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Contact Phone</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="contact_phone" placeholder="Phone / Mobile">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Contact Email</label>
                            <input type="email" class="form-control" style="height: 34px; font-size: 0.82rem;" name="contact_email" placeholder="email@purbani.com">
                        </div>
                        <div class="col-12 mt-2 pt-2 border-top">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="addActiveSwitch" checked>
                                <label class="form-check-label fw-semibold text-secondary" for="addActiveSwitch" style="font-size: 0.76rem;">Active (Visible across all dropdowns &amp; menus)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary" style="font-weight: 600;"><i class="fas fa-check me-1"></i> Save Company</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDIT COMPANY -->
<div class="modal fade" id="editCompanyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <form method="POST">
                <input type="hidden" name="action" value="edit_company">
                <input type="hidden" name="company_id" id="editCompanyId">
                <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                    <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;"><i class="fas fa-edit text-primary me-1.5"></i> Edit Company Unit</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Company Code *</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem; text-transform: uppercase;" name="company_code" id="editCompanyCode" required maxlength="20">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Company Full Name *</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="company_name" id="editCompanyName" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Address / Unit Location</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="address" id="editAddress">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Contact Person</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="contact_person" id="editContactPerson">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Contact Phone</label>
                            <input type="text" class="form-control" style="height: 34px; font-size: 0.82rem;" name="contact_phone" id="editContactPhone">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Contact Email</label>
                            <input type="email" class="form-control" style="height: 34px; font-size: 0.82rem;" name="contact_email" id="editContactEmail">
                        </div>
                        <div class="col-12 mt-2 pt-2 border-top">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="editActiveSwitch">
                                <label class="form-check-label fw-semibold text-secondary" for="editActiveSwitch" style="font-size: 0.76rem;">Active (Visible across all dropdowns &amp; menus)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary" style="font-weight: 600;"><i class="fas fa-check me-1"></i> Update Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Real-time table search
    document.getElementById('companySearch')?.addEventListener('input', function() {
        const term = this.value.toLowerCase().trim();
        document.querySelectorAll('.comp-row').forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(term) ? '' : 'none';
        });
    });

    // Populate Edit Modal
    const editModal = new bootstrap.Modal(document.getElementById('editCompanyModal'));
    document.querySelectorAll('.edit-company-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('editCompanyId').value = this.dataset.id;
            document.getElementById('editCompanyCode').value = this.dataset.code;
            document.getElementById('editCompanyName').value = this.dataset.name;
            document.getElementById('editAddress').value = this.dataset.address;
            document.getElementById('editContactPerson').value = this.dataset.person;
            document.getElementById('editContactEmail').value = this.dataset.email;
            document.getElementById('editContactPhone').value = this.dataset.phone;
            document.getElementById('editActiveSwitch').checked = this.dataset.active == '1';
            editModal.show();
        });
    });
});
</script>
</body>
</html>
