<?php
// upload.php
// 3-Step Bulk Upload: Select → Upload → Preview & Import
session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");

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
    
    $table_name = strtolower(str_replace(['-', ' '], '_', trim($category)));
    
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
    $stmt = $pdo->query("SELECT id, file_name, uploaded_by, DATE_FORMAT(upload_time, '%Y-%b-%d %h:%i:%s %p') as upload_time_formatted, category, total_rows, inserted_rows, skipped_rows, failed_rows FROM upload_history ORDER BY id DESC LIMIT 20");
    $upload_history_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Table may not exist or query fails
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Bulk Upload - Inventory</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="js/xlsx.full.min.js"></script>
  <style>
      body { font-family: 'Inter', sans-serif; background: #f8fafc; color: #0f172a; margin: 0; }
      .pw { padding: 24px; animation: fadeIn .35s ease-out; }
      @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

      .step-circle { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: .9rem; margin: 0 auto 6px; transition: all .25s; }
      .step-card { border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; text-align: center; cursor: pointer; transition: all .25s; background: #fff; }
      .step-card:hover { border-color: #2563eb; box-shadow: 0 4px 12px rgba(37,99,235,.08); }
      .step-card.active { border-color: #2563eb; background: #eff6ff; }
      .step-card.completed { border-color: #16a34a; background: #f0fdf4; }
      .step-card .step-circle { background: #e2e8f0; color: #64748b; }
      .step-card.active .step-circle { background: #2563eb; color: #fff; box-shadow: 0 0 0 4px rgba(37,99,235,.15); }
      .step-card.completed .step-circle { background: #16a34a; color: #fff; }
      .step-card .step-label { font-size: .78rem; font-weight: 600; color: #64748b; margin-top: 4px; }
      .step-card.active .step-label { color: #2563eb; }
      .step-card.completed .step-label { color: #16a34a; }

      .dropzone { border: 2px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; padding: 60px 20px; text-align: center; cursor: pointer; transition: all .2s; }
      .dropzone:hover, .dropzone.dragover { border-color: #2563eb; background: rgba(37,99,235,.02); }
      .dropzone i { font-size: 3rem; color: #64748b; margin-bottom: 16px; }
      .dropzone:hover i { color: #2563eb; }
      .dropzone p { margin: 0; font-size: 1rem; font-weight: 600; }
      .dropzone span { font-size: .85rem; color: #64748b; display: block; margin-top: 6px; }

      .preview-wrap { border: 1px solid #e2e8f0; border-radius: 12px; overflow: auto; max-height: 400px; }
      .preview-wrap table { width: 100%; font-size: .82rem; border-collapse: separate; border-spacing: 0; margin: 0; }
      .preview-wrap th { background: #f8fafc; color: #475569; font-weight: 700; padding: 10px 14px; border-bottom: 1px solid #e2e8f0; position: sticky; top: 0; z-index: 2; white-space: nowrap; }
      .preview-wrap td { padding: 8px 14px; border-bottom: 1px solid #f1f5f9; color: #334155; white-space: nowrap; max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
      .preview-wrap tr:hover td { background: #f8fafc; }
      .col-mapped { background: #f0fdf4 !important; }
      .col-unmapped { background: #fef2f2 !important; color: #dc2626 !important; }
      .col-sys { background: #eff6ff !important; color: #2563eb !important; }

      .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 12px; }
      .stat-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; text-align: center; }
      .stat-card .v { font-size: 1.4rem; font-weight: 800; line-height: 1.2; }
      .stat-card .l { font-size: .72rem; color: #64748b; font-weight: 600; margin-top: 2px; }

      .history-table { font-size: .82rem; }
      .history-table th { background: #f8fafc; font-weight: 700; color: #475569; border-bottom: 1px solid #e2e8f0; padding: 10px 14px; }
      .history-table td { padding: 8px 14px; border-bottom: 1px solid #f1f5f9; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
      <?php include 'sidebar.php'; ?>
      <div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; overflow-y: auto;">
          <?php $page_icon = 'fas fa-upload'; include 'header.php'; ?>
          <div class="pw">
              <!-- Header -->
              <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                  <div>
                      <h1 class="h4 font-weight-bold mb-1" style="font-weight: 800; color: #0f172a; letter-spacing: -.5px;">Bulk Upload</h1>
                      <p class="text-secondary mb-0" style="font-size: .85rem;">Upload Excel files to any category. Unknown columns are ignored.</p>
                  </div>
              </div>

              <!-- 3-Step Progress -->
              <div class="row g-3 mb-4" id="stepIndicators">
                  <div class="col-4"><div class="step-card active" data-step="1"><div class="step-circle">1</div><div class="step-label">Select Company &amp; Category</div></div></div>
                  <div class="col-4"><div class="step-card" data-step="2"><div class="step-circle">2</div><div class="step-label">Upload Excel File</div></div></div>
                  <div class="col-4"><div class="step-card" data-step="3"><div class="step-circle">3</div><div class="step-label">Preview &amp; Import</div></div></div>
              </div>

              <!-- Step Content -->
              <div class="card shadow-sm p-4 mb-4" style="border-radius: 16px; border: 1px solid #e2e8f0; background: #fff;">

                  <!-- ===== STEP 1: Company + Category ===== -->
                  <div id="step1Content">
                      <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-cogs text-primary me-2"></i>Step 1: Select Company &amp; Category</h5>
                      <p class="text-secondary mb-3" style="font-size: .85rem;">Choose the target company and asset category for your bulk import.</p>
                      <div class="row g-3" style="max-width: 650px;">
                          <div class="col-md-6">
                              <label class="form-label font-weight-bold" style="font-size: .82rem;">Company *</label>
                              <select class="form-select" id="selCompany" style="height: 44px; border-radius: 10px;">
                                  <option value="" disabled selected>-- Select Company --</option>
                                  <?php
                                  $companies = get_factory_names();
                                  foreach ($companies as $code => $name) {
                                      echo "<option value='" . htmlspecialchars($code) . "'>" . htmlspecialchars($name) . " (" . htmlspecialchars($code) . ")</option>";
                                  }
                                  ?>
                              </select>
                          </div>
                          <div class="col-md-6">
                              <label class="form-label font-weight-bold" style="font-size: .82rem;">Category *</label>
                              <select class="form-select" id="selCategory" style="height: 44px; border-radius: 10px;">
                                  <option value="" disabled selected>-- Select Category --</option>
                                  <option value="server">Server</option><option value="laptop">Laptop</option>
                                  <option value="desktop_pc">Desktop PC</option><option value="printer">Printer</option>
                                  <option value="scanner">Scanner</option><option value="router_and_ap">Router and AP</option>
                                  <option value="switch">Switch</option><option value="photocopier">Photocopier</option>
                                  <option value="dvr_nvr">DVR NVR</option><option value="cctv">CCTV Camera</option>
                                  <option value="projector">Projector</option><option value="pabx">PABX</option>
                                  <option value="attendance_device">Attendance Device</option><option value="accessories_and_others">Accessories and Others</option>
                              </select>
                          </div>
                      </div>
                      <button class="btn btn-primary font-weight-bold mt-3" id="btnStep1Next" style="border-radius: 10px;"><i class="fas fa-arrow-right me-1"></i> Next — Upload File</button>
                  </div>

                  <!-- ===== STEP 2: Upload ===== -->
                  <div id="step2Content" style="display: none;">
                      <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-cloud-upload-alt text-primary me-2"></i>Step 2: Upload Excel File</h5>
                      <p class="text-secondary mb-3" style="font-size: .85rem;">Drag &amp; drop your Excel file (.xlsx, .xls) or click to browse. Column headers should match database field names.</p>
                      <div class="dropzone mb-3" id="uploadDropzone">
                          <i class="fas fa-file-excel text-success"></i>
                          <p>Drag &amp; drop your Excel file here</p>
                          <span>or click to browse (.xlsx, .xls)</span>
                          <input type="file" id="fileInput" accept=".xlsx, .xls" class="d-none">
                      </div>
                      <div class="card p-3 border shadow-none d-none mb-3" id="fileInfo" style="border-radius: 12px; background: #f8fafc; max-width: 500px;">
                          <table class="table table-sm table-borderless mb-0" style="font-size: .85rem;">
                              <tr><td class="text-secondary" style="width: 35%;">File:</td><td class="font-weight-bold" id="fileName">-</td></tr>
                              <tr><td class="text-secondary">Size:</td><td id="fileSize">-</td></tr>
                              <tr><td class="text-secondary">Rows (data):</td><td id="fileRows">-</td></tr>
                              <tr><td class="text-secondary">Columns found:</td><td id="fileCols">-</td></tr>
                          </table>
                      </div>
                      <div class="d-flex gap-2">
                          <button class="btn btn-outline-secondary font-weight-bold" id="btnStep2Back" style="border-radius: 10px;"><i class="fas fa-arrow-left me-1"></i> Back</button>
                          <button class="btn btn-primary font-weight-bold" id="btnStep2Next" style="border-radius: 10px;" disabled>Next — Preview <i class="fas fa-arrow-right ms-1"></i></button>
                      </div>
                  </div>

                  <!-- ===== STEP 3: Preview & Import ===== -->
                  <div id="step3Content" style="display: none;">
                      <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-table text-info me-2"></i>Step 3: Preview &amp; Import</h5>
                      <p class="text-secondary mb-3" style="font-size: .85rem;">Review column mappings and data. <span class="text-success font-weight-bold">Green</span> = mapped, <span class="text-danger font-weight-bold">Red</span> = unmapped (ignored), <span class="text-primary font-weight-bold">Blue</span> = auto-generated.</p>

                      <!-- Column mapping summary -->
                      <div class="row g-2 mb-3" id="colSummary">
                          <div class="col-md-4"><div class="p-2 bg-light border rounded" style="font-size: .82rem;"><strong class="text-success">Mapped</strong>: <span id="colMappedCount">0</span></div></div>
                          <div class="col-md-4"><div class="p-2 bg-light border rounded" style="font-size: .82rem;"><strong class="text-danger">Unmapped (ignored)</strong>: <span id="colUnmappedCount">0</span></div></div>
                          <div class="col-md-4"><div class="p-2 bg-light border rounded" style="font-size: .82rem;"><strong class="text-primary">Auto-generated</strong>: <span id="colSysCount">0</span></div></div>
                      </div>

                      <!-- Column mapping detail -->
                      <div class="preview-wrap mb-3">
                          <table class="table" id="mappingTable">
                              <thead><tr><th>Excel Column</th><th>DB Field</th><th>Status</th></tr></thead>
                              <tbody id="mappingBody"></tbody>
                          </table>
                      </div>

                      <!-- Data preview -->
                      <h6 class="font-weight-bold mb-2 text-secondary" style="font-size: .82rem;">Data Preview (first 10 rows):</h6>
                      <div class="preview-wrap mb-3">
                          <table class="table" id="dataPreview">
                              <thead id="dataPreviewHead"><tr></tr></thead>
                              <tbody id="dataPreviewBody"></tbody>
                          </table>
                      </div>

                      <!-- Stats -->
                      <div class="stat-grid mb-3">
                          <div class="stat-card"><div class="v" id="statTotal">0</div><div class="l">Total Rows</div></div>
                          <div class="stat-card"><div class="v" id="statMapped">0</div><div class="l">Columns to Import</div></div>
                          <div class="stat-card"><div class="v" id="statUnmapped">0</div><div class="l">Ignored Columns</div></div>
                      </div>

                      <div class="d-flex gap-2">
                          <button class="btn btn-outline-secondary font-weight-bold" id="btnStep3Back" style="border-radius: 10px;"><i class="fas fa-arrow-left me-1"></i> Back</button>
                          <button class="btn btn-success font-weight-bold" id="btnImport" style="border-radius: 10px;" disabled><i class="fas fa-upload me-1"></i> Import to Database</button>
                      </div>

                      <!-- Import progress -->
                      <div id="importProgress" class="mt-3 d-none">
                          <div class="card p-3 border shadow-none text-center" style="background: #f8fafc; border-radius: 12px;">
                              <div class="spinner-border text-primary mb-2" role="status"><span class="visually-hidden">Importing...</span></div>
                              <h6 class="font-weight-bold text-primary mb-1" id="importStatusText">Importing...</h6>
                              <div class="progress mx-auto mb-2" style="height: 10px; border-radius: 6px; max-width: 400px;">
                                  <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" id="importBar" style="width: 0%;"></div>
                              </div>
                              <div class="d-flex justify-content-center gap-3" style="font-size: .85rem;">
                                  <span class="text-success"><i class="fas fa-check-circle me-1"></i> Inserted: <span id="importOk">0</span></span>
                                  <span class="text-danger"><i class="fas fa-times-circle me-1"></i> Failed: <span id="importFail">0</span></span>
                              </div>
                          </div>
                      </div>

                      <!-- Result -->
                      <div id="importResult" class="mt-3 d-none">
                          <div class="card p-3 border shadow-none text-center" style="background: #f0fdf4; border-radius: 12px;">
                              <i class="fas fa-check-circle text-success mb-2" style="font-size: 2.5rem;"></i>
                              <h5 class="font-weight-bold text-success mb-1">Import Complete</h5>
                              <p class="mb-2" style="font-size: .85rem;"><span id="resInserted">0</span> rows inserted, <span id="resFailed">0</span> failed.</p>
                              <div id="importErrorDetails" class="d-none mt-2 text-start" style="max-height: 200px; overflow-y: auto; font-size: .8rem;">
                                  <div class="fw-bold text-danger mb-1"><i class="fas fa-exclamation-circle me-1"></i>Errors:</div>
                                  <ul id="importErrorList" class="mb-0" style="list-style: none; padding: 0;"></ul>
                              </div>
                              <button class="btn btn-primary font-weight-bold mt-2" id="btnReset" style="border-radius: 10px;"><i class="fas fa-sync-alt me-1"></i> Start New Import</button>
                          </div>
                      </div>
                  </div>
              </div>

              <!-- Upload History -->
              <?php if (!empty($upload_history_logs)): ?>
              <div class="card shadow-sm p-3" style="border-radius: 16px; border: 1px solid #e2e8f0;">
                  <h6 class="font-weight-bold mb-2"><i class="fas fa-history text-secondary me-1"></i>Recent Upload History</h6>
                  <div style="overflow-x: auto;">
                      <table class="table history-table mb-0">
                          <thead><tr><th>File</th><th>Category</th><th>Uploaded By</th><th>Time</th><th>Total</th><th>Inserted</th><th>Skipped</th><th>Failed</th></tr></thead>
                          <tbody>
                              <?php foreach ($upload_history_logs as $log): ?>
                              <tr>
                                  <td><?= htmlspecialchars($log['file_name']) ?></td>
                                  <td><?= htmlspecialchars($log['category']) ?></td>
                                  <td><?= htmlspecialchars($log['uploaded_by']) ?></td>
                                  <td><?= htmlspecialchars($log['upload_time_formatted']) ?></td>
                                  <td><?= (int)$log['total_rows'] ?></td>
                                  <td class="text-success font-weight-bold"><?= (int)$log['inserted_rows'] ?></td>
                                  <td class="text-warning"><?= (int)$log['skipped_rows'] ?></td>
                                  <td class="text-danger"><?= (int)$log['failed_rows'] ?></td>
                              </tr>
                              <?php endforeach; ?>
                          </tbody>
                      </table>
                  </div>
              </div>
              <?php endif; ?>
          </div>
      </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // ── State ──
    let selectedCompany = '';
    let selectedCategory = '';
    let activeColumns = [];
    let workbook = null;
    let file = null;
    let parsedHeaders = [];
    let parsedRows = [];
    let mappedCols = []; // {excel, db, status}

    const $ = id => document.getElementById(id);
    const selCompany = $('selCompany');
    const selCategory = $('selCategory');
    const fileInput = $('fileInput');
    const dropzone = $('uploadDropzone');
    const fileInfo = $('fileInfo');

    // ── Step navigation ──
    function showStep(step) {
        document.querySelectorAll('[id^="step"]').forEach(el => { if (el.id.match(/^step\d+Content$/)) el.style.display = 'none'; });
        document.querySelectorAll('.step-card').forEach((c, i) => { c.classList.toggle('active', i+1 === step); c.classList.toggle('completed', i+1 < step); });
        const map = {1: 'step1Content', 2: 'step2Content', 3: 'step3Content'};
        const el = $(map[step]);
        if (el) el.style.display = 'block';
    }
    showStep(1);

    function normalize(s) {
        s = String(s || '').toLowerCase().replace(/[^a-z0-9]/g, '');
        // Alias normalization so common PRD serial column headers map to prd_serial_number.
        // NOTE: 'serialno' is intentionally NOT aliased — "Serial No." maps to the serial_no
        // (1,2,3...) column, while "Serial Number"/"PRD Serial Number" is the device PRD serial.
        const aliases = {
            'serialnumber': 'prdserialnumber',
            'prdserial': 'prdserialnumber',
            'productserialnumber': 'prdserialnumber',
            'productserialno': 'prdserialnumber',
            'productserial': 'prdserialnumber',
            'deviceserialnumber': 'prdserialnumber',
            'hardwareserialnumber': 'prdserialnumber',
            'mfgserialnumber': 'prdserialnumber',
            'manufacturerserialnumber': 'prdserialnumber',
            'ramgb': 'ram',
            'ram': 'ram',
            'm2nvme': 'nv',
            'nvme': 'nv',
            'displaysizeinch': 'displaysize',
            'installedlocation': 'location',
            'purchasedate': 'purchasedate',
            'purchaseddate': 'purchasedate',
            'purchasedfromvendor': 'purchasefromvendor',
            'existinguserdept': 'existingdept',
            'existingusersdept': 'existingdept',
            'existinguserdepartment': 'existingdept',
            'existingusercompany': 'existingcompany',
            'existinguserscompany': 'existingcompany',
            'purchasedforuserdept': 'purchasedfordept',
            'purchasedfordept': 'purchasedfordept',
            'purchasedusercompany': 'purchasedforusercompany',
            'purchaseduserscompany': 'purchasedforusercompany',
            'purchasedforusercompany': 'purchasedforusercompany'
        };
        return aliases[s] || s;
    }

    // ── Step 1 → 2 ──
    $('btnStep1Next').addEventListener('click', async () => {
        selectedCompany = selCompany.value;
        selectedCategory = selCategory.value;
        if (!selectedCompany) { alert('Select a company.'); return; }
        if (!selectedCategory) { alert('Select a category.'); return; }
        const res = await fetch(`upload.php?action=get_columns&category=${encodeURIComponent(selectedCategory)}`);
        const data = await res.json();
        if (data.status !== 'success') { alert('Failed to load schema: ' + data.message); return; }
        activeColumns = data.columns;
        showStep(2);
    });

    // ── Step 2: File upload ──
    dropzone.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('dragover', e => { e.preventDefault(); dropzone.classList.add('dragover'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
    dropzone.addEventListener('drop', e => { e.preventDefault(); dropzone.classList.remove('dragover'); if (e.dataTransfer.files.length) processFile(e.dataTransfer.files[0]); });
    fileInput.addEventListener('change', e => { if (e.target.files.length) processFile(e.target.files[0]); });

    function processFile(f) {
        if (!f.name.match(/\.(xlsx|xls)$/i)) { alert('Only .xlsx and .xls files are supported.'); return; }
        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const wb = XLSX.read(new Uint8Array(e.target.result), {type: 'array'});
                const ws = wb.Sheets[wb.SheetNames[0]];
                const json = XLSX.utils.sheet_to_json(ws, {header: 1});
                if (!json || json.length < 2) { alert('File has no data rows.'); return; }

                let hi = 0;
                for (let i = 0; i < json.length; i++) {
                    if (json[i] && json[i].some(c => c !== null && c !== undefined && String(c).trim() !== '')) { hi = i; break; }
                }
                const headers = (json[hi] || []).map(h => h ? String(h).trim() : '');
                const rows = [];
                for (let r = hi + 1; r < json.length; r++) {
                    const rd = json[r];
                    if (!rd || rd.length === 0 || rd.every(c => c === null || c === undefined || String(c).trim() === '')) continue;
                    const obj = {};
                    headers.forEach((h, i) => { obj[h] = rd[i] !== undefined && rd[i] !== null ? String(rd[i]).trim() : ''; });
                    rows.push(obj);
                }

                workbook = wb;
                file = f;
                parsedHeaders = headers;
                parsedRows = rows;

                // Auto-map columns
                mappedCols = headers.map(h => {
                    const n = normalize(h);
                    let match = activeColumns.find(c => normalize(c.name) === n || normalize(c.label) === n);
                    if (!match) {
                        // Fallback: any header that clearly means "device serial" but not the
                        // 1,2,3... sequence ("Serial No.") maps to prd_serial_number.
                        const hn = h.toLowerCase().replace(/[^a-z0-9]/g, '');
                        if (hn !== 'serialno' && hn.indexOf('serial') !== -1) {
                            match = activeColumns.find(c => c.name === 'prd_serial_number');
                        }
                    }
                    if (match) return {excel: h, db: match.name, label: match.label, type: match.type};
                    return {excel: h, db: null, label: null, type: 'unknown'};
                });

                // Show file info
                $('fileName').textContent = f.name;
                $('fileSize').textContent = (f.size / 1024).toFixed(1) + ' KB';
                $('fileRows').textContent = rows.length;
                $('fileCols').textContent = headers.length;
                fileInfo.classList.remove('d-none');
                $('btnStep2Next').disabled = false;
            } catch (err) {
                alert('File parse error: ' + err.message);
            }
        };
        reader.readAsArrayBuffer(f);
    }

    $('btnStep2Back').addEventListener('click', () => showStep(1));
    $('btnStep2Next').addEventListener('click', () => {
        buildPreview();
        showStep(3);
    });

    // ── Step 3: Preview ──
    function buildPreview() {
        // Column mapping table
        const mb = $('mappingBody');
        mb.innerHTML = '';
        let mapped = 0, unmapped = 0, sys = 0;
        mappedCols.forEach(m => {
            const tr = document.createElement('tr');
            let status, cls;
            if (m.type === 'unknown') { status = 'Unmapped — ignored'; cls = 'col-unmapped'; unmapped++; }
            else if (m.type === 'user_editable') { status = 'Mapped'; cls = 'col-mapped'; mapped++; }
            else { status = 'Auto-generated (' + m.type.replace('_', ' ') + ')'; cls = 'col-sys'; sys++; }
            tr.className = cls;
            tr.innerHTML = `<td>${m.excel}</td><td>${m.db || '<em class="text-secondary">—</em>'}</td><td>${status}</td>`;
            mb.appendChild(tr);
        });
        $('colMappedCount').textContent = mapped;
        $('colUnmappedCount').textContent = unmapped;
        $('colSysCount').textContent = sys;

        // Data preview
        const editableCols = mappedCols.filter(m => m.type === 'user_editable');
        const thead = $('dataPreviewHead');
        const tbody = $('dataPreviewBody');
        thead.innerHTML = '<tr>' + editableCols.map(m => `<th>${m.label}</th>`).join('') + '</tr>';
        tbody.innerHTML = '';
        const previewRows = parsedRows.slice(0, 10);
        previewRows.forEach(row => {
            const tr = document.createElement('tr');
            tr.innerHTML = editableCols.map(m => `<td>${row[m.excel] || ''}</td>`).join('');
            tbody.appendChild(tr);
        });

        // Stats
        $('statTotal').textContent = parsedRows.length;
        $('statMapped').textContent = mapped;
        $('statUnmapped').textContent = unmapped;
        $('btnImport').disabled = (mapped === 0 || parsedRows.length === 0);
    }

    $('btnStep3Back').addEventListener('click', () => showStep(2));

    // ── Import ──
    $('btnImport').addEventListener('click', async () => {
        const btn = $('btnImport');
        btn.disabled = true;
        $('importProgress').classList.remove('d-none');
        $('importResult').classList.add('d-none');

        const editableCols = mappedCols.filter(m => m.type === 'user_editable');
        const chunkRows = parsedRows.map(row => {
            const obj = {};
            editableCols.forEach(m => { obj[m.db] = row[m.excel] || ''; });
            return obj;
        });

        const total = chunkRows.length;
        const chunkSize = 20;
        const totalChunks = Math.ceil(total / chunkSize);
        let success = 0, fail = 0;
        const allErrors = [];

        for (let ci = 0; ci < totalChunks; ci++) {
            const start = ci * chunkSize;
            const end = Math.min(start + chunkSize, total);
            const chunk = chunkRows.slice(start, end);
            $('importStatusText').textContent = `Importing rows ${start+1}–${end} of ${total}...`;

            try {
                const res = await fetch('import_batch.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({category: selectedCategory, company: selectedCompany, rows: chunk})
                });
                const result = await res.json();
                if (result.status === 'success') {
                    success += (result.imported || 0) + (result.updated || 0);
                    fail += result.failed || 0;
                    if (result.errors && result.errors.length) {
                        result.errors.forEach(e => allErrors.push(e));
                    }
                } else {
                    fail += chunk.length;
                    if (result.message) {
                        allErrors.push({row: `${start+1}–${end}`, column: 'System', reason: result.message});
                    }
                }
            } catch (err) {
                fail += chunk.length;
                allErrors.push({row: `${start+1}–${end}`, column: 'Network', reason: err.message});
            }

            const pct = Math.round((end / total) * 100);
            $('importBar').style.width = pct + '%';
            $('importOk').textContent = success;
            $('importFail').textContent = fail;
        }

        // Log history
        try {
            await fetch('validate_batch.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'log_history', category: selectedCategory,
                    file_name: `[${selectedCompany}] ${file.name}`,
                    total_rows: parsedRows.length, inserted_rows: success,
                    skipped_rows: parsedRows.length - success, failed_rows: fail
                })
            });
        } catch (e) {}

        $('importProgress').classList.add('d-none');
        $('importResult').classList.remove('d-none');
        $('resInserted').textContent = success;
        $('resFailed').textContent = fail;

        // Show error details
        if (allErrors.length > 0) {
            const el = $('importErrorDetails');
            const list = $('importErrorList');
            list.innerHTML = '';
            // Show last 20 errors
            const show = allErrors.slice(-20);
            show.forEach(e => {
                const li = document.createElement('li');
                li.className = 'py-1 border-bottom border-light';
                li.style.fontSize = '.78rem';
                li.innerHTML = `<span class="text-secondary">Row ${e.row}:</span> <span class="text-danger">${e.reason || e.message || e}</span>`;
                list.appendChild(li);
            });
            el.classList.remove('d-none');
        }
    });

    $('btnReset').addEventListener('click', () => {
        selectedCompany = ''; selectedCategory = ''; activeColumns = []; workbook = null; file = null;
        parsedHeaders = []; parsedRows = []; mappedCols = [];
        selCompany.value = ''; selCategory.value = ''; fileInput.value = '';
        fileInfo.classList.add('d-none');
        $('importProgress').classList.add('d-none');
        $('importResult').classList.add('d-none');
        $('importErrorDetails').classList.add('d-none');
        $('mappingBody').innerHTML = '';
        $('dataPreviewHead').innerHTML = '';
        $('dataPreviewBody').innerHTML = '';
        showStep(1);
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
