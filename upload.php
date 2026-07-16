<?php
// upload.php
// Enterprise Bulk Upload Center and 7-Step Import Wizard.
session_start();

if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

include('config.php');
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// AJAX Endpoint: Fetch columns dynamically based on selected category schema
if (isset($_GET['action']) && $_GET['action'] === 'get_columns') {
    header('Content-Type: application/json');
    $category = $_GET['category'] ?? '';
    
    // Map category value to database table name
    $table_name = strtolower(str_replace(['-', ' '], '_', trim($category)));
    
    // Whitelist tables to prevent SQL Injection
    $valid_tables = [
        'server', 'laptop', 'desktop_pc', 'printer', 'scanner', 'router_and_ap',
        'switch', 'photocopier', 'dvr_nvr', 'cctv', 'projector', 'pabx',
        'attendance_device', 'accessories_and_others', 'scrap'
    ];
    
    if (!in_array($table_name, $valid_tables)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid category or table selected.']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table_name`");
        $stmt->execute();
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $protected_fields = ['id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'h_w_replace_history', 'created_at', 'updated_at'];
        $system_fields = ['serial_no', 'purbani_serial_number', 'item_name', 'emp_id', 'date_and_time'];
        
        $response_cols = [];
        foreach ($columns as $col) {
            $col_name = $col['Field'];
            
            $classification = 'user_editable';
            if (in_array($col_name, $protected_fields)) {
                $classification = 'protected';
            } elseif (in_array($col_name, $system_fields)) {
                $classification = 'system_generated';
            }
            
            $label = str_replace('_', ' ', ucwords($col_name));
            $required = ($col['Null'] === 'NO' && $col['Default'] === null && strpos($col['Extra'], 'auto_increment') === false);
            
            $response_cols[] = [
                'name' => $col_name,
                'label' => $label,
                'required' => $required,
                'type' => $classification
            ];
        }
        
        echo json_encode(['status' => 'success', 'columns' => $response_cols]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Fetch all upload history logs from the database
$upload_history_logs = [];
try {
    $stmt = $pdo->query("SELECT id, file_name, uploaded_by, DATE_FORMAT(upload_time, '%Y-%m-%d %h:%i:%s %p') as upload_time_formatted, category, total_rows, inserted_rows, skipped_rows, failed_rows FROM upload_history ORDER BY id DESC");
    $upload_history_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Table may not exist or query fails
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Bulk Upload Center - Enterprise Inventory</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- Load SheetJS for Excel Reading and Writing -->
  <script src="js/xlsx.full.min.js"></script>
  <style>
      body {
          font-family: 'Inter', sans-serif;
          background-color: #f8fafc;
          color: #0f172a;
          margin: 0;
      }
      .page-wrapper {
          padding: 24px;
          animation: erpFadeIn 0.35s ease-out;
      }
      @keyframes erpFadeIn {
          from { opacity: 0; transform: translateY(10px); }
          to { opacity: 1; transform: translateY(0); }
      }
      
      /* Stepper Progress Steps */
      .wizard-stepper {
          position: relative;
          display: flex;
          justify-content: space-between;
          align-items: center;
      }
      .wizard-step {
          z-index: 2;
          text-align: center;
          background: #ffffff;
          padding: 0 8px;
      }
      .wizard-step-circle {
          width: 32px;
          height: 32px;
          border-radius: 50%;
          background-color: #e2e8f0;
          color: #64748b;
          display: flex;
          align-items: center;
          justify-content: center;
          font-weight: 700;
          margin: 0 auto 8px auto;
          font-size: 0.85rem;
          border: 2px solid #e2e8f0;
          transition: all 0.25s ease;
      }
      .wizard-step-label {
          font-size: 0.7rem;
          font-weight: 600;
          color: #64748b;
          transition: all 0.25s ease;
      }
      .wizard-step.active .wizard-step-circle {
          background-color: #2563eb;
          color: #ffffff;
          border-color: #2563eb;
          box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
      }
      .wizard-step.active .wizard-step-label {
          color: #2563eb;
          font-weight: 700;
      }
      .wizard-step.completed .wizard-step-circle {
          background-color: #10b981;
          color: #ffffff;
          border-color: #10b981;
      }
      .wizard-step.completed .wizard-step-label {
          color: #10b981;
      }
      .wizard-stepper-line {
          position: absolute;
          top: 16px;
          left: 30px;
          right: 30px;
          height: 2px;
          background-color: #e2e8f0;
          z-index: 1;
      }
      
      /* Drag & Drop */
      .bulk-dropzone {
          border: 2px dashed #cbd5e1;
          border-radius: 12px;
          background-color: #f8fafc;
          padding: 50px 20px;
          text-align: center;
          cursor: pointer;
          transition: all 0.2s ease;
      }
      .bulk-dropzone:hover, .bulk-dropzone.dragover {
          border-color: #2563eb;
          background-color: rgba(37, 99, 235, 0.02);
      }
      .bulk-dropzone i {
          font-size: 3rem;
          color: #64748b;
          margin-bottom: 16px;
      }
      .bulk-dropzone.dragover i, .bulk-dropzone:hover i {
          color: #2563eb;
      }
      .bulk-dropzone p {
          margin: 0;
          font-size: 1rem;
          color: #0f172a;
          font-weight: 600;
      }
      .bulk-dropzone span {
          font-size: 0.85rem;
          color: #64748b;
          display: block;
          margin-top: 6px;
      }

      /* Stats cards */
      .bulk-stats-grid {
          display: grid;
          grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
          gap: 16px;
          margin-bottom: 24px;
      }
      .bulk-stat-card {
          background: #f8fafc;
          border: 1px solid #e2e8f0;
          border-radius: 12px;
          padding: 16px;
          text-align: center;
      }
      .bulk-stat-card .val {
          font-size: 1.5rem;
          font-weight: 800;
          color: #0f172a;
          line-height: 1.2;
      }
      .bulk-stat-card .lbl {
          font-size: 0.75rem;
          color: #64748b;
          font-weight: 600;
          margin-top: 4px;
      }
      .bulk-stat-card.stat-valid .val { color: #16a34a; }
      .bulk-stat-card.stat-invalid .val { color: #dc2626; }
      .bulk-stat-card.stat-duplicate .val { color: #d97706; }

      /* Table Container */
      .bulk-preview-container {
          border: 1px solid #e2e8f0;
          border-radius: 12px;
          overflow-x: auto;
          overflow-y: auto;
          max-height: 350px;
          margin-bottom: 24px;
      }
      .bulk-preview-container table {
          width: 100%;
          margin-bottom: 0;
          font-size: 0.85rem;
          border-collapse: separate;
          border-spacing: 0;
      }
      .bulk-preview-container th {
          background-color: #f8fafc;
          color: #475569;
          font-weight: 700;
          padding: 12px 16px;
          border-bottom: 1px solid #e2e8f0;
          position: sticky;
          top: 0;
          z-index: 10;
      }
      .bulk-preview-container td {
          padding: 10px 16px;
          border-bottom: 1px solid #f1f5f9;
          color: #334155;
          white-space: nowrap;
      }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
      <!-- Sidebar -->
      <?php include 'sidebar.php'; ?>
      
      <!-- Main Content -->
      <div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; overflow-y: auto;">
          <?php include 'header.php'; ?>
          
          <div class="page-wrapper">
              <!-- Header Section -->
              <div class="mb-4">
                  <h1 class="h3 font-weight-bold mb-1" style="font-weight: 800; color: #0f172a; letter-spacing: -0.5px;">BULK UPLOAD CENTER</h1>
                  <p class="text-secondary mb-0" style="font-size: 0.85rem;">Import dynamic Excel and CSV inventory files into database categories.</p>
              </div>
              
              <!-- 7-Step Import Wizard Card -->
              <div class="card shadow-sm p-4 mb-4" style="border-radius: 16px; border: 1px solid #e2e8f0; background: #ffffff;">
                  <div class="wizard-stepper d-flex justify-content-between align-items-center mb-5 position-relative">
                      <div class="wizard-step active" data-step="1">
                          <div class="wizard-step-circle">1</div>
                          <div class="wizard-step-label">Select Company</div>
                      </div>
                      <div class="wizard-step" data-step="2">
                          <div class="wizard-step-circle">2</div>
                          <div class="wizard-step-label">Choose Category</div>
                      </div>
                      <div class="wizard-step" data-step="3">
                          <div class="wizard-step-circle">3</div>
                          <div class="wizard-step-label">Excel Template</div>
                      </div>
                      <div class="wizard-step" data-step="4">
                          <div class="wizard-step-circle">4</div>
                          <div class="wizard-step-label">Upload File</div>
                      </div>
                      <div class="wizard-step" data-step="5">
                          <div class="wizard-step-circle">5</div>
                          <div class="wizard-step-label">Validate Schema</div>
                      </div>
                      <div class="wizard-step" data-step="6">
                          <div class="wizard-step-circle">6</div>
                          <div class="wizard-step-label">Preview & Audit</div>
                      </div>
                      <div class="wizard-step" data-step="7">
                          <div class="wizard-step-circle">7</div>
                          <div class="wizard-step-label">Database Import</div>
                      </div>
                      <!-- Stepper Line -->
                      <div class="wizard-stepper-line"></div>
                  </div>

                  <!-- Wizard Content Panes -->
                  <div class="wizard-panes">
                      <!-- Step 1: Select Company -->
                      <div class="wizard-pane active" id="paneStep1">
                          <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-building text-primary me-2"></i>Step 1: Select Target Company</h5>
                          <p class="text-secondary" style="font-size: 0.85rem;">Select the company database branch where your imported assets will be registered.</p>
                          <div class="mb-4" style="max-width: 500px;">
                              <label class="form-label font-weight-bold" style="color: #334155; font-size: 0.85rem;">Target Company *</label>
                              <select class="form-select" id="wizardCompany" style="height: 46px; border-radius: 10px;">
                                  <option value="" disabled selected>-- Select Company --</option>
                                  <?php
                                  $companies = get_factory_names();
                                  foreach ($companies as $code => $name) {
                                      echo "<option value='" . htmlspecialchars($code) . "'>" . htmlspecialchars($name) . " (" . htmlspecialchars($code) . ")</option>";
                                  }
                                  ?>
                              </select>
                          </div>
                      </div>

                      <!-- Step 2: Select Asset Category -->
                      <div class="wizard-pane" id="paneStep2" style="display: none;">
                          <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-boxes text-primary me-2"></i>Step 2: Choose Asset Category</h5>
                          <p class="text-secondary" style="font-size: 0.85rem;">Select the asset type category. This determines the database table, schema rules, and template columns.</p>
                          <div class="mb-4" style="max-width: 500px;">
                              <label class="form-label font-weight-bold" style="color: #334155; font-size: 0.85rem;">Asset Category *</label>
                              <select class="form-select" id="wizardCategory" style="height: 46px; border-radius: 10px;">
                                  <option value="" disabled selected>-- Select Category --</option>
                                  <option value="server">Server</option>
                                  <option value="laptop">Laptop</option>
                                  <option value="desktop_pc">Desktop PC</option>
                                  <option value="printer">Printer</option>
                                  <option value="scanner">Scanner</option>
                                  <option value="router_and_ap">Router and AP</option>
                                  <option value="switch">Switch</option>
                                  <option value="photocopier">Photocopier</option>
                                  <option value="dvr_nvr">DVR NVR</option>
                                  <option value="cctv">CCTV Camera</option>
                                  <option value="projector">Projector</option>
                                  <option value="pabx">PABX</option>
                                  <option value="attendance_device">Attendance Device</option>
                                  <option value="accessories_and_others">Accessories and Others</option>
                                  <option value="scrap">Scrap</option>
                              </select>
                          </div>
                      </div>

                      <!-- Step 3: Download Template -->
                      <div class="wizard-pane" id="paneStep3" style="display: none;">
                          <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-file-excel text-success me-2"></i>Step 3: Download Excel Template</h5>
                          <p class="text-secondary" style="font-size: 0.85rem;">Download the dynamically generated Excel structure for your target category to ensure accurate header mapping.</p>
                          <div class="p-4 bg-light border rounded mb-4" style="border-radius: 12px; max-width: 600px;">
                              <h6 class="font-weight-bold text-dark"><i class="fas fa-info-circle text-primary me-2"></i>Dynamic Columns Configured:</h6>
                              <p class="text-secondary mb-3" style="font-size: 0.8rem;" id="templateInfoText">Loading columns...</p>
                              <button type="button" class="btn btn-success font-weight-bold" id="btnDownloadTemplate">
                                  <i class="fas fa-file-download me-1"></i> Download Template (.xlsx)
                              </button>
                          </div>
                      </div>

                      <!-- Step 4: Upload Excel File -->
                      <div class="wizard-pane" id="paneStep4" style="display: none;">
                          <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-cloud-upload-alt text-primary me-2"></i>Step 4: Upload Excel File</h5>
                          <p class="text-secondary" style="font-size: 0.85rem;">Drag and drop your populated spreadsheet here or browse from your computer.</p>
                          <div class="mb-4">
                              <div class="bulk-dropzone p-5 text-center" id="wizardDropzone">
                                  <i class="fas fa-file-excel text-success mb-3"></i>
                                  <p class="font-weight-bold m-0" style="color: #0f172a;">Drag and drop your Excel (.xlsx, .xls) or CSV file here</p>
                                  <span style="font-size: 0.85rem; color: #64748b;">or click to browse from your computer</span>
                                  <input type="file" id="wizardFileInput" accept=".xlsx, .xls, .csv" class="d-none" />
                              </div>
                          </div>
                          <!-- File Details Card -->
                          <div class="card p-3 border shadow-none mb-3 d-none" id="fileDetailsCard" style="border-radius: 12px; background-color: #f8fafc; max-width: 600px;">
                              <h6 class="font-weight-bold mb-2 text-dark"><i class="fas fa-file-invoice text-primary me-2"></i>Selected File details:</h6>
                              <table class="table table-sm table-borderless mb-0" style="font-size: 0.85rem;">
                                  <tr><td class="text-secondary font-weight-bold" style="width: 30%;">File Name:</td><td id="anaFileName" class="text-dark font-weight-bold">-</td></tr>
                                  <tr><td class="text-secondary font-weight-bold">File Size:</td><td id="anaFileSize">-</td></tr>
                                  <tr><td class="text-secondary font-weight-bold">Total Rows:</td><td id="anaTotalRows">-</td></tr>
                                  <tr><td class="text-secondary font-weight-bold">Last Modified:</td><td id="anaLastModified">-</td></tr>
                              </table>
                          </div>
                      </div>

                      <!-- Step 5: Validate Excel -->
                      <div class="wizard-pane" id="paneStep5" style="display: none;">
                          <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-shield-alt text-warning me-2"></i>Step 5: Validate Schema & Columns</h5>
                          <p class="text-secondary" style="font-size: 0.85rem;">Auditing headers and structure mappings before database validation occurs.</p>
                          <div class="card p-4 border shadow-none mb-4 text-center" id="validationSpinnerCard" style="border-radius: 12px; background-color: #f8fafc;">
                              <div class="spinner-border text-primary mb-3" role="status">
                                  <span class="visually-hidden">Validating...</span>
                              </div>
                              <h6 class="font-weight-bold text-primary mb-1">Performing Validation Audits...</h6>
                              <p class="text-secondary mb-0" style="font-size: 0.8rem;">Verifying missing columns, duplicate serial numbers, employee registries, and format types.</p>
                          </div>
                          <div class="card p-3 mb-3 border shadow-none d-none" id="validationResultCard" style="border-radius: 12px;">
                              <h6 class="font-weight-bold mb-2 text-secondary" style="font-size: 0.85rem;">Validation Diagnostics:</h6>
                              <div class="row g-2" style="font-size: 0.8rem;">
                                  <div class="col-md-4">
                                      <div class="p-2 bg-light border rounded">
                                          <strong class="text-success"><i class="fas fa-check-circle me-1"></i>Mapped Columns</strong>
                                          <div id="colMappedList" class="mt-1 overflow-auto" style="max-height: 120px; line-height: 1.5;">-</div>
                                      </div>
                                  </div>
                                  <div class="col-md-4">
                                      <div class="p-2 bg-light border rounded">
                                          <strong class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>Missing Required Columns</strong>
                                          <div id="colMissingList" class="mt-1 overflow-auto" style="max-height: 120px; line-height: 1.5;">-</div>
                                      </div>
                                  </div>
                                  <div class="col-md-4">
                                      <div class="p-2 bg-light border rounded" id="colExtraListCard">
                                          <strong class="text-danger" id="colExtraTitle"><i class="fas fa-times-circle me-1"></i>Unmapped Columns</strong>
                                          <div id="colExtraList" class="mt-1 overflow-auto" style="max-height: 120px; line-height: 1.5;">-</div>
                                      </div>
                                  </div>
                              </div>
                          </div>
                      </div>

                      <!-- Step 6: Preview Records -->
                      <div class="wizard-pane" id="paneStep6" style="display: none;">
                          <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-search text-info me-2"></i>Step 6: Preview & Row-Level Audit</h5>
                          <p class="text-secondary" style="font-size: 0.85rem;">Audit the validation results of each row. Row errors will cause the row to be skipped on import.</p>
                          
                          <!-- Schema Error Alert (Strict 1:1 policy) -->
                          <div class="alert alert-danger text-start d-none" id="schemaErrorAlert" style="border-radius: 12px; font-size: 0.85rem; border: 1px solid #f5c6cb;">
                              <h6 class="font-weight-bold alert-heading mb-2 text-danger"><i class="fas fa-times-circle me-2"></i>Strict 1:1 Mapping Policy Error</h6>
                              <p class="mb-2" style="font-size: 0.8rem; line-height: 1.4;">The uploaded Excel file contains columns that cannot be mapped to the target database table schema. Under our strict data integrity policy, all columns must map correctly before import is allowed.</p>
                              <div class="table-responsive">
                                  <table class="table table-sm table-bordered mb-0 bg-white" style="font-size: 0.8rem;">
                                      <thead>
                                          <tr class="table-danger">
                                              <th>Excel Column Name</th>
                                              <th>Expected Database Column</th>
                                              <th>Reason for Failure</th>
                                          </tr>
                                      </thead>
                                      <tbody id="schemaErrorTableBody">
                                      </tbody>
                                  </table>
                              </div>
                          </div>

                          <div class="bulk-stats-grid mb-3">
                              <div class="bulk-stat-card border">
                                  <div class="val" id="wizardTotalRowsVal">0</div>
                                  <div class="lbl">Total Rows</div>
                              </div>
                              <div class="bulk-stat-card stat-valid border">
                                  <div class="val" id="wizardValidRowsVal">0</div>
                                  <div class="lbl">Valid Rows</div>
                              </div>
                              <div class="bulk-stat-card stat-invalid border">
                                  <div class="val" id="wizardInvalidRowsVal">0</div>
                                  <div class="lbl">Invalid Rows</div>
                              </div>
                              <div class="bulk-stat-card stat-duplicate border">
                                  <div class="val" id="wizardDuplicateRowsVal">0</div>
                                  <div class="lbl">Duplicate Serials</div>
                              </div>
                          </div>
                          
                          <h6 class="font-weight-bold mb-2 text-secondary" style="font-size: 0.85rem;">Audit Trails Log Table:</h6>
                          <div class="bulk-preview-container mb-3" style="max-height: 250px;">
                              <table class="table table-sm text-start" id="wizardValidationTable">
                                  <thead>
                                      <tr>
                                          <th style="width: 15%;">Row #</th>
                                          <th style="width: 15%;">Status</th>
                                          <th style="width: 70%;">Logs & Failures Details</th>
                                      </tr>
                                  </thead>
                                  <tbody>
                                      <!-- Row validations -->
                                  </tbody>
                              </table>
                          </div>
                      </div>

                      <!-- Step 7: Import Into Database -->
                      <div class="wizard-pane" id="paneStep7" style="display: none;">
                          <!-- Live importing window -->
                          <div id="importProcessingArea" style="display: none;">
                              <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-upload text-primary me-2"></i>Step 7: Importing Inventory Records</h5>
                              <div class="card p-4 border shadow-none text-center mb-4" style="background-color: #f8fafc; border-radius: 12px;">
                                  <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status">
                                      <span class="visually-hidden">Importing...</span>
                                  </div>
                                  <h6 class="font-weight-bold text-primary mb-2" id="importProgressText">Processing import...</h6>
                                  
                                  <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.85rem; max-width: 400px; margin: 0 auto;">
                                      <span class="text-secondary font-weight-bold">Current Row: <span id="importCurrentRow">0</span> / <span id="importTotalRows">0</span></span>
                                      <span class="text-secondary font-weight-bold">ETA: <span id="importTimeRemaining">Estimating...</span></span>
                                      <span class="text-primary font-weight-bold" id="importProgressPercentage">0%</span>
                                  </div>
                                  
                                  <div class="progress mb-3" style="height: 12px; border-radius: 6px; max-width: 400px; margin: 0 auto;">
                                      <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" id="importProgressBar"></div>
                                  </div>
                                  
                                  <div class="d-flex justify-content-center gap-3 text-success font-weight-bold" style="font-size: 0.85rem;">
                                      <span><i class="fas fa-check-circle me-1"></i>Successfully Inserted: <span id="importCountSuccess">0</span></span>
                                      <span class="text-danger"><i class="fas fa-times-circle me-1"></i>Failed / Skipped: <span id="importCountFailed">0</span></span>
                                  </div>
                              </div>
                          </div>
                          
                          <!-- Complete result screen -->
                          <div id="importResultArea" class="text-center p-4" style="display: none;">
                              <i class="fas fa-check-circle text-success mb-3" style="font-size: 4rem;"></i>
                              <h3 class="font-weight-bold mb-2 text-success">Upload Successful!</h3>
                              <p class="text-secondary mb-4" style="font-size: 0.9rem;">Valid inventory rows have been processed and loaded into the database.</p>
                              
                              <div class="card p-3 shadow-none border mb-4 text-start" style="background-color: #f8fafc; border-radius: 12px; font-size: 0.85rem; max-width: 500px; margin: 0 auto;">
                                  <div class="row g-2">
                                      <div class="col-6"><strong class="text-secondary">Target Company:</strong></div><div class="col-6"><span id="resCompany" class="font-weight-bold">-</span></div>
                                      <div class="col-6"><strong class="text-secondary">Target Category:</strong></div><div class="col-6"><span id="resCategory" class="font-weight-bold text-capitalize">-</span></div>
                                      <div class="col-6"><strong class="text-secondary">Imported Rows:</strong></div><div class="col-6"><span id="resImportedRows" class="text-success font-weight-bold">-</span></div>
                                      <div class="col-6"><strong class="text-secondary">Skipped Rows:</strong></div><div class="col-6"><span id="resSkippedRows" class="text-warning font-weight-bold">-</span></div>
                                      <div class="col-6"><strong class="text-secondary">Failed Rows:</strong></div><div class="col-6"><span id="resFailedRows" class="text-danger font-weight-bold">-</span></div>
                                      <div class="col-6"><strong class="text-secondary">Upload Time:</strong></div><div class="col-6"><span id="resUploadTime">-</span></div>
                                      <div class="col-6"><strong class="text-secondary">Operator:</strong></div><div class="col-6"><span><?= htmlspecialchars($_SESSION['emp_id']) ?></span></div>
                                  </div>
                              </div>

                              <div class="d-flex justify-content-center gap-2">
                                  <button type="button" class="btn btn-outline-danger font-weight-bold" id="btnDownloadErrorReport" style="display: none;">
                                      <i class="fas fa-file-download me-1"></i> Download Error Report
                                  </button>
                                  <button type="button" class="btn btn-outline-secondary font-weight-bold" id="btnDownloadImportReport">
                                      <i class="fas fa-file-invoice me-1"></i> Download Import Log
                                  </button>
                                  <button type="button" class="btn btn-primary font-weight-bold" id="btnResetWizardComplete">
                                      <i class="fas fa-sync-alt me-1"></i> Start New Import
                                  </button>
                              </div>
                          </div>
                      </div>
                  </div>

                  <!-- Wizard Footer Navigation Buttons -->
                  <div class="wizard-footer d-flex justify-content-between align-items-center mt-4 border-top pt-3" id="wizardNavigationFooter">
                      <button type="button" class="btn btn-outline-secondary font-weight-bold" id="btnWizardPrev" style="display: none;">
                          <i class="fas fa-arrow-left me-1"></i> Previous
                      </button>
                      <button type="button" class="btn btn-secondary font-weight-bold" id="btnWizardCancel">
                          Cancel
                      </button>
                      <button type="button" class="btn btn-primary font-weight-bold ms-auto" id="btnWizardNext">
                          Next <i class="fas fa-arrow-right ms-1"></i>
                      </button>
                  </div>
              </div>

              <!-- Upload History Table -->
              <div class="card shadow-sm p-4 mt-4" style="border-radius: 16px; border: 1px solid #e2e8f0; background: #ffffff;">
                  <div class="d-flex justify-content-between align-items-center mb-3">
                      <h5 class="font-weight-bold m-0" style="color: #0f172a;"><i class="fas fa-history me-2 text-secondary"></i>Bulk Upload History</h5>
                      <!-- Search Input -->
                      <div class="input-group input-group-sm" style="max-width: 300px;">
                          <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                          <input type="text" id="historySearchInput" class="form-control border-start-0" placeholder="Search upload history..." />
                      </div>
                  </div>
                  
                  <div class="table-responsive">
                      <table class="table align-middle" id="historyTable">
                          <thead>
                              <tr>
                                  <th>Upload ID</th>
                                  <th>Company</th>
                                  <th>Category</th>
                                  <th>File Name</th>
                                  <th>Operator</th>
                                  <th>Upload Time</th>
                                  <th class="text-center">Imported</th>
                                  <th class="text-center">Skipped</th>
                                  <th class="text-center">Failed</th>
                                  <th class="text-center">Status</th>
                              </tr>
                          </thead>
                          <tbody>
                              <!-- Dynamic logs data -->
                          </tbody>
                      </table>
                  </div>
              </div>

          </div>
      </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    // Inject dynamic upload history from PHP
    const uploadHistoryData = <?php echo json_encode($upload_history_logs); ?>;
    
    // Whitelist valid companies and unique codes dynamically
    const validCompanies = <?php echo json_encode(array_keys($companies)); ?>;

    // Wizard navigation variables
    let currentStep = 1;
    let selectedCompany = '';
    let selectedCategory = '';
    let activeColumns = [];
    let file = null;
    let workbook = null;
    let parsedRows = [];
    let validationReport = [];
    let importErrors = [];
    let validCount = 0;
    let invalidCount = 0;
    let duplicateCount = 0;
    let extraColumns = [];

    const companySelect = document.getElementById('wizardCompany');
    const categorySelect = document.getElementById('wizardCategory');
    const fileInput = document.getElementById('wizardFileInput');
    const dropzone = document.getElementById('wizardDropzone');
    const downloadTemplateBtn = document.getElementById('btnDownloadTemplate');

    const btnPrev = document.getElementById('btnWizardPrev');
    const btnNext = document.getElementById('btnWizardNext');
    const btnCancel = document.getElementById('btnWizardCancel');

    // Stepper navigation logic
    function goToStep(step) {
        currentStep = step;
        
        // Reset next button state
        btnNext.disabled = false;
        btnNext.classList.remove('disabled');
        
        // Update circles
        document.querySelectorAll('.wizard-step').forEach(node => {
            const nodeStep = parseInt(node.getAttribute('data-step'));
            node.classList.remove('active', 'completed');
            if (nodeStep === currentStep) {
                node.classList.add('active');
            } else if (nodeStep < currentStep) {
                node.classList.add('completed');
            }
        });

        // Update step content panes
        document.querySelectorAll('.wizard-pane').forEach(pane => {
            pane.style.display = 'none';
        });
        document.getElementById(`paneStep${currentStep}`).style.display = 'block';

        // Update button states
        btnPrev.style.display = (currentStep > 1 && currentStep < 7) ? 'inline-block' : 'none';
        btnCancel.style.display = (currentStep < 7) ? 'inline-block' : 'none';
        
        if (currentStep === 6) {
            btnNext.innerHTML = '<i class="fas fa-upload me-1"></i> Import Into Database';
            btnNext.className = 'btn btn-success font-weight-bold ms-auto';
            btnNext.style.display = 'inline-block';
        } else if (currentStep >= 7) {
            btnNext.style.display = 'none';
            btnPrev.style.display = 'none';
            btnCancel.style.display = 'none';
        } else {
            btnNext.innerHTML = 'Next <i class="fas fa-arrow-right ms-1"></i>';
            btnNext.className = 'btn btn-primary font-weight-bold ms-auto';
            btnNext.style.display = 'inline-block';
        }
    }

    // Reset wizard handler
    function resetWizard() {
        file = null;
        workbook = null;
        parsedRows = [];
        validationReport = [];
        importErrors = [];
        validCount = 0;
        invalidCount = 0;
        duplicateCount = 0;
        fileInput.value = '';
        companySelect.value = '';
        categorySelect.value = '';
        selectedCompany = '';
        selectedCategory = '';
        activeColumns = [];
        
        document.getElementById('fileDetailsCard').classList.add('d-none');
        document.getElementById('validationResultCard').classList.add('d-none');
        document.getElementById('importProcessingArea').style.display = 'none';
        document.getElementById('importResultArea').style.display = 'none';
        
        goToStep(1);
    }

    btnCancel.addEventListener('click', resetWizard);
    document.getElementById('btnResetWizardComplete').addEventListener('click', resetWizard);

    btnPrev.addEventListener('click', () => {
        if (currentStep > 1) goToStep(currentStep - 1);
    });

    btnNext.addEventListener('click', async () => {
        if (currentStep === 1) {
            selectedCompany = companySelect.value;
            if (!selectedCompany) {
                alert("Please select a target company to proceed.");
                return;
            }
            goToStep(2);
        } else if (currentStep === 2) {
            selectedCategory = categorySelect.value;
            if (!selectedCategory) {
                alert("Please select an asset category.");
                return;
            }
            document.getElementById('templateInfoText').textContent = "Loading columns config...";
            goToStep(3);
            await fetchColumnsForCategory(selectedCategory);
        } else if (currentStep === 3) {
            goToStep(4);
        } else if (currentStep === 4) {
            if (!file) {
                alert("Please drag & drop or select an Excel file.");
                return;
            }
            goToStep(5);
            await runStep5Validation();
        } else if (currentStep === 5) {
            goToStep(6);
            loadStep6Preview();
        } else if (currentStep === 6) {
            await runStep7Import();
        }
    });

    // Fetch schema columns config dynamically
    async function fetchColumnsForCategory(cat) {
        try {
            const res = await fetch(`upload.php?action=get_columns&category=${encodeURIComponent(cat)}`);
            const data = await res.json();
            if (data.status === 'success') {
                activeColumns = data.columns;
                
                // Show dynamic columns config list in step 3
                const userEditableCols = activeColumns.filter(c => c.type === 'user_editable');
                const colNames = userEditableCols.map(c => `${c.label}${c.required ? ' *' : ''}`);
                document.getElementById('templateInfoText').innerHTML = `
                    <strong>Database Table:</strong> ${cat.toLowerCase().replace(['-', ' '], '_')}<br>
                    <strong>Template Fields:</strong> ${colNames.join(', ')}
                `;
            } else {
                alert("Failed to load category columns: " + data.message);
                goToStep(2);
            }
        } catch (err) {
            alert("Database Schema Introspection failed. Connection error.");
            goToStep(2);
        }
    }

    // Download template based on dynamic activeColumns
    downloadTemplateBtn.addEventListener('click', () => {
        if (activeColumns.length === 0) return;
        
        const userEditableCols = activeColumns.filter(c => c.type === 'user_editable');
        const headers = userEditableCols.map(c => c.label);
        const data = [headers];
        
        // Sample row mapping
        const sampleRow = userEditableCols.map(c => {
            if (c.name === 'company_code') return selectedCompany || 'HO';
            if (c.name === 'unique_code') return 'LP';
            if (c.name === 'serial_number' || c.name === 'prd_serial_number') return 'SN' + Math.floor(Math.random() * 1000000);
            if (c.name.includes('date')) return '2026-07-16';
            if (c.name.includes('id')) return '100';
            if (c.required) return 'Required';
            return '';
        });
        data.push(sampleRow);
        
        const ws = XLSX.utils.aoa_to_sheet(data);
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, "Sample");
        XLSX.writeFile(wb, `${selectedCategory}_import_template.xlsx`);
    });

    // File Drag & Drop Event Listeners
    dropzone.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropzone.classList.add('dragover');
    });
    dropzone.addEventListener('dragleave', () => {
        dropzone.classList.remove('dropzone');
    });
    dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('dragover');
        if (e.dataTransfer.files.length > 0) {
            processSelectedFile(e.dataTransfer.files[0]);
        }
    });
    fileInput.addEventListener('change', (e) => {
        if (e.target.files.length > 0) {
            processSelectedFile(e.target.files[0]);
        }
    });

    // Read and parse selected Excel sheet
    function processSelectedFile(fileObj) {
        if (!fileObj.name.match(/\.(xlsx|xls|csv)$/i)) {
            alert("Invalid file format. Please upload an Excel sheet (.xlsx, .xls) or CSV.");
            return;
        }
        
        const reader = new FileReader();
        reader.onload = async (e) => {
            try {
                const data = new Uint8Array(e.target.result);
                const wb = XLSX.read(data, { type: 'array' });
                
                file = fileObj;
                workbook = wb;
                
                const sheetName = workbook.SheetNames[0];
                const worksheet = workbook.Sheets[sheetName];
                const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });

                let headerRowIndex = 0;
                for (let i = 0; i < jsonData.length; i++) {
                    if (jsonData[i] && jsonData[i].some(cell => cell !== null && cell !== undefined && String(cell).trim() !== '')) {
                        headerRowIndex = i;
                        break;
                    }
                }

                const headers = Array.from(jsonData[headerRowIndex] || []).map(h => h ? String(h).trim() : '');
                parsedRows = [];

                for (let r = headerRowIndex + 1; r < jsonData.length; r++) {
                    const rowData = jsonData[r];
                    if (!rowData || rowData.length === 0 || rowData.every(c => c === null || c === undefined || String(c).trim() === '')) {
                        continue;
                    }
                    
                    const rowObj = {};
                    activeColumns.forEach(field => {
                        const hIdx = headers.findIndex(h => {
                            if (!h) return false;
                            const cleanH = h.toLowerCase().replace(/[^a-z0-9]/g, '');
                            const cleanL = field.label.toLowerCase().replace(/[^a-z0-9]/g, '');
                            const cleanN = field.name.toLowerCase().replace(/[^a-z0-9]/g, '');
                            return cleanH === cleanL || cleanH === cleanN;
                        });
                        let cellVal = hIdx !== -1 ? rowData[hIdx] : '';
                        if (cellVal === undefined || cellVal === null) cellVal = '';
                        rowObj[field.name] = String(cellVal).trim();
                    });
                    
                    parsedRows.push({
                        rowNum: r + 1,
                        data: rowObj
                    });
                }

                // Output File Details
                document.getElementById('anaFileName').textContent = file.name;
                document.getElementById('anaFileSize').textContent = formatBytes(file.size);
                document.getElementById('anaTotalRows').textContent = parsedRows.length;
                document.getElementById('anaLastModified').textContent = new Date(file.lastModified).toLocaleDateString();
                
                document.getElementById('fileDetailsCard').classList.remove('d-none');
            } catch (err) {
                alert("File parse error: " + err.message);
                resetWizard();
            }
        };
        reader.readAsArrayBuffer(fileObj);
    }

    function formatBytes(bytes, decimals = 2) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
    }

    // Step 5 Dynamic validation checking
    async function runStep5Validation() {
        document.getElementById('validationSpinnerCard').classList.remove('d-none');
        document.getElementById('validationResultCard').classList.add('d-none');

        // Audit Excel Headers mapping
        const sheetName = workbook.SheetNames[0];
        const worksheet = workbook.Sheets[sheetName];
        const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });
        
        let headerRowIndex = 0;
        for (let i = 0; i < jsonData.length; i++) {
            if (jsonData[i] && jsonData[i].some(cell => cell !== null && cell !== undefined && String(cell).trim() !== '')) {
                headerRowIndex = i;
                break;
            }
        }
        const headers = Array.from(jsonData[headerRowIndex] || []).map(h => h ? String(h).trim() : '');

        // Categorize columns
        const mapped = [];
        const missing = [];
        const systemManaged = [];
        const extra = [];

        // Check each header in Excel
        headers.forEach(h => {
            if (!h) return;
            const cleanH = h.toLowerCase().replace(/[^a-z0-9]/g, '');
            
            const matchedField = activeColumns.find(field => {
                const cleanL = field.label.toLowerCase().replace(/[^a-z0-9]/g, '');
                const cleanN = field.name.toLowerCase().replace(/[^a-z0-9]/g, '');
                return cleanH === cleanL || cleanH === cleanN;
            });
            
            if (matchedField) {
                if (matchedField.type === 'user_editable') {
                    mapped.push(matchedField.label);
                } else {
                    systemManaged.push(`${matchedField.label} (${matchedField.type.replace('_', ' ')})`);
                }
            } else {
                extra.push(h); // Truly unknown column
            }
        });

        // Identify missing required user_editable columns
        activeColumns.forEach(field => {
            if (field.type === 'user_editable' && field.required) {
                const isMapped = headers.some(h => {
                    const cleanH = h.toLowerCase().replace(/[^a-z0-9]/g, '');
                    const cleanL = field.label.toLowerCase().replace(/[^a-z0-9]/g, '');
                    const cleanN = field.name.toLowerCase().replace(/[^a-z0-9]/g, '');
                    return cleanH === cleanL || cleanH === cleanN;
                });
                if (!isMapped) {
                    missing.push(field.label);
                }
            }
        });

        extraColumns = extra;
        document.getElementById('colMappedList').innerHTML = mapped.map(col => `• ${col}`).join('<br>') || 'None';
        document.getElementById('colMissingList').innerHTML = missing.map(col => `• ${col}`).join('<br>') || 'None';
        
        // Output systemManaged and extra to the third diagnostic card
        const extraTitle = document.getElementById('colExtraTitle');
        const extraListCard = document.getElementById('colExtraListCard');
        
        let extraHtml = '';
        if (extra.length > 0) {
            extraHtml += `<strong class="text-danger">❌ Unknown (Strict Error):</strong><br>` + extra.map(col => `• ${col} (Not found in schema)`).join('<br>') + '<br>';
        }
        if (systemManaged.length > 0) {
            extraHtml += `<strong class="text-primary">⚙️ System Managed (Recognized):</strong><br>` + systemManaged.map(col => `• ${col}`).join('<br>');
        }
        document.getElementById('colExtraList').innerHTML = extraHtml || 'None';

        if (extra.length > 0) {
            extraTitle.innerHTML = `<i class="fas fa-times-circle me-1"></i>Unmapped Columns (Strict Error)`;
            extraTitle.className = 'text-danger font-weight-bold';
            extraListCard.className = 'p-2 bg-danger-subtle border border-danger rounded';
        } else {
            extraTitle.innerHTML = `<i class="fas fa-check-circle me-1"></i>Unmapped / System Columns`;
            extraTitle.className = 'text-success';
            extraListCard.className = 'p-2 bg-light border rounded';
        }

        // Gather database serials and employee IDs for batch DB checking
        const serials = [];
        const empIds = [];
        
        parsedRows.forEach(row => {
            const serial = row.data.serial_number || row.data.prd_serial_number || '';
            if (serial) serials.push(serial);
            
            const existingUid = row.data.existing_user_id;
            const purchasedForUid = row.data.purchased_for_user_id;
            const uid = row.data.user_id;
            
            if (existingUid && !isNaN(existingUid)) empIds.push(parseInt(existingUid));
            if (purchasedForUid && !isNaN(purchasedForUid)) empIds.push(parseInt(purchasedForUid));
            if (uid && !isNaN(uid)) empIds.push(parseInt(uid));
        });
        
        let dbDuplicates = [];
        let dbInvalidEmpIds = [];
        
        try {
            const res = await fetch('validate_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'validate',
                    category: selectedCategory,
                    serials: serials,
                    emp_ids: empIds
                })
            });
            const dbRes = await res.json();
            if (dbRes.status === 'success') {
                dbDuplicates = dbRes.duplicate_serials || [];
                dbInvalidEmpIds = dbRes.invalid_emp_ids || [];
            }
        } catch (err) {
            console.error("Database connection validation check failed", err);
        }

        const sheetSerials = new Set();
        const sheetDuplicates = new Set();
        parsedRows.forEach(row => {
            const serial = row.data.serial_number || row.data.prd_serial_number || '';
            if (serial) {
                if (sheetSerials.has(serial)) {
                    sheetDuplicates.add(serial);
                }
                sheetSerials.add(serial);
            }
        });

        // Run validation logs report per row
        validationReport = [];
        validCount = 0;
        invalidCount = 0;
        duplicateCount = 0;

        parsedRows.forEach(row => {
            const errors = [];
            
            activeColumns.forEach(field => {
                const val = row.data[field.name];
                if (field.required && (!val || val.trim() === '')) {
                    errors.push(`Missing required field: ${field.label}`);
                }
                if (field.name === 'company_code' && val && !validCompanies.includes(val)) {
                    errors.push(`Invalid Company Code: "${val}"`);
                }
            });

            const serial = row.data.serial_number || row.data.prd_serial_number || '';
            if (serial) {
                if (dbDuplicates.includes(serial)) {
                    errors.push(`Duplicate Serial in Database: "${serial}"`);
                    duplicateCount++;
                } else if (sheetDuplicates.has(serial)) {
                    errors.push(`Duplicate Serial in Spreadsheet: "${serial}"`);
                    duplicateCount++;
                }
            }

            const existingUid = row.data.existing_user_id;
            if (existingUid && dbInvalidEmpIds.includes(parseInt(existingUid))) {
                errors.push(`Invalid Employee ID: "${existingUid}"`);
            }
            const purchasedForUid = row.data.purchased_for_user_id;
            if (purchasedForUid && dbInvalidEmpIds.includes(parseInt(purchasedForUid))) {
                errors.push(`Invalid Purchased For Employee ID: "${purchasedForUid}"`);
            }

            const isRowValid = errors.length === 0;
            if (isRowValid) {
                validCount++;
            } else {
                invalidCount++;
            }

            validationReport.push({
                rowNum: row.rowNum,
                valid: isRowValid,
                errors: errors,
                data: row.data
            });
        });

        document.getElementById('validationSpinnerCard').classList.add('d-none');
        document.getElementById('validationResultCard').classList.remove('d-none');
    }

    // Step 6 preview panel load
    function loadStep6Preview() {
        const tableBody = document.querySelector('#wizardValidationTable tbody');
        tableBody.innerHTML = '';

        const schemaErrorAlert = document.getElementById('schemaErrorAlert');
        const schemaErrorTableBody = document.getElementById('schemaErrorTableBody');

        if (extraColumns.length > 0) {
            schemaErrorAlert.classList.remove('d-none');
            schemaErrorTableBody.innerHTML = '';
            extraColumns.forEach(col => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><strong>${col}</strong></td>
                    <td class="text-secondary">None / Unmapped</td>
                    <td class="text-danger">Column does not exist in target database table schema. Strict 1:1 policy violation.</td>
                `;
                schemaErrorTableBody.appendChild(tr);
            });
            btnNext.disabled = true;
            btnNext.classList.add('disabled');
            btnNext.innerHTML = '<i class="fas fa-ban me-1"></i> Import Blocked';
        } else {
            schemaErrorAlert.classList.add('d-none');
            btnNext.disabled = false;
            btnNext.classList.remove('disabled');
            btnNext.innerHTML = '<i class="fas fa-upload me-1"></i> Import Into Database';
        }

        document.getElementById('wizardTotalRowsVal').textContent = parsedRows.length;
        document.getElementById('wizardValidRowsVal').textContent = extraColumns.length > 0 ? 0 : validCount;
        document.getElementById('wizardInvalidRowsVal').textContent = extraColumns.length > 0 ? parsedRows.length : invalidCount;
        document.getElementById('wizardDuplicateRowsVal').textContent = duplicateCount;

        validationReport.forEach(row => {
            const tr = document.createElement('tr');
            const badgeClass = (row.valid && extraColumns.length === 0) ? 'bg-success' : 'bg-danger';
            const badgeText = (row.valid && extraColumns.length === 0) ? 'Valid' : 'Invalid';
            
            let errorsList = '';
            if (extraColumns.length > 0) {
                errorsList = `<span class="text-danger">Import blocked due to unmapped columns: ${extraColumns.join(', ')}</span>`;
            } else {
                errorsList = row.valid ? '<span class="text-success"><i class="fas fa-check-circle me-1"></i>Passed audits</span>' : `<span class="text-danger">${row.errors.join(', ')}</span>`;
            }
            
            tr.innerHTML = `
                <td class="font-weight-bold">Row ${row.rowNum}</td>
                <td><span class="badge ${badgeClass}">${badgeText}</span></td>
                <td>${errorsList}</td>
            `;
            tableBody.appendChild(tr);
        });
    }

    // Step 7 database bulk import insertion chunking
    async function runStep7Import() {
        goToStep(7);
        
        document.getElementById('importProcessingArea').style.display = 'block';
        document.getElementById('importResultArea').style.display = 'none';

        const validRowsToImport = validationReport.filter(row => row.valid).map(row => row.data);
        const total = validRowsToImport.length;
        
        document.getElementById('importTotalRows').textContent = total;
        document.getElementById('importCurrentRow').textContent = '0';
        
        let successCount = 0;
        let failCount = 0;
        importErrors = [];
        const logs = [];

        const chunkSize = 15;
        const totalChunks = Math.ceil(total / chunkSize);
        const startTime = Date.now();

        for (let chunkIdx = 0; chunkIdx < totalChunks; chunkIdx++) {
            const start = chunkIdx * chunkSize;
            const end = Math.min(start + chunkSize, total);
            const chunkRows = validRowsToImport.slice(start, end);
            
            document.getElementById('importProgressText').textContent = `Loading rows ${start + 1} to ${end} of ${total}...`;
            
            try {
                const response = await fetch('import_batch.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        category: selectedCategory,
                        company: selectedCompany,
                        rows: chunkRows
                    })
                });
                
                const result = await response.json();
                if (result.status === 'success') {
                    successCount += result.imported;
                    failCount += result.failed;
                    
                    chunkRows.forEach((row, i) => {
                        const serial = row.serial_number || row.prd_serial_number || 'N/A';
                        logs.push(`Row ${start + i + 2}: Successfully imported asset with Serial Number ${serial}.`);
                    });

                    if (result.errors) {
                        result.errors.forEach(err => {
                            importErrors.push({
                                row: start + err.row,
                                column: err.column,
                                reason: err.reason
                            });
                        });
                    }
                } else {
                    failCount += chunkRows.length;
                    chunkRows.forEach((row, i) => {
                        importErrors.push({
                            row: start + i + 2,
                            column: 'Insert',
                            reason: result.message || 'Batch insertion failure'
                        });
                    });
                }
            } catch (err) {
                failCount += chunkRows.length;
                chunkRows.forEach((row, i) => {
                    importErrors.push({
                        row: start + i + 2,
                        column: 'Network',
                        reason: err.message || 'Network connection lost'
                    });
                });
            }

            const finished = end;
            const percent = Math.round((finished / total) * 100);
            
            // UI Progress updates
            document.getElementById('importProgressBar').style.width = `${percent}%`;
            document.getElementById('importProgressPercentage').textContent = `${percent}%`;
            document.getElementById('importCurrentRow').textContent = finished;
            document.getElementById('importCountSuccess').textContent = successCount;
            document.getElementById('importCountFailed').textContent = failCount + (parsedRows.length - total);

            // Calculate ETA
            const timeSpent = (Date.now() - startTime) / 1000;
            const speed = finished / timeSpent;
            const remaining = total - finished;
            const remainingTimeSeconds = speed > 0 ? Math.round(remaining / speed) : 0;
            document.getElementById('importTimeRemaining').textContent = remainingTimeSeconds > 0 ? `${remainingTimeSeconds}s remaining` : 'Less than 1s remaining';
        }

        // Log upload history to database
        const companyNameText = companySelect.options[companySelect.selectedIndex].text;
        const uploadTimeFormatted = new Date().toLocaleString();
        
        try {
            await fetch('validate_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'log_history',
                    category: selectedCategory,
                    file_name: `[${selectedCompany}] ${file.name}`,
                    total_rows: parsedRows.length,
                    inserted_rows: successCount,
                    skipped_rows: parsedRows.length - successCount,
                    failed_rows: failCount
                })
            });
        } catch (err) {
            console.error("Failed to log upload history", err);
        }

        // Setup results output details
        document.getElementById('resCompany').textContent = companyNameText;
        document.getElementById('resCategory').textContent = selectedCategory;
        document.getElementById('resImportedRows').textContent = successCount;
        document.getElementById('resSkippedRows').textContent = parsedRows.length - successCount;
        document.getElementById('resFailedRows').textContent = failCount;
        document.getElementById('resUploadTime').textContent = uploadTimeFormatted;

        // Setup download handlers
        setupReportsDownloader(logs);

        // Transition to results screen
        document.getElementById('importProcessingArea').style.display = 'none';
        document.getElementById('importResultArea').style.display = 'block';
    }

    function setupReportsDownloader(logs) {
        // Log File Downloader
        document.getElementById('btnDownloadImportReport').onclick = () => {
            let logContent = `IT ASSETS IMPORT LOG REPORT\nCategory: ${selectedCategory.toUpperCase()}\nCompany: ${selectedCompany.toUpperCase()}\nDate: ${new Date().toLocaleString()}\n\n`;
            logContent += `Successfully Imported Records: ${logs.length}\n`;
            logContent += `========================================================\n\n`;
            logContent += logs.join('\n');
            
            const blob = new Blob([logContent], { type: 'text/plain;charset=utf-8;' });
            const link = document.createElement("a");
            link.href = URL.createObjectURL(blob);
            link.setAttribute("download", `${selectedCategory}_import_success_log.txt`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        };

        // Error report downloader
        const errorBtn = document.getElementById('btnDownloadErrorReport');
        if (importErrors.length > 0) {
            errorBtn.style.display = 'inline-block';
            errorBtn.onclick = () => {
                let reportContent = `IT ASSETS IMPORT ERROR REPORT\nCategory: ${selectedCategory.toUpperCase()}\nCompany: ${selectedCompany.toUpperCase()}\nDate: ${new Date().toLocaleString()}\n\n`;
                reportContent += `Row Number\tColumn/Field\tReason/Description\n`;
                reportContent += `========================================================\n`;
                importErrors.forEach(err => {
                    reportContent += `Row ${err.row}\t${err.column}\t${err.reason}\n`;
                });
                
                const blob = new Blob([reportContent], { type: 'text/plain;charset=utf-8;' });
                const link = document.createElement("a");
                link.href = URL.createObjectURL(blob);
                link.setAttribute("download", `${selectedCategory}_import_error_report.txt`);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            };
        } else {
            errorBtn.style.display = 'none';
        }
    }

    // ----------------------------------------------------
    // Upload History Section Rendering & Searching
    // ----------------------------------------------------
    function renderHistoryTable(logs) {
        const tbody = document.querySelector('#historyTable tbody');
        tbody.innerHTML = '';
        
        if (logs.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted p-3">No upload history records found.</td></tr>';
            return;
        }

        logs.forEach(log => {
            let companyCode = 'N/A';
            let cleanFileName = log.file_name;
            
            // Extract company code prefix
            const match = log.file_name.match(/^\[([^\]]+)\]\s*(.*)$/);
            if (match) {
                companyCode = match[1];
                cleanFileName = match[2];
            }

            // Calculate status
            let statusBadge = '';
            const failed = parseInt(log.failed_rows) || 0;
            const inserted = parseInt(log.inserted_rows) || 0;
            const skipped = parseInt(log.skipped_rows) || 0;

            if (inserted > 0 && failed === 0 && skipped === 0) {
                statusBadge = '<span class="badge bg-success">Success</span>';
            } else if (inserted > 0 && (failed > 0 || skipped > 0)) {
                statusBadge = '<span class="badge bg-warning text-dark">Partial Success</span>';
            } else {
                statusBadge = '<span class="badge bg-danger">Failed</span>';
            }

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><strong>#${log.id}</strong></td>
                <td><span class="badge bg-secondary font-weight-bold">${companyCode}</span></td>
                <td class="text-capitalize">${log.category.replace(/_/g, ' ')}</td>
                <td class="text-truncate text-start" style="max-width: 250px;" title="${cleanFileName}">${cleanFileName}</td>
                <td>${log.uploaded_by}</td>
                <td>${log.upload_time_formatted}</td>
                <td class="text-center text-success font-weight-bold">${log.inserted_rows}</td>
                <td class="text-center text-secondary">${log.skipped_rows}</td>
                <td class="text-center text-danger">${log.failed_rows}</td>
                <td class="text-center">${statusBadge}</td>
            `;
            tbody.appendChild(tr);
        });
    }

    // Initialize History
    renderHistoryTable(uploadHistoryData);

    // Search filtration handler
    const historySearchInput = document.getElementById('historySearchInput');
    historySearchInput.addEventListener('input', () => {
        const query = historySearchInput.value.toLowerCase().trim();
        const filtered = uploadHistoryData.filter(log => {
            return (
                log.id.toString().includes(query) ||
                log.file_name.toLowerCase().includes(query) ||
                log.uploaded_by.toLowerCase().includes(query) ||
                log.category.toLowerCase().includes(query)
            );
        });
        renderHistoryTable(filtered);
    });
});
</script>
</body>
</html>
