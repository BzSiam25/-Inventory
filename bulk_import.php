<?php
// bulk_import.php
// Reusable inline template for bulk asset importing and complete 2026 ERP Import Wizard.
if (!isset($action) || $action !== 'entry') {
    return;
}

// Pass PHP variables to JS
$js_factory_names = isset($factory_names) ? $factory_names : [];
$js_short_names = isset($short_names) ? $short_names : [];
$js_category = isset($category) ? $category : '';
$js_company_code = isset($company_code) ? $company_code : '';
$js_company_name = isset($company_name) ? $company_name : '';
$js_action = isset($action) ? $action : '';
?>

<!-- Load SheetJS for Excel Reading and Writing -->
<script src="js/xlsx.full.min.js"></script>

<!-- CSS Styles for Redesigned 2026 ERP Main Content Area -->
<style>
/* Hide the original basic content initially to prevent FOUC */
.item-entry-form-container, .text-center.mb-3 {
    display: none !important;
}

/* Redesigned Container */
.erp-main-content {
    padding: 24px;
    background-color: #f8fafc;
    font-family: 'Inter', system-ui, -apple-system, sans-serif;
    color: #0f172a;
    animation: erpFadeIn 0.35s ease-out;
}
@keyframes erpFadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Breadcrumbs */
.erp-breadcrumbs {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.8rem;
    color: #64748b;
    font-weight: 500;
    margin-bottom: 12px;
}
.erp-breadcrumbs a {
    color: #64748b;
    text-decoration: none;
    transition: color 0.15s;
}
.erp-breadcrumbs a:hover {
    color: #2563eb;
}
.erp-breadcrumbs i {
    font-size: 0.7rem;
    color: #cbd5e1;
}

/* Page Header */
.erp-header-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    flex-wrap: wrap;
    gap: 16px;
}
.erp-title-area h1 {
    font-size: 1.35rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
    letter-spacing: -0.5px;
    text-transform: uppercase;
}
.erp-title-area p {
    font-size: 0.8rem;
    color: #64748b;
    margin: 4px 0 0 0;
    font-weight: 500;
}

/* Tabs Component */
.erp-tabs-bar {
    display: flex;
    border-bottom: 1px solid #e2e8f0;
    margin-bottom: 24px;
    gap: 16px;
}
.erp-tab-btn {
    border: none;
    background: transparent;
    padding: 12px 8px;
    font-size: 0.9rem;
    font-weight: 600;
    color: #64748b;
    cursor: pointer;
    position: relative;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 8px;
}
.erp-tab-btn:hover {
    color: #0f172a;
}
.erp-tab-btn.active {
    color: #2563eb;
}
.erp-tab-btn.active::after {
    content: '';
    position: absolute;
    bottom: -1px;
    left: 0;
    right: 0;
    height: 3px;
    background: #2563eb;
    border-radius: 3px 3px 0 0;
}

/* Redesigned Form Area */
.erp-form-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -1px rgba(0, 0, 0, 0.01);
    overflow: hidden;
    margin-bottom: 30px;
}
.erp-form-header {
    padding: 20px 24px;
    border-bottom: 1px solid #f1f5f9;
    background-color: #ffffff;
}
.erp-form-header h3 {
    font-size: 1.05rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0;
}
.erp-form-header p {
    font-size: 0.8rem;
    color: #64748b;
    margin: 4px 0 0 0;
}
.erp-form-body {
    padding: 24px;
}

/* 3-Column Responsive Grid */
.erp-input-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}
@media (max-width: 992px) {
    .erp-input-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .erp-input-grid { grid-template-columns: 1fr; }
}

.erp-field-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.erp-field-group label {
    font-size: 0.8rem;
    font-weight: 600;
    color: #334155;
    margin: 0;
}
.erp-input, .erp-select, .erp-textarea {
    height: 46px;
    border-radius: 10px;
    border: 1.5px solid #e2e8f0;
    background-color: #ffffff;
    color: #0f172a;
    font-size: 0.85rem;
    padding: 10px 14px;
    outline: none;
    transition: all 0.2s ease-in-out;
    width: 100%;
}
.erp-textarea {
    height: auto;
    min-height: 80px;
    resize: vertical;
}
.erp-input:focus, .erp-select:focus, .erp-textarea:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    background-color: #ffffff;
}

.erp-sticky-footer {
    position: sticky;
    bottom: 0;
    background: #ffffff;
    border-top: 1px solid #f1f5f9;
    padding: 18px 24px;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    z-index: 90;
    box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.03);
    margin-top: 30px;
}

/* Stepper progress tracker */
.wizard-stepper {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.wizard-step {
    z-index: 2;
    text-align: center;
    background: #f8fafc;
    padding: 0 10px;
}
.wizard-step-circle {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background-color: #cbd5e1;
    color: #475569;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    margin: 0 auto 8px auto;
    font-size: 0.9rem;
    border: 2px solid #cbd5e1;
    transition: all 0.25s ease;
}
.wizard-step-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #475569;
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
    top: 18px;
    left: 40px;
    right: 40px;
    height: 2px;
    background-color: #e2e8f0;
    z-index: 1;
}

/* Drag & Drop Zone */
.bulk-dropzone {
    border: 2px dashed #cbd5e1;
    border-radius: 12px;
    background-color: #f8fafc;
    padding: 40px 20px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    margin-bottom: 24px;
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

/* Stats Cards */
.bulk-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.bulk-stat-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    text-align: center;
}
.bulk-stat-card .val {
    font-size: 1.6rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.bulk-stat-card .lbl {
    font-size: 0.8rem;
    color: #64748b;
    font-weight: 600;
    margin-top: 4px;
}
.bulk-stat-card.stat-valid .val { color: #16a34a; }
.bulk-stat-card.stat-invalid .val { color: #dc2626; }
.bulk-stat-card.stat-duplicate .val { color: #d97706; }

/* Real-Time Preview Table */
.bulk-preview-container {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow-x: auto;
    overflow-y: auto;
    max-height: 400px;
    margin-bottom: 24px;
    box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.02);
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

/* History section */
.bulk-history-section {
    margin-top: 40px;
    border-top: 1px solid #e2e8f0;
    padding-top: 30px;
}
.bulk-history-title {
    font-size: 1.1rem;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 16px;
}
.bulk-history-table-container {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
}
.bulk-history-table-container table {
    width: 100%;
    margin-bottom: 0;
    font-size: 0.85rem;
}
.bulk-history-table-container th {
    background-color: #f8fafc;
    color: #475569;
    padding: 12px 16px;
    font-weight: 700;
    border-bottom: 1px solid #e2e8f0;
}
.bulk-history-table-container td {
    padding: 12px 16px;
    border-bottom: 1px solid #f1f5f9;
}
.bulk-history-table-container tr:last-child td {
    border-bottom: none;
}
</style>

<!-- Redesigned UI DOM Skeleton -->
<div class="erp-main-content" id="erpMainContent" style="display: none;">
    <!-- 1. Breadcrumbs -->
    <div class="erp-breadcrumbs">
        <a href="dashboard.php" target="_parent">Home</a>
        <i class="fas fa-chevron-right"></i>
        <a href="item.php?company=<?= urlencode($js_company_code) ?>" target="_parent">Inventory</a>
        <i class="fas fa-chevron-right"></i>
        <a href="item.php?company=<?= urlencode($js_company_code) ?>&action=<?= urlencode($js_action) ?>&category=<?= urlencode($js_category) ?>" target="_parent" class="text-capitalize" id="breadCategory"><?= $js_category ?></a>
        <i class="fas fa-chevron-right"></i>
        <a href="" onclick="window.location.reload(); return false;"><?= ucfirst($js_action) ?> Report</a>
    </div>

    <!-- 2. Page Header & Actions -->
    <div class="erp-header-row">
        <div class="erp-title-area">
            <h1 id="erpPageTitle"><?= $js_company_name ?> - <?= $js_category ?> - <?= ucfirst($js_action) ?></h1>
            <p>Track, manage, and audit asset registries in real-time.</p>
        </div>
    </div>

    <!-- 4. ERP Modern Tabs -->
    <div class="erp-tabs-bar">
        <button type="button" class="erp-tab-btn active" id="erpTabManualBtn"><i class="fas fa-keyboard"></i> Manual Single Entry</button>
        <button type="button" class="erp-tab-btn" id="erpTabBulkBtn"><i class="fas fa-file-excel"></i> Bulk Excel Upload</button>
    </div>

    <!-- 5. Manual Entry Form Card -->
    <div class="erp-form-card" id="erpManualEntryPanel">
        <div class="erp-form-header">
            <h3>Asset Registration Form</h3>
            <p>Please complete all required fields. Move or transfer files under standard audit procedures.</p>
        </div>
        <div class="erp-form-body" id="erpFormBodyContainer">
            <!-- The native `<form>` will be moved here dynamically -->
        </div>
    </div>

    <!-- 6. Bulk Entry Panel (ERP Import Wizard Redesign) -->
    <div id="erpBulkEntryPanel" style="display: none;">
        <div class="card shadow-sm p-4 mb-4" style="border-radius: 16px; border: 1px solid #e2e8f0; background: #ffffff;">
            <!-- Stepper Progress Tracker -->
            <div class="wizard-stepper d-flex justify-content-between align-items-center mb-5 position-relative">
                <div class="wizard-step active" data-step="1">
                    <div class="wizard-step-circle">1</div>
                    <div class="wizard-step-label">Select Info</div>
                </div>
                <div class="wizard-step" data-step="2">
                    <div class="wizard-step-circle">2</div>
                    <div class="wizard-step-label">Analyze Excel</div>
                </div>
                <div class="wizard-step" data-step="3">
                    <div class="wizard-step-circle">3</div>
                    <div class="wizard-step-label">Validation</div>
                </div>
                <div class="wizard-step" data-step="4">
                    <div class="wizard-step-circle">4</div>
                    <div class="wizard-step-label">Import Review</div>
                </div>
                <div class="wizard-step" data-step="5">
                    <div class="wizard-step-circle">5</div>
                    <div class="wizard-step-label">Real-time Import</div>
                </div>
                <div class="wizard-step" data-step="6">
                    <div class="wizard-step-circle">6</div>
                    <div class="wizard-step-label">Import Result</div>
                </div>
                <!-- Progress Connector Line -->
                <div class="wizard-stepper-line"></div>
            </div>

            <!-- Wizard Steps Panes -->
            <div class="wizard-panes">
                <!-- Step 1: Select Upload Information -->
                <div class="wizard-pane active" id="paneStep1">
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label font-weight-bold" style="color: #334155; font-size: 0.85rem;">Target Company *</label>
                            <select class="form-select erp-select" id="wizardCompanySelect" style="height: 46px; border-radius: 10px;">
                                <?php
                                $companies = get_factory_names();
                                foreach ($companies as $code => $name) {
                                    $selected = ($code === $js_company_code) ? 'selected' : '';
                                    echo "<option value='" . htmlspecialchars($code) . "' $selected>" . htmlspecialchars($name) . " (" . htmlspecialchars($code) . ")</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label font-weight-bold" style="color: #334155; font-size: 0.85rem;">Target Asset Category *</label>
                            <select class="form-select erp-select" id="wizardCategorySelect" style="height: 46px; border-radius: 10px;">
                                <?php
                                $categories = [
                                    'server' => 'Server',
                                    'laptop' => 'Laptop',
                                    'desktop_pc' => 'Desktop PC',
                                    'printer' => 'Printer',
                                    'scanner' => 'Scanner',
                                    'router_and_ap' => 'Router and AP',
                                    'switch' => 'Switch',
                                    'photocopier' => 'Photocopier',
                                    'dvr_nvr' => 'DVR NVR',
                                    'cctv' => 'CCTV Camera',
                                    'projector' => 'Projector',
                                    'pabx' => 'PABX',
                                    'attendance_device' => 'Attendance Device',
                                    'accessories_and_others' => 'Accessories and Others',
                                    'scrap' => 'Scrap'
                                ];
                                foreach ($categories as $val => $lbl) {
                                    $selected = ($val === $js_category) ? 'selected' : '';
                                    echo "<option value='" . htmlspecialchars($val) . "' $selected>" . htmlspecialchars($lbl) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <div class="bulk-dropzone p-5 text-center" id="wizardDropzone" style="border: 2px dashed #cbd5e1; border-radius: 12px; background-color: #f8fafc; cursor: pointer;">
                            <i class="fas fa-file-excel text-success mb-3" style="font-size: 3rem;"></i>
                            <p class="font-weight-bold m-0" style="font-size: 1rem; color: #0f172a;">Drag and drop your Excel (.xlsx, .xls) or CSV file here</p>
                            <span style="font-size: 0.85rem; color: #64748b;">or click to browse from your computer</span>
                            <input type="file" id="wizardFileInput" accept=".xlsx, .xls, .csv" class="d-none" />
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <button type="button" class="btn btn-outline-success font-weight-bold" id="wizardDownloadTemplateBtn">
                            <i class="fas fa-download me-1"></i> Download Sample Excel
                        </button>
                    </div>
                </div>

                <!-- Step 2: Analyze Excel -->
                <div class="wizard-pane" id="paneStep2" style="display: none;">
                    <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-chart-pie text-primary me-2"></i>File Analysis Report</h5>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="card p-3 shadow-none border-1" style="background-color: #f8fafc; border-radius: 12px;">
                                <table class="table table-borderless table-sm mb-0" style="font-size: 0.85rem;">
                                    <tr><td class="font-weight-bold text-secondary" style="width: 40%;">File Name:</td><td id="anaFileName">-</td></tr>
                                    <tr><td class="font-weight-bold text-secondary">File Size:</td><td id="anaFileSize">-</td></tr>
                                    <tr><td class="font-weight-bold text-secondary">Sheet Name:</td><td id="anaSheetName">-</td></tr>
                                    <tr><td class="font-weight-bold text-secondary">Total Rows:</td><td id="anaTotalRows">-</td></tr>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card p-3 shadow-none border-1" style="background-color: #f8fafc; border-radius: 12px;">
                                <table class="table table-borderless table-sm mb-0" style="font-size: 0.85rem;">
                                    <tr><td class="font-weight-bold text-secondary" style="width: 50%;">Detected Columns:</td><td id="anaDetectedCols" class="text-primary font-weight-bold">0</td></tr>
                                    <tr><td class="font-weight-bold text-secondary">Required Columns:</td><td id="anaRequiredCols">0</td></tr>
                                    <tr><td class="font-weight-bold text-secondary">Optional Columns:</td><td id="anaOptionalCols">0</td></tr>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card p-3 mb-4 border-1 shadow-none" style="border-radius: 12px;">
                        <h6 class="font-weight-bold mb-2 text-secondary" style="font-size: 0.85rem;">Column Schema Mapping:</h6>
                        <div class="row g-2" style="font-size: 0.8rem;">
                            <div class="col-md-4">
                                <div class="p-2 bg-light border rounded">
                                    <strong class="text-success"><i class="fas fa-check-circle me-1"></i>Mapped Columns</strong>
                                    <div id="colMappedList" class="mt-1 overflow-auto" style="max-height: 120px; line-height:1.6;">-</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="p-2 bg-light border rounded">
                                    <strong class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>Missing Required Columns</strong>
                                    <div id="colMissingList" class="mt-1 overflow-auto" style="max-height: 120px; line-height:1.6;">-</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="p-2 bg-light border rounded">
                                    <strong class="text-warning"><i class="fas fa-info-circle me-1"></i>Extra (Ignored) Columns</strong>
                                    <div id="colExtraList" class="mt-1 overflow-auto" style="max-height: 120px; line-height:1.6;">-</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Dynamic Validation -->
                <div class="wizard-pane" id="paneStep3" style="display: none;">
                    <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-clipboard-check text-info me-2"></i>Row-Level Validation Status</h5>
                    
                    <div class="bulk-stats-grid mb-3">
                        <div class="bulk-stat-card bg-light border-1">
                            <div class="val" id="wizardTotalRowsVal">0</div>
                            <div class="lbl">Total Rows</div>
                        </div>
                        <div class="bulk-stat-card stat-valid bg-light border-1">
                            <div class="val" id="wizardValidRowsVal">0</div>
                            <div class="lbl">Valid Rows</div>
                        </div>
                        <div class="bulk-stat-card stat-invalid bg-light border-1">
                            <div class="val" id="wizardInvalidRowsVal">0</div>
                            <div class="lbl">Invalid Rows</div>
                        </div>
                        <div class="bulk-stat-card stat-duplicate bg-light border-1">
                            <div class="val" id="wizardDuplicateRowsVal">0</div>
                            <div class="lbl">Duplicate Serials</div>
                        </div>
                    </div>
                    
                    <h6 class="font-weight-bold mb-2 text-secondary" style="font-size: 0.85rem;">Validation Logs / Preview:</h6>
                    <div class="bulk-preview-container mb-4" style="max-height: 250px;">
                        <table class="table table-sm text-start" id="wizardValidationTable">
                            <thead>
                                <tr id="wizardValidationHeaders">
                                    <th style="width: 15%;">Row #</th>
                                    <th style="width: 15%;">Status</th>
                                    <th style="width: 70%;">Logs & Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Validation list rows -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Step 4: Import Review -->
                <div class="wizard-pane" id="paneStep4" style="display: none;">
                    <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-file-invoice text-warning me-2"></i>Import Summary Review</h5>
                    
                    <div class="card p-3 shadow-none border-1 mb-4" style="background-color: #f8fafc; border-radius: 12px; font-size: 0.85rem;">
                        <div class="row g-2 text-start">
                            <div class="col-6"><strong class="text-secondary">Target Company:</strong></div><div class="col-6"><span id="revCompany" class="font-weight-bold">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Target Category:</strong></div><div class="col-6"><span id="revCategory" class="font-weight-bold text-capitalize">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Uploaded File:</strong></div><div class="col-6"><span id="revFileName" class="text-primary font-weight-bold">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Sheet Name:</strong></div><div class="col-6"><span id="revSheetName">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Total Records:</strong></div><div class="col-6"><span id="revTotalRows" class="font-weight-bold">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Valid Records:</strong></div><div class="col-6"><span id="revValidRows" class="text-success font-weight-bold">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Invalid Records:</strong></div><div class="col-6"><span id="revInvalidRows" class="text-danger font-weight-bold">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Duplicate Records:</strong></div><div class="col-6"><span id="revDuplicateRows" class="text-warning font-weight-bold">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Estimated New Assets:</strong></div><div class="col-6"><span id="revNewAssets" class="text-primary font-weight-bold" style="font-size: 1rem;">-</span></div>
                            <div class="col-6"><strong class="text-secondary">Upload Started By:</strong></div><div class="col-6"><span><?= htmlspecialchars($_SESSION['emp_id']) ?></span></div>
                            <div class="col-6"><strong class="text-secondary">Current Date & Time:</strong></div><div class="col-6"><span id="revDateTime">-</span></div>
                        </div>
                    </div>

                    <!-- Warning Confirmation Box -->
                    <div class="alert alert-warning p-3 border-2 mb-4 d-flex gap-3 align-items-start text-start" style="border-radius: 12px; border: 1px solid #ffeeba;">
                        <i class="fas fa-exclamation-triangle mt-1 text-warning" style="font-size: 1.5rem;"></i>
                        <div>
                            <h6 class="font-weight-bold mb-1" style="color: #856404;">You are about to import inventory records into:</h6>
                            <div style="font-size: 0.85rem; line-height: 1.6; color: #856404;">
                                * Company: <strong id="warningCompany">-</strong><br>
                                * Category: <strong id="warningCategory" class="text-capitalize">-</strong><br>
                                * Valid Records: <strong id="warningValidVal">-</strong><br>
                                * Invalid Records: <strong id="warningInvalidVal">-</strong><br>
                                * Duplicate Records: <strong id="warningDuplicateVal">-</strong><br><br>
                                <strong>This operation will create new inventory assets. Do you want to continue?</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 5: Real-time Import -->
                <div class="wizard-pane" id="paneStep5" style="display: none;">
                    <h5 class="font-weight-bold mb-3" style="color: #0f172a;"><i class="fas fa-upload text-primary me-2"></i>Processing Inventory Import</h5>
                    
                    <div class="card p-4 border-1 shadow-none text-center mb-4" style="background-color: #f8fafc; border-radius: 12px;">
                        <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        
                        <h6 class="font-weight-bold text-primary mb-2" id="wizardProgressText">Reading Excel...</h6>
                        
                        <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.85rem; max-width: 400px; margin: 0 auto;">
                            <span class="text-secondary font-weight-bold">Current Row: <span id="wizardCurrentRowVal">0</span> / <span id="wizardTotalRowsLimit">0</span></span>
                            <span class="text-secondary font-weight-bold">Time Remaining: <span id="wizardTimeRemainingVal">Estimating...</span></span>
                            <span class="text-primary font-weight-bold" id="wizardProgressPercentageVal">0%</span>
                        </div>
                        
                        <div class="progress mb-3" style="height: 12px; border-radius: 6px; max-width: 400px; margin: 0 auto;">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" id="wizardProgressBar"></div>
                        </div>
                        
                        <div class="d-flex justify-content-center gap-3 text-success font-weight-bold" style="font-size: 0.85rem;">
                            <span><i class="fas fa-check-circle me-1"></i>Successfully Inserted: <span id="wizardCountSuccess">0</span></span>
                            <span class="text-danger"><i class="fas fa-times-circle me-1"></i>Failed / Skipped: <span id="wizardCountFailed">0</span></span>
                        </div>
                    </div>
                </div>

                <!-- Step 6: Import Result -->
                <div class="wizard-pane" id="paneStep6" style="display: none;">
                    <div class="text-center p-4">
                        <i class="fas fa-check-circle text-success mb-3" style="font-size: 4rem;"></i>
                        <h3 class="font-weight-bold mb-2 text-success">Import Completed Successfully</h3>
                        <p class="text-secondary mb-4" style="font-size: 0.95rem;">All valid inventory records have been imported into the system.</p>
                        
                        <div class="row g-2 justify-content-center mb-4" style="max-width: 500px; margin: 0 auto;">
                            <div class="col-4">
                                <div class="p-3 bg-light border rounded">
                                    <strong style="font-size: 1.5rem; color: #16a34a;" id="resInsertedVal">0</strong>
                                    <div class="text-secondary font-weight-bold" style="font-size: 0.75rem;">INSERTED</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-3 bg-light border rounded">
                                    <strong style="font-size: 1.5rem; color: #64748b;" id="resSkippedVal">0</strong>
                                    <div class="text-secondary font-weight-bold" style="font-size: 0.75rem;">SKIPPED</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-3 bg-light border rounded">
                                    <strong style="font-size: 1.5rem; color: #dc2626;" id="resFailedVal">0</strong>
                                    <div class="text-secondary font-weight-bold" style="font-size: 0.75rem;">FAILED</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-danger text-start d-none" id="resErrorsBox" style="border-radius: 12px; font-size: 0.85rem; max-width: 600px; margin: 0 auto 20px auto;">
                            <h6 class="font-weight-bold alert-heading mb-1"><i class="fas fa-exclamation-triangle me-2"></i>Warnings & Errors Logged</h6>
                            <span>Some rows could not be imported because they failed validation constraints.</span>
                        </div>
                        
                        <div class="d-flex justify-content-center gap-2">
                            <button type="button" class="btn btn-outline-danger font-weight-bold" id="wizardDownloadErrorReportBtn" style="display: none;">
                                <i class="fas fa-file-download me-1"></i> Download Error Report
                            </button>
                            <button type="button" class="btn btn-outline-secondary font-weight-bold" id="wizardDownloadLogBtn">
                                <i class="fas fa-file-invoice me-1"></i> Download Import Log
                            </button>
                            <button type="button" class="btn btn-primary font-weight-bold" id="wizardBackToInventoryBtn">
                                <i class="fas fa-arrow-left me-1"></i> Back to Inventory
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Wizard Navigation Footer -->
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

        <!-- Upload History Section -->
        <div class="bulk-history-section">
            <div class="bulk-history-title"><i class="fas fa-history me-2 text-secondary"></i>Recent Upload History</div>

            <div class="bulk-history-table-container">
                <table class="table" id="bulkHistoryTable">
                    <thead>
                        <tr>
                            <th>File Name</th>
                            <th>Uploaded By</th>
                            <th>Date & Time</th>
                            <th class="text-center">Total Rows</th>
                            <th class="text-center text-success">Inserted</th>
                            <th class="text-center text-secondary">Skipped</th>
                            <th class="text-center text-danger">Failed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Dynamic history rows -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- JavaScript Integration: BOTH ERP REDESIGN & BULK UPLOAD -->
<script>
document.addEventListener("DOMContentLoaded", () => {
    const validCompanies = <?php echo json_encode(array_keys($js_factory_names)); ?>;
    const validUniqueCodes = <?php echo json_encode($js_short_names); ?>;
    const category = "<?php echo $js_category; ?>";
    const company = "<?php echo $js_company_code; ?>";
    const action = "<?php echo $js_action; ?>";
    
    // ----------------------------------------------------
    // 1. Gather original fields and inputs
    // ----------------------------------------------------
    const formFields = [];
    const originalForm = document.querySelector('.item-entry-form-container form');
    const originalContainer = document.querySelector('.item-entry-form-container');
    const erpMainContent = document.getElementById('erpMainContent');
    const erpFormBodyContainer = document.getElementById('erpFormBodyContainer');
    
    if (!originalForm || !originalContainer) {
        return;
    }

    const nativeInputs = originalForm.querySelectorAll('input, select, textarea');
    nativeInputs.forEach(input => {
        if (input.type === 'hidden' || input.type === 'submit' || input.tagName === 'BUTTON') return;
        if (input.id === 'unique_code_input') return; // custom logic input
        
        let labelText = '';
        if (input.id) {
            const label = originalForm.querySelector(`label[for="${input.id}"]`);
            if (label) {
                labelText = label.textContent.replace('*', '').trim();
            }
        }
        if (!labelText) {
            labelText = input.name.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        }
        
        formFields.push({
            name: input.name,
            label: labelText,
            required: input.required || input.hasAttribute('required'),
            type: input.tagName === 'SELECT' ? 'select' : input.type,
            options: input.tagName === 'SELECT' ? Array.from(input.options).map(o => o.value).filter(v => v !== '') : []
        });
    });

    // ----------------------------------------------------
    // 3. Move original Form into Redesigned Panel
    // ----------------------------------------------------
    erpFormBodyContainer.appendChild(originalForm);
    originalContainer.style.display = 'none';
    erpMainContent.style.display = 'block';

    const pageHeaderTitle = document.querySelector('h2.text-center.mb-3');
    if (pageHeaderTitle) {
        pageHeaderTitle.parentNode.insertBefore(erpMainContent, pageHeaderTitle.nextSibling);
        pageHeaderTitle.style.display = 'none';
    }

    // ----------------------------------------------------
    // 4. Redesign Input Fields Layout (Grouped sections)
    // ----------------------------------------------------
    const grouping = {
        'General Information': [
            'company_code', 'unique_code', 'serial_number', 'prd_serial_number', 'item_name', 'motherboard'
        ],
        'Asset Specification': [
            'brand_model', 'specification', 'used_for', 'installed_location', 'processor', 'ram', 'nv', 'ssd', 'hdd', 'display_size', 'type', 'color_bw', 'toner_cartiage', 'mode'
        ],
        'Employee Information': [
            'existing_user', 'existing_user_id', 'existing_user_designation', 'existing_dept', 'existing_company', 'user_designation', 'user_dept', 'user_id', 'existing_user_name'
        ],
        'Purchase Information': [
            'purchased_for_user', 'purchased_for_user_id', 'purchased_for_dept', 'purchased_for_user_designation', 'purchase_date', 'purchase_from_vendor', 'purchase_from', 'purchase_for', 'assign_date'
        ],
        'Warranty Information': [
            'replacement_warranty', 'service_warranty', 'warranty_period'
        ],
        'Additional Information': [
            'present_condition', 'servicing_date', 'comments'
        ]
    };

    const formElement = erpFormBodyContainer.querySelector('form');
    const formControls = [];
    const inputsToReorganize = formElement.querySelectorAll('input, select, textarea');
    
    inputsToReorganize.forEach(input => {
        if (input.type === 'hidden' || input.type === 'submit') return;
        
        const name = input.name;
        let parentDiv = input.closest('.mb-3') || input.parentNode;
        let label = parentDiv.querySelector('label');
        let labelText = label ? label.innerHTML : name.replace(/_/g, ' ');

        const fieldGroup = document.createElement('div');
        fieldGroup.className = 'erp-field-group';
        
        const newLabel = document.createElement('label');
        newLabel.innerHTML = labelText;
        fieldGroup.appendChild(newLabel);

        input.className = input.tagName === 'SELECT' ? 'erp-select' : 'erp-input';
        
        // Custom input event for unique code behavior
        if (name === 'company_code') {
            input.addEventListener('change', () => {
                if (typeof window.updateUniqueCode === 'function') window.updateUniqueCode();
            });
        }

        fieldGroup.appendChild(input);
        formControls.push({ name, element: fieldGroup });
        parentDiv.style.display = 'none';
    });

    const formGridWrapper = document.createElement('div');
    formGridWrapper.className = 'erp-form-wrapper-sections';

    Object.entries(grouping).forEach(([sectionTitle, fields]) => {
        const matchingControls = formControls.filter(ctrl => fields.includes(ctrl.name));
        if (matchingControls.length === 0) return;

        const section = document.createElement('div');
        section.className = 'erp-form-section';
        
        const title = document.createElement('h4');
        title.className = 'erp-section-title';
        
        let icon = 'fa-info-circle';
        if (sectionTitle.includes('General')) icon = 'fa-sliders-h';
        if (sectionTitle.includes('Specification')) icon = 'fa-laptop';
        if (sectionTitle.includes('Employee')) icon = 'fa-user-tie';
        if (sectionTitle.includes('Purchase')) icon = 'fa-shopping-cart';
        if (sectionTitle.includes('Warranty')) icon = 'fa-shield-alt';
        
        title.innerHTML = `<i class="fas ${icon}"></i> ${sectionTitle}`;
        section.appendChild(title);

        const divider = document.createElement('div');
        divider.className = 'erp-section-divider';
        section.appendChild(divider);

        const grid = document.createElement('div');
        grid.className = 'erp-input-grid';
        
        matchingControls.forEach(ctrl => grid.appendChild(ctrl.element));
        section.appendChild(grid);
        formGridWrapper.appendChild(section);
    });

    formElement.insertBefore(formGridWrapper, formElement.firstChild);

    const stickyFooter = document.createElement('div');
    stickyFooter.className = 'erp-sticky-footer';
    
    const resetBtn = document.createElement('button');
    resetBtn.type = 'button';
    resetBtn.className = 'erp-btn';
    resetBtn.innerHTML = 'Reset Form';
    resetBtn.addEventListener('click', () => {
        formElement.reset();
        if (typeof window.updateUniqueCode === 'function') window.updateUniqueCode();
    });

    // Check if dynamic unique code is editable
    const uniqueInput = formElement.querySelector('#unique_code_input');
    if (uniqueInput) {
        const wrapper = document.createElement('div');
        wrapper.className = 'erp-field-group';
        wrapper.innerHTML = `<label>Unique Code *</label>`;
        uniqueInput.className = 'erp-input';
        wrapper.appendChild(uniqueInput);
        
        const specGrid = formGridWrapper.querySelector('.erp-input-grid');
        if (specGrid) {
            specGrid.insertBefore(wrapper, specGrid.firstChild);
        }
    }

    const submitBtn = document.createElement('button');
    submitBtn.type = 'submit';
    submitBtn.className = 'erp-btn erp-btn-primary';
    submitBtn.innerHTML = '<i class="fas fa-save me-1"></i> Save Asset';

    stickyFooter.appendChild(resetBtn);
    stickyFooter.appendChild(submitBtn);
    formElement.appendChild(stickyFooter);

    // ----------------------------------------------------
    // 5. Tab Switches between Manual Form and Bulk Upload
    // ----------------------------------------------------
    const erpTabManualBtn = document.getElementById('erpTabManualBtn');
    const erpTabBulkBtn = document.getElementById('erpTabBulkBtn');
    const erpManualEntryPanel = document.getElementById('erpManualEntryPanel');
    const erpBulkEntryPanel = document.getElementById('erpBulkEntryPanel');

    erpTabManualBtn.addEventListener('click', () => {
        erpTabManualBtn.classList.add('active');
        erpTabBulkBtn.classList.remove('active');
        erpManualEntryPanel.style.display = 'block';
        erpBulkEntryPanel.style.display = 'none';
    });

    erpTabBulkBtn.addEventListener('click', () => {
        erpTabBulkBtn.classList.add('active');
        erpTabManualBtn.classList.remove('active');
        erpManualEntryPanel.style.display = 'none';
        erpBulkEntryPanel.style.display = 'block';
        loadUploadHistory();
    });

    // Auto-select tab from query params if specified
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'bulk') {
        erpTabBulkBtn.click();
    }

    // ----------------------------------------------------
    // 6. Enterprise ERP Import Wizard Logic
    // ----------------------------------------------------
    let currentStep = 1;
    let file = null;
    let workbook = null;
    let parsedRows = [];
    let validationReport = [];
    let importErrors = [];
    let validCount = 0;
    let invalidCount = 0;
    let duplicateCount = 0;

    const companySelect = document.getElementById('wizardCompanySelect');
    const categorySelect = document.getElementById('wizardCategorySelect');
    const fileInput = document.getElementById('wizardFileInput');
    const dropzone = document.getElementById('wizardDropzone');
    const downloadTemplateBtn = document.getElementById('wizardDownloadTemplateBtn');

    const btnPrev = document.getElementById('btnWizardPrev');
    const btnNext = document.getElementById('btnWizardNext');
    const btnCancel = document.getElementById('btnWizardCancel');

    // Handle Dropdown Redirections (Dynamic adaptation)
    companySelect.addEventListener('change', () => {
        const newComp = companySelect.value;
        if (newComp !== company) {
            window.parent.location.href = `item.php?company=${encodeURIComponent(newComp)}&action=${encodeURIComponent(action)}&category=${encodeURIComponent(category)}&tab=bulk`;
        }
    });

    categorySelect.addEventListener('change', () => {
        const newCat = categorySelect.value;
        if (newCat !== category) {
            window.parent.location.href = `item.php?company=${encodeURIComponent(company)}&action=${encodeURIComponent(action)}&category=${encodeURIComponent(newCat)}&tab=bulk`;
        }
    });

    // Stepper pane navigation
    function goToStep(step) {
        currentStep = step;
        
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

        // Update panes
        document.querySelectorAll('.wizard-pane').forEach(pane => {
            pane.style.display = 'none';
        });
        document.getElementById(`paneStep${currentStep}`).style.display = 'block';

        // Update button states
        btnPrev.style.display = (currentStep > 1 && currentStep < 5) ? 'inline-block' : 'none';
        btnCancel.style.display = (currentStep < 5) ? 'inline-block' : 'none';
        
        if (currentStep === 4) {
            btnNext.innerHTML = '<i class="fas fa-play me-1"></i> Start Import';
            btnNext.className = 'btn btn-success font-weight-bold ms-auto';
        } else if (currentStep >= 5) {
            btnNext.style.display = 'none';
            btnPrev.style.display = 'none';
            btnCancel.style.display = 'none';
        } else {
            btnNext.innerHTML = 'Next <i class="fas fa-arrow-right ms-1"></i>';
            btnNext.className = 'btn btn-primary font-weight-bold ms-auto';
            btnNext.style.display = 'inline-block';
        }
    }

    // Reset wizard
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
        goToStep(1);
    }

    btnCancel.addEventListener('click', resetWizard);
    btnPrev.addEventListener('click', () => {
        if (currentStep > 1) goToStep(currentStep - 1);
    });

    btnNext.addEventListener('click', async () => {
        if (currentStep === 1) {
            if (!file) {
                alert("Please drag & drop or select an Excel file first.");
                return;
            }
            goToStep(2);
        } else if (currentStep === 2) {
            goToStep(3);
            await runStep3Validation();
        } else if (currentStep === 3) {
            loadStep4Review();
        } else if (currentStep === 4) {
            await runStep5Import();
        }
    });

    // Download template based on dynamic formFields
    downloadTemplateBtn.addEventListener('click', () => {
        const headers = formFields.map(f => f.label);
        const data = [headers];
        
        const sampleRow = formFields.map(f => {
            if (f.name === 'company_code') return company || 'HO';
            if (f.name === 'unique_code') return validUniqueCodes[0] || 'LP';
            if (f.name === 'serial_number' || f.name === 'prd_serial_number') return 'SN' + Math.floor(Math.random() * 1000000);
            if (f.name.includes('date')) return '2026-07-15';
            if (f.name.includes('id') && f.type === 'number') return '100';
            if (f.required) return 'Required';
            return '';
        });
        data.push(sampleRow);
        
        const ws = XLSX.utils.aoa_to_sheet(data);
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, "Sample");
        XLSX.writeFile(wb, `${category}_sample_template.xlsx`);
    });

    // File selection / drag & drop events
    dropzone.addEventListener('click', () => fileInput.click());
    
    dropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropzone.classList.add('dragover');
    });
    
    dropzone.addEventListener('dragleave', () => {
        dropzone.classList.remove('dragover');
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
            alert("Unsupported file format. Please upload an Excel (.xlsx, .xls) or CSV file.");
            return;
        }
        
        const reader = new FileReader();
        reader.onload = async (e) => {
            try {
                const data = new Uint8Array(e.target.result);
                const wb = XLSX.read(data, { type: 'array' });
                analyzeExcel(fileObj, wb);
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

    // Step 2 excel structure audit
    function analyzeExcel(fileObj, wb) {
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
            formFields.forEach(field => {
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

        // Output report
        document.getElementById('anaFileName').textContent = file.name;
        document.getElementById('anaFileSize').textContent = formatBytes(file.size);
        document.getElementById('anaSheetName').textContent = sheetName;
        document.getElementById('anaTotalRows').textContent = parsedRows.length;
        document.getElementById('anaDetectedCols').textContent = headers.length;
        
        const requiredFields = formFields.filter(f => f.required);
        const optionalFields = formFields.filter(f => !f.required);
        document.getElementById('anaRequiredCols').textContent = requiredFields.length;
        document.getElementById('anaOptionalCols').textContent = optionalFields.length;

        // Categorize columns
        const mapped = [];
        const missing = [];
        const extra = [];

        formFields.forEach(field => {
            const isMapped = headers.some(h => {
                const cleanH = h.toLowerCase().replace(/[^a-z0-9]/g, '');
                const cleanL = field.label.toLowerCase().replace(/[^a-z0-9]/g, '');
                const cleanN = field.name.toLowerCase().replace(/[^a-z0-9]/g, '');
                return cleanH === cleanL || cleanH === cleanN;
            });
            
            if (isMapped) {
                mapped.push(field.label);
            } else {
                if (field.required) {
                    missing.push(field.label);
                }
            }
        });

        headers.forEach(h => {
            const cleanH = h.toLowerCase().replace(/[^a-z0-9]/g, '');
            const isKnown = formFields.some(field => {
                const cleanL = field.label.toLowerCase().replace(/[^a-z0-9]/g, '');
                const cleanN = field.name.toLowerCase().replace(/[^a-z0-9]/g, '');
                return cleanH === cleanL || cleanH === cleanN;
            });
            if (!isKnown && h) {
                extra.push(h);
            }
        });

        document.getElementById('colMappedList').innerHTML = mapped.map(col => `• ${col}`).join('<br>') || 'None';
        document.getElementById('colMissingList').innerHTML = missing.map(col => `• ${col}`).join('<br>') || 'None';
        document.getElementById('colExtraList').innerHTML = extra.map(col => `• ${col}`).join('<br>') || 'None';

        goToStep(2);
    }

    // Step 3 dynamic validator checks
    async function runStep3Validation() {
        const tableBody = document.querySelector('#wizardValidationTable tbody');
        tableBody.innerHTML = `<tr><td colspan="3" class="text-center p-4"><i class="fas fa-spinner fa-spin me-2 text-primary"></i>Running real-time database validation checks...</td></tr>`;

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
                    category: category,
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
            console.error("Batch validation failed, using client-side fallback", err);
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

        validationReport = [];
        validCount = 0;
        invalidCount = 0;
        duplicateCount = 0;

        tableBody.innerHTML = '';

        parsedRows.forEach(row => {
            const errors = [];
            
            formFields.forEach(field => {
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
                    errors.push(`Duplicate Purbani/Product Serial in Database: "${serial}"`);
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

            const tr = document.createElement('tr');
            const badgeClass = isRowValid ? 'bg-success' : 'bg-danger';
            const badgeText = isRowValid ? 'Valid' : 'Invalid';
            const errorsList = isRowValid ? '<span class="text-success">Passed validation checks</span>' : `<span class="text-danger">${errors.join(', ')}</span>`;
            
            tr.innerHTML = `
                <td class="font-weight-bold">Row ${row.rowNum}</td>
                <td><span class="badge ${badgeClass}">${badgeText}</span></td>
                <td>${errorsList}</td>
            `;
            tableBody.appendChild(tr);
        });

        document.getElementById('wizardTotalRowsVal').textContent = parsedRows.length;
        document.getElementById('wizardValidRowsVal').textContent = validCount;
        document.getElementById('wizardInvalidRowsVal').textContent = invalidCount;
        document.getElementById('wizardDuplicateRowsVal').textContent = duplicateCount;
    }

    // Step 4 summary sheets
    function loadStep4Review() {
        const formattedDateTime = new Date().toLocaleString();
        
        document.getElementById('revCompany').textContent = `${companySelect.options[companySelect.selectedIndex].text}`;
        document.getElementById('revCategory').textContent = `${categorySelect.value}`;
        document.getElementById('revFileName').textContent = file.name;
        document.getElementById('revSheetName').textContent = workbook.SheetNames[0];
        document.getElementById('revTotalRows').textContent = parsedRows.length;
        document.getElementById('revValidRows').textContent = validCount;
        document.getElementById('revInvalidRows').textContent = invalidCount;
        document.getElementById('revDuplicateRows').textContent = duplicateCount;
        
        const estimatedNew = validCount;
        document.getElementById('revNewAssets').textContent = estimatedNew;
        document.getElementById('revDateTime').textContent = formattedDateTime;

        // Confirmation warning box details
        document.getElementById('warningCompany').textContent = `${companySelect.options[companySelect.selectedIndex].text}`;
        document.getElementById('warningCategory').textContent = `${categorySelect.value}`;
        document.getElementById('warningValidVal').textContent = validCount;
        document.getElementById('warningInvalidVal').textContent = invalidCount;
        document.getElementById('warningDuplicateVal').textContent = duplicateCount;

        goToStep(4);
    }

    // Step 5 real-time imports execution (in chunks)
    async function runStep5Import() {
        goToStep(5);
        
        const validRowsToImport = validationReport.filter(row => row.valid).map(row => row.data);
        const total = validRowsToImport.length;
        
        document.getElementById('wizardTotalRowsLimit').textContent = total;
        document.getElementById('wizardCurrentRowVal').textContent = '0';
        
        let successCount = 0;
        let failCount = 0;
        importErrors = [];
        const importLogs = [];
        
        const chunkSize = 15;
        const totalChunks = Math.ceil(total / chunkSize);
        const startTime = Date.now();
        
        for (let chunkIdx = 0; chunkIdx < totalChunks; chunkIdx++) {
            const start = chunkIdx * chunkSize;
            const end = Math.min(start + chunkSize, total);
            const chunkRows = validRowsToImport.slice(start, end);
            
            document.getElementById('wizardProgressText').textContent = `Importing batch ${chunkIdx + 1}/${totalChunks} (Rows ${start + 1}-${end})...`;
            
            try {
                const response = await fetch('import_batch.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        category: categorySelect.value,
                        company: companySelect.value,
                        rows: chunkRows
                    })
                });
                
                const result = await response.json();
                if (result.status === 'success') {
                    successCount += result.imported;
                    failCount += result.failed;
                    
                    chunkRows.forEach((row, i) => {
                        const serial = row.serial_number || row.prd_serial_number || 'N/A';
                        importLogs.push(`Row ${start + i + 2}: Successfully inserted asset with Serial Number ${serial}.`);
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
                            reason: result.message || 'Row batch failure'
                        });
                    });
                }
            } catch (err) {
                failCount += chunkRows.length;
                chunkRows.forEach((row, i) => {
                    importErrors.push({
                        row: start + i + 2,
                        column: 'Network',
                        reason: err.message || 'Connection lost'
                    });
                });
            }
            
            const finished = end;
            const percent = Math.round((finished / total) * 100);
            
            // Progress Bar
            document.getElementById('wizardProgressBar').style.width = `${percent}%`;
            document.getElementById('wizardProgressPercentageVal').textContent = `${percent}%`;
            document.getElementById('wizardCurrentRowVal').textContent = finished;
            document.getElementById('wizardCountSuccess').textContent = successCount;
            document.getElementById('wizardCountFailed').textContent = failCount + (parsedRows.length - total);
            
            // ETA
            const timeSpent = (Date.now() - startTime) / 1000;
            const speed = finished / timeSpent;
            const remaining = total - finished;
            const remainingTimeSeconds = speed > 0 ? Math.round(remaining / speed) : 0;
            
            document.getElementById('wizardTimeRemainingVal').textContent = remainingTimeSeconds > 0 ? `${remainingTimeSeconds}s remaining` : 'Less than 1s remaining';
        }
        
        // Log history to database
        try {
            await fetch('validate_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'log_history',
                    category: categorySelect.value,
                    file_name: file.name,
                    total_rows: parsedRows.length,
                    inserted_rows: successCount,
                    skipped_rows: parsedRows.length - successCount,
                    failed_rows: failCount
                })
            });
        } catch (err) {
            console.error("Failed to log upload history", err);
        }
        
        // Setup download handlers
        setupDownloadLogs(importLogs);
        
        // Step 6 Results Screen
        loadStep6Result(successCount, parsedRows.length - successCount, failCount);
    }

    function setupDownloadLogs(logs) {
        // Log File Downloader
        document.getElementById('wizardDownloadLogBtn').onclick = () => {
            let logContent = `IT INVENTORY IMPORT PROCESS LOG\nCategory: ${categorySelect.value.toUpperCase()}\nCompany: ${companySelect.value.toUpperCase()}\nDate: ${new Date().toLocaleString()}\n\n`;
            logContent += `Successfully Imported Records count: ${logs.length}\n`;
            logContent += `========================================================\n\n`;
            logContent += logs.join('\n');
            
            const blob = new Blob([logContent], { type: 'text/plain;charset=utf-8;' });
            const link = document.createElement("a");
            link.href = URL.createObjectURL(blob);
            link.setAttribute("download", `${category}_import_success_log.txt`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        };

        // Error report downloader
        document.getElementById('wizardDownloadErrorReportBtn').onclick = () => {
            let reportContent = `IT INVENTORY IMPORT ERROR REPORT\nCategory: ${categorySelect.value.toUpperCase()}\nCompany: ${companySelect.value.toUpperCase()}\nDate: ${new Date().toLocaleString()}\n\n`;
            reportContent += `Row Number\tColumn/Field\tReason/Description\n`;
            reportContent += `========================================================\n`;
            importErrors.forEach(err => {
                reportContent += `Row ${err.row}\t${err.column}\t${err.reason}\n`;
            });
            
            const blob = new Blob([reportContent], { type: 'text/plain;charset=utf-8;' });
            const link = document.createElement("a");
            link.href = URL.createObjectURL(blob);
            link.setAttribute("download", `${category}_import_error_report.txt`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        };
    }

    function loadStep6Result(inserted, skipped, failed) {
        document.getElementById('resInsertedVal').textContent = inserted;
        document.getElementById('resSkippedVal').textContent = skipped;
        document.getElementById('resFailedVal').textContent = failed;
        
        const errorBtn = document.getElementById('wizardDownloadErrorReportBtn');
        if (importErrors.length > 0) {
            document.getElementById('resErrorsBox').classList.remove('d-none');
            errorBtn.style.display = 'inline-block';
        } else {
            document.getElementById('resErrorsBox').classList.add('d-none');
            errorBtn.style.display = 'none';
        }
        
        goToStep(6);
    }

    // Step 6 Buttons Handlers
    document.getElementById('wizardBackToInventoryBtn').addEventListener('click', () => {
        window.location.reload();
    });

    // ----------------------------------------------------
    // 7. Load Upload History from DB
    // ----------------------------------------------------
    async function loadUploadHistory() {
        const historyTableBody = document.querySelector('#bulkHistoryTable tbody');
        historyTableBody.innerHTML = '<tr><td colspan="7" class="text-center p-3"><i class="fas fa-spinner fa-spin me-2 text-secondary"></i>Loading recent uploads...</td></tr>';
        
        try {
            const response = await fetch('validate_batch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'get_history',
                    category: category
                })
            });
            const result = await response.json();
            if (result.status === 'success' && result.history.length > 0) {
                historyTableBody.innerHTML = '';
                result.history.forEach(log => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="font-weight-bold text-start"><i class="fas fa-file-excel text-success me-2"></i>${log.file_name}</td>
                        <td class="text-start">${log.uploaded_by}</td>
                        <td class="text-start">${log.upload_time_formatted}</td>
                        <td class="text-center font-weight-bold">${log.total_rows}</td>
                        <td class="text-center text-success font-weight-bold">${log.inserted_rows}</td>
                        <td class="text-center text-secondary font-weight-bold">${log.skipped_rows}</td>
                        <td class="text-center text-danger font-weight-bold">${log.failed_rows}</td>
                    `;
                    historyTableBody.appendChild(tr);
                });
            } else {
                historyTableBody.innerHTML = '<tr><td colspan="7" class="text-center text-muted p-3">No upload records found.</td></tr>';
            }
        } catch (err) {
            historyTableBody.innerHTML = '<tr><td colspan="7" class="text-center text-danger p-3">Failed to load history.</td></tr>';
        }
    }
    
    // Set history loader global reference
    window.loadUploadHistory = loadUploadHistory;
});
</script>
