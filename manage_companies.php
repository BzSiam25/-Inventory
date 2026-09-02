<?php
// manage_companies.php
// Dynamic Company Management System
session_start();
require 'config.php';

// Check authentication
if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit;
}

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');

// Handle POST operations
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($is_admin) {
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
    <title>Company Management - IT Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; font-size: 12.5px; background: #f8fafc; color: #1e293b; margin: 0; line-height: 1.45; }
        .pw { padding: 18px 24px; animation: fadeIn .25s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

        .page-title { font-size: 1.15rem; font-weight: 700; color: #0f172a; letter-spacing: -.3px; margin-bottom: 2px; }
        .page-desc { font-size: .78rem; color: #64748b; margin: 0; }

        .stat-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; text-align: center; box-shadow: 0 1px 3px rgba(0,0,0,.02); }
        .stat-card .v { font-size: 1.25rem; font-weight: 800; line-height: 1.1; margin-bottom: 2px; }
        .stat-card .l { font-size: .72rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; }

        .main-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px 20px; box-shadow: 0 1px 3px rgba(0,0,0,.02); }
        
        .table-custom { font-size: .78rem; border-collapse: separate; border-spacing: 0; }
        .table-custom th { background: #f8fafc; color: #475569; font-weight: 700; padding: 8px 12px; border-bottom: 1px solid #e2e8f0; font-size: .75rem; white-space: nowrap; }
        .table-custom td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .table-custom tr:hover td { background: #f8fafc; }

        .code-badge { font-family: monospace; font-size: .76rem; font-weight: 700; padding: 3px 8px; border-radius: 5px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .badge-active { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; font-size: .7rem; font-weight: 600; padding: 3px 7px; border-radius: 4px; }
        .badge-inactive { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; font-size: .7rem; font-weight: 600; padding: 3px 7px; border-radius: 4px; }

        .btn-action { width: 28px; height: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; font-size: .75rem; transition: all .15s; }
        .btn-custom { padding: 6px 14px; font-size: .78rem; font-weight: 600; border-radius: 6px; }

        .form-label { font-size: .76rem; font-weight: 600; color: #334155; margin-bottom: 3px; }
        .form-control, .form-select { font-size: .8rem; height: 36px; border-radius: 6px; border: 1px solid #cbd5e1; }
        .form-control:focus, .form-select:focus { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37,99,235,.15); }
    </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
      <?php include 'sidebar.php'; ?>
      <div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; overflow-y: auto;">
          <?php $page_icon = 'fas fa-building'; include 'header.php'; ?>
          <div class="pw">
              
              <!-- Header Bar -->
              <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                  <div>
                      <h1 class="page-title">Company Management</h1>
                      <p class="page-desc">Add, edit, and manage dynamic company units across Purbani Group.</p>
                  </div>
                  <?php if ($is_admin): ?>
                  <button type="button" class="btn btn-primary btn-custom" data-bs-toggle="modal" data-bs-target="#addCompanyModal">
                      <i class="fas fa-plus me-1"></i> Add New Company
                  </button>
                  <?php endif; ?>
              </div>

              <!-- Summary Stat Cards -->
              <div class="row g-2 mb-3">
                  <div class="col-6 col-md-3">
                      <div class="stat-card">
                          <div class="v text-primary"><?= number_format($total_companies) ?></div>
                          <div class="l">Total Companies</div>
                      </div>
                  </div>
                  <div class="col-6 col-md-3">
                      <div class="stat-card">
                          <div class="v text-success"><?= number_format($active_companies) ?></div>
                          <div class="l">Active Units</div>
                      </div>
                  </div>
                  <div class="col-6 col-md-3">
                      <div class="stat-card">
                          <div class="v text-warning"><?= number_format($total_companies - $active_companies) ?></div>
                          <div class="l">Inactive Units</div>
                      </div>
                  </div>
                  <div class="col-6 col-md-3">
                      <div class="stat-card">
                          <div class="v text-dark"><?= number_format($total_assigned_assets) ?></div>
                          <div class="l">Total Assets</div>
                      </div>
                  </div>
              </div>

              <!-- Companies Data Table -->
              <div class="main-card">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                      <h6 class="fw-bold mb-0" style="font-size: .88rem; color: #0f172a;"><i class="fas fa-list text-primary me-2"></i>Company Units Directory</h6>
                      <span class="text-secondary" style="font-size: .74rem;"><?= count($companies_list) ?> entries found</span>
                  </div>

                  <div class="table-responsive">
                      <table class="table table-custom mb-0">
                          <thead>
                              <tr>
                                  <th style="width: 45px;">#</th>
                                  <th style="width: 110px;">Short Code</th>
                                  <th>Company Full Name</th>
                                  <th>Address / Location</th>
                                  <th>Contact Person</th>
                                  <th class="text-center" style="width: 100px;">Assets</th>
                                  <th class="text-center" style="width: 90px;">Status</th>
                                  <?php if ($is_admin): ?>
                                  <th class="text-end" style="width: 110px;">Actions</th>
                                  <?php endif; ?>
                              </tr>
                          </thead>
                          <tbody>
                              <?php if (!empty($companies_list)): ?>
                                  <?php foreach ($companies_list as $idx => $comp): ?>
                                  <tr>
                                      <td class="text-secondary"><?= $idx + 1 ?></td>
                                      <td><span class="code-badge"><?= htmlspecialchars($comp['company_code']) ?></span></td>
                                      <td>
                                          <strong class="text-dark"><?= htmlspecialchars($comp['company_name']) ?></strong>
                                          <div class="text-secondary" style="font-size: .7rem;">ID: <?= $comp['id'] ?></div>
                                      </td>
                                      <td class="text-secondary"><?= htmlspecialchars($comp['address'] ?: '—') ?></td>
                                      <td>
                                          <?php if ($comp['contact_person'] || $comp['contact_phone']): ?>
                                              <div><?= htmlspecialchars($comp['contact_person'] ?: '—') ?></div>
                                              <small class="text-secondary"><?= htmlspecialchars($comp['contact_phone'] ?: '') ?></small>
                                          <?php else: ?>
                                              <span class="text-secondary">—</span>
                                          <?php endif; ?>
                                      </td>
                                      <td class="text-center">
                                          <a href="item.php?company=<?= urlencode($comp['company_code']) ?>&action=view&category=laptop" class="badge bg-light text-dark border text-decoration-none px-2 py-1" title="View assets in this company">
                                              <i class="fas fa-boxes text-secondary me-1"></i> <?= number_format($comp['asset_count']) ?>
                                          </a>
                                      </td>
                                      <td class="text-center">
                                          <?php if ($comp['is_active']): ?>
                                              <span class="badge-active"><i class="fas fa-check-circle me-1"></i>Active</span>
                                          <?php else: ?>
                                              <span class="badge-inactive"><i class="fas fa-ban me-1"></i>Inactive</span>
                                          <?php endif; ?>
                                      </td>
                                      <?php if ($is_admin): ?>
                                      <td class="text-end">
                                          <div class="d-inline-flex gap-1">
                                              <!-- Edit Button -->
                                              <button type="button" class="btn btn-outline-primary btn-action edit-company-btn"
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
                                                  <button type="submit" class="btn btn-outline-secondary btn-action" title="Toggle Active/Inactive">
                                                      <i class="fas fa-power-off"></i>
                                                  </button>
                                              </form>

                                              <!-- Delete Form -->
                                              <?php if ((int)$comp['asset_count'] === 0): ?>
                                              <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to permanently delete <?= htmlspecialchars($comp['company_name']) ?>?');">
                                                  <input type="hidden" name="action" value="delete_company">
                                                  <input type="hidden" name="company_id" value="<?= $comp['id'] ?>">
                                                  <button type="submit" class="btn btn-outline-danger btn-action" title="Delete Company">
                                                      <i class="fas fa-trash"></i>
                                                  </button>
                                              </form>
                                              <?php else: ?>
                                              <button type="button" class="btn btn-outline-secondary btn-action" disabled title="Cannot delete: <?= $comp['asset_count'] ?> assets assigned">
                                                  <i class="fas fa-trash" style="opacity: .4;"></i>
                                              </button>
                                              <?php endif; ?>
                                          </div>
                                      </td>
                                      <?php endif; ?>
                                  </tr>
                                  <?php endforeach; ?>
                              <?php else: ?>
                                  <tr><td colspan="8" class="text-center text-secondary py-4">No companies found in database.</td></tr>
                              <?php endif; ?>
                          </tbody>
                      </table>
                  </div>
              </div>

          </div>
      </div>
  </div>
</div>

<!-- ========================================== -->
<!-- MODAL: ADD NEW COMPANY                    -->
<!-- ========================================== -->
<div class="modal fade" id="addCompanyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 10px; border: 1px solid #cbd5e1;">
            <form method="POST">
                <input type="hidden" name="action" value="add_company">
                <div class="modal-header py-2 px-3 bg-light border-bottom">
                    <h6 class="modal-title fw-bold" style="font-size: .88rem;"><i class="fas fa-building text-primary me-2"></i>Add New Company Unit</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" style="font-size: .7rem;"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Company Code *</label>
                            <input type="text" class="form-control" name="company_code" placeholder="e.g. PFL" required maxlength="20" style="text-transform: uppercase;">
                            <div class="text-secondary" style="font-size: .68rem;">Short unique code</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Company Full Name *</label>
                            <input type="text" class="form-control" name="company_name" placeholder="e.g. Purbani Fabrics LTD." required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address / Unit Location</label>
                            <input type="text" class="form-control" name="address" placeholder="e.g. Gazipur, Dhaka">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="contact_person" placeholder="Name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" class="form-control" name="contact_phone" placeholder="Phone / Mobile">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Contact Email</label>
                            <input type="email" class="form-control" name="contact_email" placeholder="email@purbani.com">
                        </div>
                        <div class="col-12 mt-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="addActiveSwitch" checked>
                                <label class="form-check-label fw-bold text-secondary" for="addActiveSwitch" style="font-size: .78rem;">Active (Visible across all dropdowns &amp; menus)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-outline-secondary btn-custom" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-custom"><i class="fas fa-check me-1"></i> Save Company</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL: EDIT COMPANY                       -->
<!-- ========================================== -->
<div class="modal fade" id="editCompanyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 10px; border: 1px solid #cbd5e1;">
            <form method="POST">
                <input type="hidden" name="action" value="edit_company">
                <input type="hidden" name="company_id" id="editCompanyId">
                <div class="modal-header py-2 px-3 bg-light border-bottom">
                    <h6 class="modal-title fw-bold" style="font-size: .88rem;"><i class="fas fa-edit text-primary me-2"></i>Edit Company Unit</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" style="font-size: .7rem;"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Company Code *</label>
                            <input type="text" class="form-control" name="company_code" id="editCompanyCode" required maxlength="20" style="text-transform: uppercase;">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Company Full Name *</label>
                            <input type="text" class="form-control" name="company_name" id="editCompanyName" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address / Unit Location</label>
                            <input type="text" class="form-control" name="address" id="editAddress">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Person</label>
                            <input type="text" class="form-control" name="contact_person" id="editContactPerson">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" class="form-control" name="contact_phone" id="editContactPhone">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Contact Email</label>
                            <input type="email" class="form-control" name="contact_email" id="editContactEmail">
                        </div>
                        <div class="col-12 mt-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="editActiveSwitch">
                                <label class="form-check-label fw-bold text-secondary" for="editActiveSwitch" style="font-size: .78rem;">Active (Visible across all dropdowns &amp; menus)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-outline-secondary btn-custom" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-custom"><i class="fas fa-save me-1"></i> Update Company</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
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
            document.getElementById('editActiveSwitch').checked = (this.dataset.active == 1);
            editModal.show();
        });
    });
});
</script>
</body>
</html>
