<?php
require_once __DIR__ . '/asset_serial_columns_helper.php';
// bulk_import.php
// Reusable inline template for bulk asset importing and complete 2026 ERP Import Wizard.
if (!isset($action) || $action !== 'entry') {
    return;
}

// Pass PHP variables to JS
$js_category = isset($category) ? $category : '';
$js_company_code = isset($company_code) ? $company_code : '';
$js_company_name = isset($company_name) ? $company_name : '';

// Fetch dynamic counts for dashboard metrics
$total_assets = 0;
$available_assets = 0;
try {
    $db_table = strtolower(str_replace(['-', ' '], '_', trim($js_category)));
    
    // 1. Total assets
    $total_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$db_table` WHERE company_code = :c AND delete_flag = 0");
    $total_stmt->execute([':c' => $js_company_code]);
    $total_assets = (int)$total_stmt->fetchColumn();
    
    // 2. Available assets (in stock, no user assigned)
    $avail_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$db_table` 
        WHERE company_code = :c 
        AND delete_flag = 0 
        AND scrap_flag = 0 
        AND transfer_flag = 0 
        AND (existing_user_id IS NULL OR existing_user_id = '' OR existing_user_id = 0 OR existing_user = '' OR existing_user IS NULL)");
    $avail_stmt->execute([':c' => $js_company_code]);
    $available_assets = (int)$avail_stmt->fetchColumn();
} catch (Exception $e) {
    // If table or columns do not exist
}

// 3. Real-time Stock In available quantity for this category + company
$stock_in_available = 0;
try {
    $norm_cat = strtolower(preg_replace('/[^a-z0-9]/i', '', $js_category));
    $si_stmt = $pdo->prepare("SELECT COALESCE(SUM(s.quantity), 0)
        FROM stock_in s
        JOIN stock_catalog p ON s.product_id = p.id
        WHERE (LOWER(REPLACE(REPLACE(p.category, '-', ''), '_', '')) = :norm_cat
               OR LOWER(REPLACE(REPLACE(p.product_name, '-', ''), '_', '')) = :norm_cat)
          AND s.company_code = :c
          AND (s.present_status = 'In Stock' OR s.present_status IS NULL OR s.present_status = '')");
    $si_stmt->execute([':norm_cat' => $norm_cat, ':c' => $js_company_code]);
    $stock_in_available = (int)$si_stmt->fetchColumn();
} catch (Exception $e) {
}

// Format plural category name
$plural_category = ucfirst(str_replace(['_', '-'], ' ', $js_category));
if (substr(strtolower($plural_category), -1) !== 's') {
    $plural_category .= 's';
}

require_once __DIR__ . '/custom_columns_helper.php';
$entry_category_page = file_exists(__DIR__ . '/' . $js_category . '.php')
    ? $js_category . '.php'
    : basename($_SERVER['PHP_SELF']);
$entry_url = $entry_category_page . '?action=entry&company=' . urlencode($js_company_code) . '&category=' . urlencode($js_category);
$draftColumnsEnabled = inventory_can_module($pdo, 'asset_drafts') && asset_draft_columns_installed($pdo);
$entryDraft = null;
$entryDraftColumns = $entryDraftValues = [];
$entryDraftNotice = '';
try {
    $entryDraftId = asset_draft_id($_GET, 'draft');
    if ($entryDraftId) {
        if (!$draftColumnsEnabled) throw new DomainException('Asset Drafts is unavailable for this account.');
        $draftCategory = asset_draft_category($pdo, $js_category, $table_name);
        $entryDraft = asset_draft_owned($pdo, $entryDraftId, $js_company_code, (int)$draftCategory['id']);
        $entryDraftValues = asset_approval_open($entryDraft['form_payload']);
        $entryDraftColumns = asset_draft_columns($pdo, $entryDraftId);
    }
} catch (Throwable $error) {
    $entryDraft = null;
    $entryDraftValues = [];
    $entryDraftNotice = $error instanceof DomainException ? $error->getMessage() : 'Could not open this asset draft.';
}
$draftEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<!-- Load SheetJS for Excel Reading and Writing -->
<?php require_once __DIR__ . '/partials/select_menu.php'; ?>
<script src="js/xlsx.full.min.js"></script>

<!-- CSS Styles for Redesigned 2026 ERP Main Content Area -->
<style>
/* Override default layout restrictions to allow scrolling for entry forms/wizards */
html, body {
    height: auto !important;
    min-height: 100vh !important;
    overflow-y: auto !important;
    overflow-x: hidden !important;
}
body > div {
    height: auto !important;
    max-height: none !important;
    overflow: visible !important;
}

/* Hide the original basic content initially to prevent FOUC */
.item-entry-form-container, .text-center.mb-3 {
    display: none !important;
}

/* Redesigned Container */
.erp-main-content {
    padding: clamp(8px, 2vw, 20px);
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
    border-radius: 12px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
    overflow: hidden;
    margin-bottom: 16px;
}
.erp-form-header {
    padding: 10px clamp(12px, 2vw, 20px);
    border-bottom: 1px solid #e2e8f0;
    background-color: #ffffff;
}
.erp-form-header h3 {
    font-size: 0.95rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0;
}
.erp-form-body {
    padding: 12px clamp(12px, 2vw, 20px);
}

/* Redesigned Form Sections Layout & Spacing */
.erp-form-section {
    margin-bottom: 14px;
}
.erp-form-section:last-child {
    margin-bottom: 0;
}
.erp-section-title {
    font-size: 0.875rem;
    font-weight: 700;
    color: #1e293b;
    margin: 0 0 6px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.erp-section-title i {
    color: #2563eb;
    font-size: 0.82rem;
}
.erp-system-info-switch { margin: 0 0 0 auto; font-size: .75rem; white-space: nowrap; }
.erp-system-info-switch .form-check-input { cursor: pointer; }
.erp-system-info-switch + .erp-section-count { margin-left: 4px; }
.erp-section-divider {
    height: 1px;
    background-color: #e2e8f0;
    margin-bottom: 8px;
}

/* 3-Column Responsive Grid */
.erp-input-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px 12px;
}
@media (max-width: 992px) {
    .erp-input-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 576px) {
    .erp-input-grid { grid-template-columns: minmax(0, 1fr); }
}

.erp-field-group {
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.erp-field-full {
    grid-column: 1 / -1;
}
.erp-field-group label {
    font-size: 0.8125rem;
    font-weight: 600;
    color: #334155;
    margin: 0;
    overflow-wrap: anywhere;
}
.erp-required-label:has(+ [aria-required="true"])::after {
    content: " *";
    color: #b91c1c;
}
.erp-field-group:has(> #unique_code.d-none) > label[for="unique_code"],
.erp-field-group:has(> #unique_code_input.d-none) > label[for="unique_code_input"] {
    display: none;
}
.erp-input, .erp-select, .erp-textarea,
.erp-main-content #stock_in_item_selector {
    min-height: 34px;
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    background-color: #ffffff;
    color: #0f172a;
    font-size: 0.875rem;
    padding: 5px 10px;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    width: 100%;
    line-height: 1.35;
}
.erp-textarea {
    height: 66px;
    min-height: 60px;
    resize: vertical;
}
@media (pointer: coarse) {
    .erp-input, .erp-select, .erp-main-content #stock_in_item_selector {
        min-height: 40px;
    }
}
.erp-input:focus, .erp-select:focus, .erp-textarea:focus,
.erp-main-content #stock_in_item_selector:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
    outline: none;
}
.erp-input[readonly], .erp-textarea[readonly],
.erp-input:disabled, .erp-select:disabled, .erp-textarea:disabled {
    background-color: #f8fafc;
}
.erp-field-group > :user-invalid {
    border-color: #dc2626;
}

.erp-main-content .stock-in-autofill-container .card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}
.erp-main-content .stock-in-autofill-container label {
    color: #334155;
    font-size: 0.8125rem;
    font-weight: 600;
}
.erp-main-content #stock_in_item_selector {
    padding-right: 32px;
    background-position: right 10px center;
}

/* ── Field fill status: empty vs filled vs required-missing ── */
.erp-field-group.is-empty .erp-input,
.erp-field-group.is-empty .erp-select,
.erp-field-group.is-empty .erp-textarea {
    background-color: #f8fafc;
    border-style: solid;
    border-color: #cbd5e1;
}
.erp-field-group.is-filled .erp-input,
.erp-field-group.is-filled .erp-select,
.erp-field-group.is-filled .erp-textarea {
    background-color: #f0fdf4;
    border-color: #4ade80;
    border-style: solid;
}
.erp-field-group.is-filled label { color: #166534; }
.erp-show-errors .erp-field-group.is-required.is-empty .erp-input,
.erp-show-errors .erp-field-group.is-required.is-empty .erp-select,
.erp-show-errors .erp-field-group.is-required.is-empty .erp-textarea {
    background-color: #fef2f2;
    border-color: #ef4444;
    box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.12);
}
.erp-field-group .erp-input:focus,
.erp-field-group .erp-select:focus,
.erp-field-group .erp-textarea:focus {
    background-color: #ffffff;
    border-color: #3b82f6;
    border-style: solid;
}
.erp-password-field {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
}
.erp-password-field > .erp-input,
.erp-password-toggle {
    grid-area: 2 / 1;
}
.erp-password-field > .erp-input {
    padding-inline-end: 4rem;
}
.erp-password-field > .erp-input::-ms-reveal {
    display: none;
}
.erp-password-toggle {
    z-index: 1;
    justify-self: end;
    align-self: stretch;
    margin: 1px;
    padding: 0 0.65rem;
    border: 0;
    border-radius: 5px;
    background: transparent;
    color: #2459ba;
    font-size: 0.75rem;
    font-weight: 600;
}
.erp-password-toggle:hover,
.erp-password-toggle:focus-visible {
    background-color: #eaf1fe;
}
.erp-password-toggle:focus-visible {
    outline: 2px solid #2459ba;
    outline-offset: -2px;
}
.erp-field-status {
    float: inline-end;
    margin-inline-start: 6px;
    font-size: 0.66rem;
    font-weight: 700;
    display: none;
    align-items: center;
    gap: 3px;
}
.erp-field-group.is-filled .erp-field-status.ok { display: inline-flex; color: #16a34a; }

.erp-section-count {
    margin-left: auto;
    font-size: 0.68rem;
    font-weight: 700;
    color: #64748b;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    border-radius: 999px;
    padding: 1px 8px;
    text-transform: none;
    letter-spacing: 0;
}
.erp-section-count.complete { color: #166534; background: #dcfce7; border-color: #86efac; }
.erp-section-count.missing { color: #b45309; background: #fef3c7; border-color: #fcd34d; }

.erp-progress {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 8px 12px;
    margin-bottom: 10px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #ffffff;
    font-size: 0.75rem;
    color: #475569;
}
.erp-progress-bar {
    flex: 1 1 200px;
    height: 8px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
}
.erp-progress-bar > span {
    display: block;
    height: 100%;
    width: 0;
    background: linear-gradient(90deg, #22c55e, #16a34a);
    border-radius: 999px;
    transition: width 0.25s ease;
}
.erp-progress-legend { display: flex; gap: 10px; flex-wrap: wrap; }
.erp-progress-legend span { display: inline-flex; align-items: center; gap: 4px; }
.erp-progress-legend i.dot { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.erp-footer-status { font-size: 0.75rem; font-weight: 600; align-self: center; }
.erp-footer-status.ok { color: #16a34a; }
.erp-footer-status.missing { color: #b45309; }

.erp-sticky-footer {
    position: sticky;
    bottom: 0;
    background: #ffffff;
    border-top: 1px solid #e2e8f0;
    padding: 8px 18px;
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    z-index: 90;
    box-shadow: 0 -2px 6px rgba(0, 0, 0, 0.03);
    margin-top: 12px;
}
.erp-btn {
    min-height: 38px;
    padding: 0 18px;
    font-size: 12.5px;
    font-weight: 600;
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    background-color: #ffffff;
    color: #475569;
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    justify-content: center;
    min-width: 105px;
    text-decoration: none;
}
.erp-btn:hover {
    background-color: #f8fafc;
    border-color: #94a3b8;
    color: #1e293b;
}
.erp-btn-primary {
    background-color: #2563eb;
    color: #ffffff;
    border-color: #2563eb;
}
.erp-btn-primary:hover {
    background-color: #1d4ed8;
    border-color: #1d4ed8;
    box-shadow: 0 2px 8px rgba(37,99,235,0.25);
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
.entry-topbar-actions {
    display: flex;
    gap: 6px;
    align-items: center;
}
.entry-topbar-actions .btn {
    font-size: 0.78rem;
    font-weight: 600;
    padding: 5px 12px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s ease;
    border: 1px solid transparent;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
}
.entry-topbar-actions .btn-column {
    background: #ecfdf5;
    color: #059669;
    border-color: #a7f3d0;
}
.entry-topbar-actions .btn-column:hover {
    background: #d1fae5;
    color: #047857;
    border-color: #6ee7b7;
}
.entry-topbar-actions .btn-entry-fields {
    background: #edf4ff;
    color: #2459ba;
    border-color: #c6d9f4;
}
.entry-topbar-actions .btn-entry-fields:hover {
    background: #dceaff;
}
.entry-topbar-actions {
    flex-wrap: wrap;
    justify-content: flex-end;
}
.entry-column-dialog {
    overflow: auto;
    width: min(420px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    padding: 20px;
    border: 1px solid #d5e0ef;
    border-radius: 10px;
    background: #fff;
    color: #193454;
    box-shadow: 0 16px 42px #19345433;
}
.entry-column-dialog::backdrop {
    background: #0f172a88;
}
.entry-column-dialog h2 {
    margin: 0 0 8px;
    font-size: 18px;
}
.entry-column-dialog p {
    color: #526985;
    font-size: 13px;
}


.service-date { position: relative; }
.service-date .erp-input { padding-right: 42px; }
.service-date .service-picker {
    position: absolute;
    bottom: 3px;
    right: 5px;
    width: 30px;
    height: 28px;
    border: 0;
    background: transparent;
    color: transparent;
    cursor: pointer;
}
.service-picker::-webkit-calendar-picker-indicator { position: absolute; inset: 4px; cursor: pointer; }

.stock-column-dialog {
    width: min(530px, calc(100% - 32px));
    padding: 0;
    border-radius: 14px;
    font: inherit;
    color: #193454;
    box-shadow: 0 22px 65px #0f172a40;
}
.stock-column-dialog::backdrop {
    background: #0f172a80;
}
.stock-column-dialog[open] {
    animation: stockColumnEnter 160ms ease-out;
}
@keyframes stockColumnEnter {
    from { opacity: 0; transform: translateY(6px); }
    to { opacity: 1; transform: translateY(0); }
}
@media (prefers-reduced-motion: reduce) {
    .stock-column-dialog[open] { animation: none; }
}
.stock-column-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 18px 22px;
    border-bottom: 1px solid #dce6f3;
    background: #f4f7fc;
}
.stock-column-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border: 1px solid #d2e1f5;
    border-radius: 9px;
    color: #2457b7;
    background: #e8f0fc;
}
.stock-column-header h2 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
}
.stock-column-header p {
    margin: 3px 0 0;
    overflow-wrap: anywhere;
    font-size: .77rem;
}
.stock-column-body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr);
    gap: 14px;
    padding: 18px 22px;
}
.stock-column-body[hidden] {
    display: none;
}
.stock-column-result {
    margin: 18px 22px;
    font-size: .85rem;
    font-weight: 600;
}
.stock-column-field {
    display: grid;
    gap: 5px;
    margin: 0;
    color: #193454;
    font-size: .8rem;
    font-weight: 650;
}
.stock-column-full {
    grid-column: 1 / -1;
}
.stock-column-required {
    color: #a1283a;
}
.stock-column-field :is(input, select, textarea) {
    width: 100%;
    min-height: 38px;
    border-color: #c6d6eb;
    border-radius: 7px;
    color: #193454;
    font-family: inherit;
    font-size: .85rem;
}
.stock-column-field :is(input, select, textarea):focus {
    border-color: #527fc7;
    box-shadow: 0 0 0 3px #2457b721;
}
.stock-column-field textarea {
    min-height: 72px;
    resize: vertical;
}
.stock-column-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
    padding: 14px 22px;
    border-top: 1px solid #dce6f3;
    background: #f8fafd;
}
.stock-column-footer .btn {
    min-height: 36px;
    padding-inline: 14px;
    font-family: inherit;
    font-size: .8rem;
    font-weight: 650;
}
.stock-column-footer .btn-primary {
    background: #2457b7;
    border-color: #2457b7;
}
.stock-column-footer .btn-primary:hover {
    background: #1d4796;
    border-color: #1d4796;
}
@media (max-width: 480px) {
    .stock-column-body { grid-template-columns: minmax(0, 1fr); }
}

/* Compact Info Cards */
.entry-info-cards {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 8px;
    margin-bottom: 12px;
}
@media (max-width: 992px) {
    .entry-info-cards { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 576px) {
    .entry-info-cards { grid-template-columns: repeat(2, 1fr); }
}
.entry-info-card {
    background: rgba(255,255,255,0.92);
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 7px 10px;
    display: flex;
    align-items: center;
    gap: 8px;
    transition: all 0.15s ease;
    box-shadow: 0 1px 2px rgba(0,0,0,0.03);
}
.entry-info-card:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(0,0,0,0.05);
    border-color: #cbd5e1;
}
.entry-info-card .card-icon {
    width: 30px;
    height: 30px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
}
.entry-info-card .card-icon.blue   { background: #eff6ff; color: #2563eb; }
.entry-info-card .card-icon.green  { background: #f0fdf4; color: #16a34a; }
.entry-info-card .card-icon.purple { background: #faf5ff; color: #9333ea; }
.entry-info-card .card-icon.amber  { background: #fffbeb; color: #d97706; }
.entry-info-card .card-body { min-width: 0; padding: 0 !important; }
.entry-info-card .card-label {
    font-size: 10px;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    margin-bottom: 0px;
    line-height: 1.15;
}
.entry-info-card .card-value {
    font-size: 12px;
    font-weight: 700;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.2;
}
</style>

<!-- Redesigned UI DOM Skeleton -->
<div class="erp-main-content" id="erpMainContent" style="display: none;">
    <!-- Actions Bar -->
    <div class="erp-header-row d-flex justify-content-end align-items-center mb-2">
        <div class="entry-topbar-actions d-flex gap-2">
            <?php if (inventory_can_module($pdo, 'assets')): ?>
                <button type="button" class="btn btn-column" id="openStockColumnRequest" aria-haspopup="dialog" aria-controls="stockColumnRequestDialog"><i class="fas fa-columns" aria-hidden="true"></i> Add Column</button>
                <button type="button" class="btn btn-entry-fields" id="openStockColumnDelete" aria-haspopup="dialog" aria-controls="stockColumnDeleteDialog"><i class="fas fa-trash-alt" aria-hidden="true"></i> Delete Column</button>
            <?php endif; ?>
            <?php if ($draftColumnsEnabled): ?><a class="btn btn-entry-fields" href="asset_draft_columns.php?view=mine" target="_top">My Drafts</a><?php endif; ?>
            <a href="download_csv.php?category=<?= urlencode($js_category) ?>&short_code=<?= urlencode($js_company_code) ?>" class="btn btn-download" target="_blank"><i class="fa fa-download"></i> Download Template</a>
            <a href="<?= htmlspecialchars($entry_url) ?>" class="btn btn-add"><i class="fa fa-plus"></i> Add New Asset</a>
        </div>
    </div>

    <?php if (inventory_can_module($pdo, 'assets')): ?>
    <p id="stockColumnRequestNotice" class="alert py-2" role="status" hidden></p>
    <dialog id="stockColumnRequestDialog" class="entry-column-dialog stock-column-dialog" aria-labelledby="stockColumnRequestTitle" aria-describedby="stockColumnRequestUnit"
        data-ready="<?= asset_serial_stock_columns_installed($pdo) ? '1' : '0' ?>">
        <form id="stockColumnRequestForm" data-manages-submit>
            <header class="stock-column-header">
                <span class="stock-column-icon" aria-hidden="true"><i class="fas fa-columns"></i></span>
                <div>
                    <h2 id="stockColumnRequestTitle">Add Column</h2>
                    <p id="stockColumnRequestUnit"></p>
                </div>
            </header>
            <input type="hidden" name="csrf" value="<?= $draftEscape($_SESSION['asset_serial_columns_csrf'] ??= bin2hex(random_bytes(32))) ?>">
            <div class="stock-column-body" id="stockColumnRequestFields">
                <label class="stock-column-field stock-column-full">
                    <span>Column Name <span class="stock-column-required" aria-hidden="true">*</span></span>
                    <input class="form-control" name="draft_label" maxlength="100" pattern=".*\S.*" required autofocus>
                </label>
                <label class="stock-column-field">
                    <span>Data Type <span class="stock-column-required" aria-hidden="true">*</span></span>
                    <select class="form-select" name="draft_type" required>
                        <option value="">Select data type</option>
                        <option value="text">Text</option>
                        <option value="number">Number</option>
                        <option value="date">Date</option>
                    </select>
                </label>
                <label class="stock-column-field">
                    <span>Column Placement <span class="stock-column-required" aria-hidden="true">*</span></span>
                    <select class="form-select" name="draft_position" required>
                        <option value="">Select placement</option>
                        <?php foreach (asset_draft_position_options($js_category) as $key=>$label): ?>
                            <option value="<?= $draftEscape($key) ?>"><?= $draftEscape($key === '__last__' ? $label : 'After ' . $label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="stock-column-field stock-column-full">
                    <span>Reason <span class="stock-column-required" aria-hidden="true">*</span></span>
                    <textarea class="form-control" name="draft_reason" rows="2" maxlength="500" required></textarea>
                </label>
                <p id="stockColumnRequestError" class="stock-column-full text-danger mb-0" role="alert" hidden></p>
            </div>
            <p id="stockColumnRequestResult" class="alert alert-success stock-column-result" role="status" hidden></p>
            <footer class="stock-column-footer">
                <button type="button" class="btn btn-outline-secondary" data-close-stock-column>Cancel</button>
                <button type="submit" class="btn btn-primary"><?= is_super_admin() ? 'Approve column for this unit' : 'Send to Super Admin' ?></button>
            </footer>
        </form>
    </dialog>
    <dialog id="stockColumnDeleteDialog" class="entry-column-dialog stock-column-dialog" aria-labelledby="stockColumnDeleteTitle" aria-describedby="stockColumnDeleteUnit"
        data-ready="<?= asset_serial_columns_installed($pdo) ? '1' : '0' ?>">
        <form id="stockColumnDeleteForm" data-manages-submit>
            <header class="stock-column-header">
                <span class="stock-column-icon" aria-hidden="true"><i class="fas fa-trash-alt"></i></span>
                <div><h2 id="stockColumnDeleteTitle">Delete Column</h2><p id="stockColumnDeleteUnit"><?= $draftEscape($js_company_name . ' · ' . $js_category . ' · all available products') ?></p></div>
            </header>
            <input type="hidden" name="csrf" value="<?= $draftEscape($_SESSION['asset_serial_columns_csrf'] ??= bin2hex(random_bytes(32))) ?>">
            <div class="stock-column-body">
                <label class="stock-column-field stock-column-full">
                    <span>Field to remove <span class="stock-column-required" aria-hidden="true">*</span></span>
                    <select class="form-select" name="field" id="stockColumnDeleteField" required disabled><option value="">Loading columns…</option></select>
                </label>
                <label class="stock-column-field stock-column-full">
                    <span>Reason <span class="stock-column-required" aria-hidden="true">*</span></span>
                    <textarea class="form-control" name="draft_reason" rows="2" maxlength="500" required></textarea>
                </label>
                <p id="stockColumnDeleteStatus" class="stock-column-full text-secondary mb-0" role="status">Every field in this product category is listed. Requests are applied only after Super Admin approval.</p>
                <p id="stockColumnDeleteError" class="stock-column-full text-danger mb-0" role="alert" hidden></p>
            </div>
            <p id="stockColumnDeleteResult" class="alert alert-success stock-column-result" role="status" hidden></p>
            <footer class="stock-column-footer">
                <button type="button" class="btn btn-outline-secondary" data-close-stock-delete>Cancel</button>
                <button type="submit" class="btn btn-danger" disabled>Send for approval</button>
            </footer>
        </form>
    </dialog>
    <?php endif; ?>

    <!-- 3. Dynamic Info Cards -->
    <div class="entry-info-cards mb-2">
        <!-- Card 1: Company -->
        <div class="entry-info-card">
            <div class="card-icon blue"><i class="fas fa-building"></i></div>
            <div class="card-body">
                <div class="card-label">Company</div>
                <div class="card-value"><?= htmlspecialchars($js_company_code) ?> (<?= htmlspecialchars($js_company_name) ?>)</div>
            </div>
        </div>
        <!-- Card 2: Category -->
        <div class="entry-info-card">
            <div class="card-icon blue"><i class="fas fa-laptop"></i></div>
            <div class="card-body">
                <div class="card-label">Category</div>
                <div class="card-value text-capitalize"><?= htmlspecialchars($js_category) ?></div>
            </div>
        </div>
        <!-- Card 3: Total Assets -->
        <div class="entry-info-card">
            <div class="card-icon green"><i class="fas fa-chart-bar"></i></div>
            <div class="card-body">
                <div class="card-label">Total <?= htmlspecialchars($plural_category) ?></div>
                <div class="card-value"><?= $total_assets ?> Registered</div>
            </div>
        </div>
        <!-- Card 4: Available -->
        <div class="entry-info-card">
            <div class="card-icon green"><i class="fas fa-check-circle"></i></div>
            <div class="card-body">
                <div class="card-label">Available in New Stock In</div>
                <div class="card-value"><?= $stock_in_available ?> In Stock</div>
            </div>
        </div>
        <!-- Card 5: Last Updated -->
        <div class="entry-info-card">
            <div class="card-icon purple"><i class="fas fa-calendar-alt"></i></div>
            <div class="card-body">
                <div class="card-label">Last Updated</div>
                <div class="card-value"><?= date('Y-M-d h:i A') ?></div>
            </div>
        </div>
    </div>

    <!-- 5. Manual Entry Form Card -->
    <div class="erp-form-card" id="erpManualEntryPanel">
        <div class="erp-form-header">
            <h3>Asset Information</h3>
        </div>
        <div class="erp-form-body" id="erpFormBodyContainer">
            <!-- The native `<form>` will be moved here dynamically -->
        </div>
        <?php if ($entryDraftNotice): ?><p class="alert alert-warning m-3" role="status"><?= $draftEscape($entryDraftNotice) ?></p><?php endif; ?>
        <?php if ($draftColumnsEnabled): ?>
        <template id="erpAssetDraftFields">
          <section class="border rounded p-3 my-3" aria-label="Extra fields for this asset">
            <?php if ($entryDraft): ?>
              <input type="hidden" name="asset_draft_id" value="<?= (int)$entryDraft['id'] ?>">
              <h4 class="h6 fw-bold">Draft #<?= (int)$entryDraft['id'] ?> · Extra fields</h4>
              <div class="row g-3 mb-3">
                <?php foreach ($entryDraftColumns as $draftColumn): ?>
                  <div class="col-12 col-lg-6"<?php if ($draftColumn['status'] === 'approved'): ?> data-draft-after="<?= $draftEscape($entryDraftValues['draft_positions'][$draftColumn['field_key']] ?? '__last__') ?>"<?php endif; ?>>
                    <?php if ($draftColumn['status'] === 'approved'): ?>
                      <label class="form-label" for="assetDraftField<?= (int)$draftColumn['id'] ?>"><?= $draftEscape($draftColumn['label']) ?><?php if ($draftColumn['is_required']): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?></label>
                      <input class="form-control" id="assetDraftField<?= (int)$draftColumn['id'] ?>" name="asset_draft_values[<?= (int)$draftColumn['id'] ?>]"
                        type="<?= $draftEscape($draftColumn['field_type']) ?>" value="<?= $draftEscape($draftColumn['field_value'] ?? '') ?>"
                        <?= $draftColumn['is_required'] ? 'required' : '' ?> <?= $draftColumn['field_type'] === 'number' ? 'step="any"' : 'maxlength="2000"' ?>>
                    <?php else: ?>
                      <span class="fw-semibold"><?= $draftEscape($draftColumn['label']) ?></span>
                      <span class="badge <?= $draftColumn['status'] === 'pending' ? 'text-bg-warning' : 'text-bg-secondary' ?>"><?= $draftColumn['status'] === 'pending' ? 'Waiting for Super Admin' : 'Rejected' ?></span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <details>
              <summary class="fw-semibold">Request an extra field for this asset</summary>
              <div class="row g-2 align-items-end mt-2">
                <label class="col-md-4">Field name<input class="form-control" name="draft_label" maxlength="100"></label>
                <label class="col-md-3">Field type<select class="form-select" name="draft_type"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option></select></label>
                <label class="col-md-5">Column Placement<select class="form-select" name="draft_position">
                  <?php foreach (asset_draft_position_options($js_category) as $key=>$label): ?>
                    <option value="<?= $draftEscape($key) ?>"><?= $draftEscape($key === '__last__' ? $label : 'After ' . $label) ?></option>
                  <?php endforeach; ?>
                </select></label>
                <label class="col-md-3 mb-2"><input class="form-check-input" type="checkbox" name="draft_required" value="1"> Required when assigning</label>
                <label class="col-12">Why is it needed? <span class="text-secondary">(optional)</span><textarea class="form-control" name="draft_reason" maxlength="500" rows="2"></textarea></label>
                <div class="col-12"><button class="btn btn-sm btn-outline-primary" type="button" data-send-draft-request>Send field request</button></div>
              </div>
            </details>
          </section>
        </template>
        <?php endif; ?>
        <template id="erpSystemInfoFields">
            <?php render_asset_system_info_fields($pdo, $js_category, $js_company_code); ?>
        </template>
        <template id="erpAssignmentFields">
            <div class="mb-3"><label for="assignment_type">Assign to</label><select id="assignment_type" name="assignment_type"><option value="employee">Employee</option><option value="department">Department</option></select></div>
            <div class="mb-3"><label for="assigned_department">Assigned Department</label><input type="text" id="assigned_department" name="assigned_department" maxlength="150"></div>
            <div class="mb-3"><label for="assigned_section">Assigned Section (optional)</label><input type="text" id="assigned_section" name="assigned_section" maxlength="150" data-entry-required="0"></div>
        </template>
    </div>
    </div>
</div>

<!-- JavaScript Integration: BOTH ERP REDESIGN & BULK UPLOAD -->
<script>
document.addEventListener("DOMContentLoaded", () => {
    const sectionLabels = <?= json_encode(asset_entry_sections(), JSON_HEX_TAG) ?>;
    const originalForm = document.querySelector('.item-entry-form-container form');
    const originalContainer = document.querySelector('.item-entry-form-container');
    const erpMainContent = document.getElementById('erpMainContent');
    const erpFormBodyContainer = document.getElementById('erpFormBodyContainer');
    
    if (!originalForm || !originalContainer) {
        return;
    }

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
        general: [
            'company_code', 'unique_code', 'unique_code_input', 'prd_serial_number', 'item_name', 'serial_no', 'purbani_serial_number'
        ],
        specification: [
            'brand_model', 'specification', 'used_for', 'motherboard', 'processor', 'ram', 'nv', 'ssd', 'hdd', 'display_size', 'type', 'color_bw', 'toner_cartiage', 'mode', 'quantity', 'graphics_card', 'port_count'
        ],
        assignment: [
            'assignment_type', 'assigned_department', 'assigned_section'
        ],
        employee: [
            'existing_user', 'existing_user_id', 'existing_user_designation', 'existing_section', 'existing_dept', 'existing_company', 'user_designation', 'user_dept', 'user_id', 'existing_user_name'
        ],
        purchase: [
            'purchased_for_user', 'purchased_for_user_id', 'purchased_for_user_designation', 'purchased_for_user_section', 'purchased_for_dept', 'purchased_for_user_company', 'purchase_date', 'purchase_from_vendor', 'purchase_from', 'purchase_for', 'assign_date'
        ],
        warranty: [
            'replacement_warranty', 'service_warranty', 'warranty_period'
        ],
        system_info: [],
        custom: [],
        additional: [
            'present_condition', 'installed_location', 'servicing_date', 'comments'
        ]
    };

    const formElement = erpFormBodyContainer.querySelector('form');
    for (const field of document.getElementById('erpAssignmentFields').content.children) {
        if (!formElement.elements.namedItem(field.querySelector('[name]').name)) formElement.appendChild(field.cloneNode(true));
    }
    const ledgerFields = new Map(Object.entries(<?= json_encode(asset_ledger_fields($table_name), JSON_HEX_TAG | JSON_HEX_APOS) ?>));
    formElement.appendChild(document.getElementById('erpSystemInfoFields').content.cloneNode(true));
    const officeControl = formElement.elements.namedItem('company_code');
    const rootAdmin = formElement.elements.namedItem('system_info[root_admin_password]');
    if (officeControl && rootAdmin) {
        let suggested = rootAdmin.value;
        officeControl.addEventListener('change', () => {
            const office = officeControl.value.toLowerCase();
            const device = rootAdmin.dataset.deviceCode;
            const next = device && /^[a-z0-9]+$/.test(office) ? `pg${office}${device}admin` : '';
            if (rootAdmin.value === suggested) rootAdmin.value = next;
            suggested = next;
        });
    }
    const formControls = [];
    const inputsToReorganize = formElement.querySelectorAll('input, select, textarea');
    
    inputsToReorganize.forEach(input => {
        if (input.type === 'hidden' || input.type === 'submit') return;
        if (!input.name) return; // skip label-only inputs (e.g. disabled custom field labels)
        input.removeAttribute('placeholder');
        
        const name = input.name;
        let parentDiv = input.closest('.mb-3') || input.parentNode;

        // Group unique_code_input inside the unique_code field group
        if (name === 'unique_code_input') {
            const uniqueCodeCtrl = formControls.find(c => c.name === 'unique_code');
            if (uniqueCodeCtrl) {
                const hasDNone = input.classList.contains('d-none');
                input.className = 'erp-input' + (hasDNone ? ' d-none' : '');
                const customCodeLabel = document.createElement('label');
                customCodeLabel.htmlFor = input.id;
                customCodeLabel.className = 'erp-required-label';
                customCodeLabel.textContent = 'Custom Unique Code';
                uniqueCodeCtrl.element.append(customCodeLabel, input);
                parentDiv.style.display = 'none';
                return;
            }
        }

        const label = parentDiv.querySelector('label') || document.createElement('label');
        if (!label.textContent.trim()) {
            const labelBox = parentDiv.querySelector('input[disabled]');
            label.textContent = labelBox?.value || name.replace(/_/g, ' ');
        }

        const fieldGroup = document.createElement('div');
        fieldGroup.className = 'erp-field-group';
        if (input.tagName === 'TEXTAREA' || input.name === 'comments') {
            fieldGroup.classList.add('erp-field-full');
        }
        
        label.htmlFor = input.id;
        const fieldKey = input.dataset.entrySection === 'system_info' ? input.id.slice('system_info_'.length) : name;
        label.textContent = ledgerFields.get(fieldKey) || label.textContent.replace(/\*|\(Optional\)/gi, '').trim();
        label.classList.add('erp-required-label');
        fieldGroup.appendChild(label);

        const hasDNone = input.classList.contains('d-none');
        const inputClass = input.tagName === 'SELECT' ? 'erp-select' : (input.tagName === 'TEXTAREA' ? 'erp-textarea' : 'erp-input');
        input.className = inputClass + (hasDNone ? ' d-none' : '');
        
        // Custom input event for unique code behavior
        if (name === 'company_code') {
            input.addEventListener('change', () => {
                if (typeof window.updateUniqueCode === 'function') window.updateUniqueCode();
            });
        }

        fieldGroup.appendChild(input);
        if (name === 'servicing_date' && input.type === 'date') {
            input.type = 'text';
            input.placeholder = 'YYYY-MM-DD';
            input.maxLength = 10;
            const picker = document.createElement('input');
            picker.type = 'date';
            picker.setAttribute('aria-label', 'Choose servicing date');
            picker.className = 'service-picker';
            fieldGroup.classList.add('service-date');
            fieldGroup.appendChild(picker);
            function validateDate() {
                picker.value = input.value;
                input.setCustomValidity(input.value && (picker.value !== input.value || input.value.length !== 10)
                    ? 'Enter a valid date in YYYY-MM-DD format.' : '');
            }
            input.addEventListener('input', validateDate);
            input.addEventListener('change', validateDate);
            formElement.addEventListener('reset', () => setTimeout(validateDate, 0));
            picker.addEventListener('change', () => {
                input.value = picker.value;
                input.dispatchEvent(new Event('input', {bubbles:true}));
                input.dispatchEvent(new Event('change', {bubbles:true}));
            });
            validateDate();
        }
        const explicitSection = input.dataset.entrySection || '';
        if (explicitSection === 'system_info' && input.type === 'password') {
            const fieldLabel = label.textContent;
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'erp-password-toggle';
            toggle.setAttribute('aria-controls', input.id);

            function setPasswordVisible(visible) {
                input.type = visible ? 'text' : 'password';
                const action = visible ? 'Hide' : 'Show';
                toggle.textContent = action;
                toggle.setAttribute('aria-label', `${action} ${fieldLabel}`);
            }

            setPasswordVisible(false);
            toggle.addEventListener('click', () => setPasswordVisible(input.type === 'password'));
            formElement.addEventListener('reset', () => setPasswordVisible(false));
            fieldGroup.classList.add('erp-password-field');
            fieldGroup.appendChild(toggle);
        }
        const inferredSection = Object.keys(grouping).find(section => grouping[section].includes(name));
        formControls.push({
            name,
            fieldKey,
            label: label.textContent.replace(/\*|\(Optional\)/gi, '').trim(),
            positionKey: explicitSection === 'system_info' ? input.id : name,
            section: explicitSection || inferredSection || 'custom',
            explicitSection,
            element: fieldGroup,
            after: input.dataset.ccAfter || ''
        });
        parentDiv.style.display = 'none';
    });

    const generatedFields = <?= json_encode(asset_ledger_generated_fields(), JSON_HEX_TAG) ?>;
    const generatedLabels = {serial_no: 'Serial No.', purbani_serial_number: 'Purbani Serial Number', item_name: 'Item Name'};
    for (const [key, value] of Object.entries(generatedFields)) {
        if (formControls.some(control => control.fieldKey === key)) continue;
        const element = document.createElement('div');
        element.className = 'erp-field-group';
        const label = document.createElement('label');
        const output = document.createElement('output');
        output.id = 'ledger_generated_' + key;
        label.htmlFor = output.id;
        label.textContent = ledgerFields.get(key) || generatedLabels[key];
        output.className = 'erp-input text-muted';
        output.dataset.stockDisplay = key;
        output.defaultValue = value;
        element.append(label, output);
        formControls.push({name: key, fieldKey: key, positionKey: key, label: label.textContent,
            section: 'general', element, displayOnly: true});
    }

    const formGridWrapper = document.createElement('div');
    formGridWrapper.className = 'erp-form-wrapper-sections';

    // Position Stock In Autofill Card at the top of the form
    const stockInCard = formElement.querySelector('#stock_in_item_selector') ? formElement.querySelector('#stock_in_item_selector').closest('.col-12, .card, .stock-in-autofill-container') : null;
    if (stockInCard) {
        stockInCard.classList.remove('col-12', 'mb-3');
        stockInCard.classList.add('mb-2');
        formGridWrapper.appendChild(stockInCard);
    }

    const sectionIcons = {
        general: 'fa-sliders-h',
        specification: 'fa-laptop',
        assignment: 'fa-tasks',
        employee: 'fa-user-tie',
        purchase: 'fa-shopping-cart',
        warranty: 'fa-shield-alt',
        system_info: 'fa-desktop',
        custom: 'fa-list-alt',
        additional: 'fa-info-circle'
    };
    const sectionGrids = new Map();
    const sectionRuns = [];
    let systemInfoToggle = null;
    let systemInfoValue = null;
    if (ledgerFields.size) {
        const ranks = new Map([...ledgerFields.keys()].map((key, index) => [key, index]));
        if (ranks.has('existing_user')) {
            ranks.set('assignment_type', ranks.get('existing_user') - 0.2);
            ranks.set('assigned_department', ranks.get('existing_user') - 0.1);
        }
        const ordered = formControls.filter(control => ranks.has(control.fieldKey))
            .sort((a, b) => ranks.get(a.fieldKey) - ranks.get(b.fieldKey));
        for (const control of ordered) {
            if (sectionRuns.at(-1)?.key !== control.section) sectionRuns.push({key: control.section, controls: []});
            sectionRuns.at(-1).controls.push(control);
        }
        for (const key of Object.keys(grouping)) {
            const extras = formControls.filter(control => control.section === key && !ranks.has(control.fieldKey));
            if (!extras.length) continue;
            const run = key === 'system_info' ? sectionRuns.find(section => section.key === key) : null;
            if (run) run.controls.push(...extras);
            else sectionRuns.push({key, controls: extras});
        }
    } else {
        for (const key of Object.keys(grouping)) {
            const controls = formControls.filter(control => control.section === key);
            if (controls.length) sectionRuns.push({key, controls});
        }
    }
    sectionRuns.forEach(({key: sectionKey, controls: matchingControls}) => {

        const section = document.createElement('div');
        section.className = 'erp-form-section';
        section.dataset.section = sectionKey;
        
        const title = document.createElement('h4');
        title.className = 'erp-section-title';
        
        title.innerHTML = `<i class="fas ${sectionIcons[sectionKey]}" aria-hidden="true"></i> ${sectionLabels[sectionKey]}`;
        section.appendChild(title);
        if (sectionKey === 'system_info' && !systemInfoToggle) {
            const switchLabel = document.createElement('label');
            switchLabel.className = 'form-check form-switch erp-system-info-switch';
            switchLabel.textContent = 'Applicable';
            systemInfoToggle = document.createElement('input');
            systemInfoToggle.type = 'checkbox';
            systemInfoToggle.className = 'form-check-input';
            systemInfoToggle.defaultChecked = true;
            systemInfoToggle.setAttribute('role', 'switch');
            systemInfoToggle.setAttribute('aria-label', 'System Info applicable');
            switchLabel.prepend(systemInfoToggle);
            title.appendChild(switchLabel);
            systemInfoValue = document.createElement('input');
            systemInfoValue.type = 'hidden';
            systemInfoValue.name = 'system_info_enabled';
            systemInfoValue.defaultValue = '1';
            formElement.appendChild(systemInfoValue);
        }

        const divider = document.createElement('div');
        divider.className = 'erp-section-divider';
        section.appendChild(divider);

        const grid = document.createElement('div');
        grid.className = 'erp-input-grid';
        
        matchingControls.forEach(ctrl => grid.appendChild(ctrl.element));
        if (!sectionGrids.has(sectionKey)) sectionGrids.set(sectionKey, grid);
        section.appendChild(grid);
        formGridWrapper.appendChild(section);
    });

    formControls.forEach(ctrl => {
        if (!ctrl.after) return;
        if (ctrl.after === '__first__') {
            const grid = ctrl.explicitSection
                ? sectionGrids.get(ctrl.explicitSection)
                : sectionGrids.values().next().value;
            grid?.prepend(ctrl.element);
            return;
        }
        const target = formControls.find(candidate => candidate.positionKey === ctrl.after && candidate !== ctrl);
        const targetSection = target?.element.closest('.erp-form-section')?.dataset.section;
        if (targetSection && (ctrl.explicitSection ? targetSection === ctrl.explicitSection : targetSection !== 'system_info')) {
            target.element.after(ctrl.element);
        }
    });
    sectionGrids.forEach(grid => {
        if (!grid.children.length) grid.parentElement.remove();
    });

    formElement.insertBefore(formGridWrapper, formElement.firstChild);

    // Hide original empty grid wrapper
    const oldGrid = formElement.querySelector('.entry-form-grid');
    if (oldGrid) {
        oldGrid.style.display = 'none';
    }

    const stickyFooter = document.createElement('div');
    stickyFooter.className = 'erp-sticky-footer';
    
    const resetBtn = document.createElement('button');
    resetBtn.type = 'button';
    resetBtn.className = 'erp-btn';
    resetBtn.innerHTML = '<i class="fas fa-redo"></i> Reset';
    resetBtn.addEventListener('click', () => {
        formElement.reset();
        if (typeof window.updateUniqueCode === 'function') window.updateUniqueCode();
    });

    // Check if dynamic unique code is editable (handled inside grouping logic)

    const submitBtn = document.createElement('button');
    submitBtn.type = 'submit';
    submitBtn.className = 'erp-btn erp-btn-primary';
    submitBtn.textContent = 'Send for approval';

    const footerStatus = document.createElement('span');
    footerStatus.className = 'erp-footer-status';

    stickyFooter.appendChild(footerStatus);
    stickyFooter.appendChild(resetBtn);
    stickyFooter.appendChild(submitBtn);
    const draftFields = document.getElementById('erpAssetDraftFields');
    if (draftFields) {
        formElement.appendChild(draftFields.content.cloneNode(true));
        const anchors = new Map(formControls.map(control => [control.fieldKey, control.element]));
        formElement.querySelectorAll('[data-draft-after]').forEach(field => {
            const key = field.dataset.draftAfter;
            const anchor = anchors.get(key);
            if (!anchor) return;
            field.className = 'erp-field-group';
            anchor.after(field);
            anchors.set(key, field);
        });
    }
    formElement.appendChild(stickyFooter);
    const columnButton = document.getElementById('openStockColumnRequest');
    const columnDialog = document.getElementById('stockColumnRequestDialog');
    if (columnButton && columnDialog) {
        const requestForm = document.getElementById('stockColumnRequestForm');
        const notice = document.getElementById('stockColumnRequestNotice');
        const error = document.getElementById('stockColumnRequestError');
        const fields = document.getElementById('stockColumnRequestFields');
        const result = document.getElementById('stockColumnRequestResult');
        const close = columnDialog.querySelector('[data-close-stock-column]');
        const send = requestForm.querySelector('button[type="submit"]');
        const stockSelector = formElement.querySelector('#stock_in_item_selector');
        let endpoint;
        function showNotice(message, type) {
            notice.textContent = message;
            notice.className = `alert alert-${type} py-2`;
            notice.hidden = false;
            notice.scrollIntoView({block:'nearest'});
        }
        columnButton.addEventListener('click', () => {
            notice.hidden = true;
            if (columnDialog.dataset.ready !== '1') {
                showNotice('The Stock In column request schema update is required.', 'warning');
                return;
            }
            const stock = formElement.elements.namedItem('stock_in_id')?.value || '';
            if (!stock) {
                showNotice('Select a unit from Available Stock first.', 'warning');
                return;
            }
            const company = formElement.elements.namedItem('company_code')?.value || <?= json_encode($js_company_code, JSON_HEX_TAG) ?>;
            const category = <?= json_encode($js_category, JSON_HEX_TAG) ?>;
            endpoint = 'asset_serial_columns.php?' + new URLSearchParams({stock, company, category, inline:'1', mode:'add'});
            requestForm.reset();
            fields.hidden = false;
            send.hidden = false;
            close.textContent = 'Cancel';
            result.hidden = true;
            result.textContent = '';
            error.hidden = true;
            document.getElementById('stockColumnRequestUnit').textContent = stockSelector?.selectedOptions[0]?.textContent || formElement.elements.namedItem('stock_in_ref_serial')?.value || '';
            columnDialog.showModal();
        });
        close.addEventListener('click', () => columnDialog.close());
        columnDialog.addEventListener('cancel', event => {
            if (send.disabled) event.preventDefault();
        });
        requestForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (send.disabled || send.hidden) return;
            const reason = requestForm.elements.namedItem('draft_reason');
            if (!reason.value.trim()) {
                reason.value = '';
                reason.reportValidity();
                return;
            }
            send.disabled = true;
            close.disabled = true;
            const sendLabel = send.textContent;
            send.textContent = 'Sending…';
            error.hidden = true;
            try {
                const response = await fetch(endpoint, {method:'POST', body:new FormData(requestForm), credentials:'same-origin'});
                const data = await response.json().catch(() => null);
                if (!response.ok || data?.success !== true) {
                    throw new Error(data?.message || (response.status === 401 || response.redirected
                        ? 'Sign in again and reopen Add Asset.'
                        : 'The server could not confirm the request. Refresh Add Asset before trying again.'));
                }
                if (Array.isArray(data.fields)) formElement.dispatchEvent(new CustomEvent('stock-asset-columns', {detail:data.fields}));
                result.hidden = false;
                result.textContent = data.message;
                fields.hidden = true;
                send.hidden = true;
                close.textContent = 'Done';
                close.disabled = false;
                close.focus();
            } catch (failure) {
                error.textContent = failure instanceof TypeError
                    ? 'The server could not be reached. Check your connection and try again.'
                    : failure.message;
                error.hidden = false;
            } finally {
                send.textContent = sendLabel;
                send.disabled = false;
                close.disabled = false;
            }
        });
    }
    const deleteButton = document.getElementById('openStockColumnDelete');
    const deleteDialog = document.getElementById('stockColumnDeleteDialog');
    if (deleteButton && deleteDialog) {
        const deleteForm = document.getElementById('stockColumnDeleteForm');
        const select = document.getElementById('stockColumnDeleteField');
        const status = document.getElementById('stockColumnDeleteStatus');
        const error = document.getElementById('stockColumnDeleteError');
        const result = document.getElementById('stockColumnDeleteResult');
        const notice = document.getElementById('stockColumnRequestNotice');
        const showNotice = (message, type) => {
            notice.textContent = message;
            notice.className = `alert alert-${type} py-2`;
            notice.hidden = false;
            notice.scrollIntoView({block:'nearest'});
        };
        const close = deleteDialog.querySelector('[data-close-stock-delete]');
        const submit = deleteForm.querySelector('button[type="submit"]');
        deleteButton.addEventListener('click', async () => {
            notice.hidden = true;
            if (deleteDialog.dataset.ready !== '1') {
                showNotice('Asset column request setup is required.', 'warning');
                return;
            }
            const stock = formElement.elements.namedItem('stock_in_id')?.value || '';
            const company = formElement.elements.namedItem('company_code')?.value || <?= json_encode($js_company_code, JSON_HEX_TAG) ?>;
            const category = <?= json_encode($js_category, JSON_HEX_TAG) ?>;
            const endpoint = 'asset_serial_columns.php?' + new URLSearchParams({stock, company, category, inline:'1', mode:'delete'});
            deleteForm.reset();
            deleteForm.querySelector('.stock-column-body').hidden = false;
            submit.hidden = false;
            close.textContent = 'Cancel';
            select.replaceChildren(new Option('Loading columns…', ''));
            select.disabled = submit.disabled = true;
            status.textContent = 'Loading active columns across available products…';
            error.hidden = result.hidden = true;
            deleteDialog.showModal();
            try {
                const response = await fetch(endpoint, {credentials:'same-origin', cache:'no-store'});
                const data = await response.json().catch(() => null);
                if (!response.ok || data?.success !== true) throw new Error(data?.message || 'Could not load active columns.');
                select.replaceChildren(new Option('Select a column', ''));
                for (const field of data.fields || []) {
                    const option = new Option(`${field.label}${field.hidden ? ' · Already removed' : ''}`, field.key);
                    option.disabled = Boolean(field.hidden);
                    select.add(option);
                }
                select.disabled = false;
                submit.disabled = !(data.fields || []).some(field => !field.hidden);
                status.textContent = data.fields?.length
                    ? `${data.fields.length} fields found in this product category. Approved removal hides the field from Add Asset; saved asset data is retained.`
                    : 'No fields were found for this product category.';
            } catch (failure) {
                status.textContent = '';
                error.textContent = failure.message || 'Could not load the active columns.';
                error.hidden = false;
            }
        });
        select.addEventListener('change', () => { submit.disabled = !select.value; });
        close.addEventListener('click', () => deleteDialog.close());
        deleteForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (submit.disabled || !select.value) return;
            const stock = formElement.elements.namedItem('stock_in_id')?.value || '';
            const company = formElement.elements.namedItem('company_code')?.value || <?= json_encode($js_company_code, JSON_HEX_TAG) ?>;
            const category = <?= json_encode($js_category, JSON_HEX_TAG) ?>;
            const endpoint = 'asset_serial_columns.php?' + new URLSearchParams({stock, company, category, inline:'1', mode:'delete'});
            const selected = select.selectedOptions[0];
            const fieldKey = selected?.value;
            if (!fieldKey) return;
            submit.disabled = close.disabled = true;
            const label = submit.textContent;
            submit.textContent = 'Sending…';
            error.hidden = true;
            try {
                const payload = new FormData(deleteForm);
                payload.set('field', fieldKey);
                payload.set('target_type', 'category');
                const response = await fetch(endpoint, {method:'POST', body:payload, credentials:'same-origin'});
                const data = await response.json().catch(() => null);
                if (!response.ok || data?.success !== true) throw new Error(data?.message || 'The delete request could not be confirmed.');
                if (Array.isArray(data.fields)) formElement.dispatchEvent(new CustomEvent('stock-asset-columns', {detail:data.fields}));
                if (data.hidden_field_key) formElement.dispatchEvent(new CustomEvent('asset-category-field-hidden', {detail:{key:data.hidden_field_key}}));
                result.textContent = data.message;
                result.hidden = false;
                deleteForm.querySelector('.stock-column-body').hidden = true;
                submit.hidden = true;
                close.textContent = 'Done';
                close.disabled = false;
                close.focus();
            } catch (failure) {
                error.textContent = failure instanceof TypeError ? 'The server could not be reached. Check your connection and try again.' : failure.message;
                error.hidden = false;
            } finally {
                submit.textContent = label;
                if (result.hidden) {
                    submit.disabled = !select.value;
                    close.disabled = false;
                }
            }
        });
    }
    formElement.addEventListener('stock-asset-columns', event => {
        const previousValues = new Map([...formElement.querySelectorAll('[name^="stock_asset_column_values["]')].map(input => [input.name, input.value]));
        const activeNames = new Set(event.detail.map(field => `stock_asset_column_values[${field.id}]`));
        formElement.querySelectorAll('[data-stock-asset-column]').forEach(field => field.remove());
        formElement.querySelectorAll('[data-retired-stock-column-value]').forEach(field => field.remove());
        for (const [name, value] of previousValues) {
            if (activeNames.has(name)) continue;
            const preserved = document.createElement('input');
            preserved.type = 'hidden';
            preserved.name = name;
            preserved.value = value;
            preserved.dataset.retiredStockColumnValue = '';
            formElement.appendChild(preserved);
        }
        const anchors = new Map(formControls.map(control => [control.fieldKey, control.element]));
        const trailing = document.createElement('div');
        trailing.className = 'erp-input-grid mx-3 mb-3';
        trailing.dataset.stockAssetColumn = '';
        for (const field of event.detail) {
            const row = document.createElement('div');
            row.className = 'erp-field-group';
            row.dataset.stockAssetColumn = '';
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.id = `stockAssetColumn${field.id}`;
            input.name = `stock_asset_column_values[${field.id}]`;
            input.value = previousValues.get(input.name) || '';
            input.type = field.field_type;
            input.className = 'erp-input';
            if (field.field_type === 'number') input.step = 'any';
            if (field.field_type === 'text') input.maxLength = 2000;
            label.htmlFor = input.id;
            label.textContent = field.label;
            row.append(label, input);
            const anchor = anchors.get(field.position_after);
            if (anchor) {
                anchor.after(row);
                anchors.set(field.position_after, row);
            } else {
                trailing.append(row);
            }
        }
        if (trailing.childElementCount) stickyFooter.before(trailing);
    });
    if (draftFields) {
        const sendDraft = document.createElement('button');
        sendDraft.type = 'submit';
        sendDraft.name = 'asset_draft_action';
        sendDraft.value = 'request_column';
        sendDraft.formNoValidate = true;
        sendDraft.hidden = true;
        formElement.appendChild(sendDraft);
        formElement.querySelector('[data-send-draft-request]').addEventListener('click', () => formElement.requestSubmit(sendDraft));
    }

    // ----------------------------------------------------
    // 5. Fill status: highlight filled / empty / required-missing fields
    // ----------------------------------------------------
    const progress = document.createElement('div');
    progress.className = 'erp-progress';
    progress.innerHTML =
        '<strong class="erp-progress-text"></strong>' +
        '<div class="erp-progress-bar"><span></span></div>' +
        '<div class="erp-progress-legend">' +
            '<span><i class="dot" style="background:#dcfce7;border:1px solid #4ade80"></i>Filled</span>' +
            '<span><i class="dot" style="background:#f8fafc;border:1px solid #94a3b8"></i>Empty</span>' +
        '</div>';
    const firstSection = formGridWrapper.querySelector('.erp-form-section');
    formGridWrapper.insertBefore(progress, firstSection);

    const statusGroups = Array.from(formGridWrapper.querySelectorAll('.erp-field-group'));
    statusGroups.forEach(group => {
        group.querySelectorAll('label').forEach(label => {
            label.insertAdjacentHTML('beforeend',
                '<span class="erp-field-status ok"><i class="fas fa-check-circle"></i></span>');
        });
    });

    const sectionCounters = Array.from(formGridWrapper.querySelectorAll('.erp-form-section')).map(section => {
        const badge = document.createElement('span');
        badge.className = 'erp-section-count';
        const title = section.querySelector('.erp-section-title');
        if (title) title.appendChild(badge);
        return { section, badge };
    });

    function groupIsFilled(controls) {
        return controls.every(el => {
            if (el.type === 'checkbox' || el.type === 'radio') return el.checked;
            const v = (el.value || '').trim();
            return v !== '' && !(el.id === 'unique_code' && v === 'Other');
        });
    }

    const hiddenFields = new Set(<?= json_encode(array_keys(asset_entry_hidden_columns($pdo, $table_name, $js_company_code)), JSON_HEX_TAG) ?>);
    const assignmentFields = new Map(Object.entries(<?= json_encode(asset_entry_assignment_fields($table_name), JSON_HEX_TAG) ?>));
    const assignmentType = formElement.elements.namedItem('assignment_type');
    const condition = formElement.elements.namedItem('present_condition');
    const draftValues = <?= json_encode((object)$entryDraftValues, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    for (const [name, value] of Object.entries(draftValues)) {
        if (name === 'system_info_enabled' && systemInfoToggle) {
            systemInfoToggle.checked = value !== '0';
            continue;
        }
        if (name === 'system_info' || name === 'asset_draft_values') {
            for (const [key, detail] of Object.entries(value)) {
                const input = formElement.elements.namedItem(`${name}[${key}]`);
                if (input instanceof HTMLInputElement && typeof detail === 'string') input.value = detail;
            }
            continue;
        }
        const input = formElement.elements.namedItem(name);
        if (input instanceof HTMLElement && typeof value === 'string' && input.type !== 'file') input.value = value;
    }
    const nonAssignmentConditions = new Set(['stock in hand', 'out of order']);
    const conditionExemptFields = new Set(<?= json_encode(asset_entry_condition_exempt_fields(), JSON_HEX_TAG) ?>);
    const requiredControls = new Set();

    function updateRequiredFields() {
        requiredControls.clear();
        const isDisposition = nonAssignmentConditions.has(condition?.value.trim().toLowerCase());
        submitBtn.textContent = isDisposition ? 'Save item' : 'Send for approval';
        if (systemInfoValue) systemInfoValue.value = systemInfoToggle.checked ? '1' : '0';
        formControls.forEach(field => {
            const hiddenByOffice = hiddenFields.has(field.positionKey);
            if (field.displayOnly) {
                field.element.hidden = hiddenByOffice;
                return;
            }
            const controls = Array.from(field.element.querySelectorAll('input, select, textarea'));
            let active = false;
            controls.forEach(control => {
                const assignment = assignmentFields.get(control.name);
                if (field.section === 'system_info') {
                    control.disabled = hiddenByOffice || !systemInfoToggle.checked;
                } else if (assignment) {
                    control.disabled = assignmentType?.value !== assignment;
                }
                const applicable = !hiddenByOffice && Boolean(control.name)
                    && !control.disabled && !control.classList.contains('d-none');
                const required = applicable && control.dataset.entryRequired !== '0'
                    && !(assignmentType?.value === 'department' && /^(?:purchase_for$|purchased_for_user|purchased_for_dept$)/.test(control.name))
                    && !(isDisposition && conditionExemptFields.has(control.name));
                control.required = required;
                active ||= applicable;
                if (required) {
                    control.setAttribute('aria-required', 'true');
                    requiredControls.add(control);
                } else {
                    control.removeAttribute('aria-required');
                }
            });
            field.element.hidden = !active;
        });
    }
    let lastSignature = '';
    function refreshFillStatus() {
        updateRequiredFields();
        const states = statusGroups.map(group => {
            if (group.hidden) return null;
            const controls = Array.from(group.querySelectorAll('input, select, textarea'))
                .filter(control => control.name && !control.disabled && !control.classList.contains('d-none'));
            if (!controls.length) return null;
            const required = controls.filter(control => control.required);
            return {
                filled: groupIsFilled(required.length ? required : controls),
                required: required.length > 0
            };
        });
        const signature = JSON.stringify(states);
        if (signature === lastSignature) return;
        lastSignature = signature;

        let visible = 0, filled = 0, missing = 0;
        statusGroups.forEach((g, i) => {
            const state = states[i];
            if (!state) return;
            visible++;
            g.classList.toggle('is-filled', state.filled);
            g.classList.toggle('is-empty', !state.filled);
            g.classList.toggle('is-required', state.required);
            if (state.filled) filled++;
            if (state.required && !state.filled) missing++;
        });

        sectionCounters.forEach(({ section, badge }) => {
            const groups = statusGroups.filter((g, index) => states[index] && section.contains(g));
            section.hidden = groups.length === 0 && !section.querySelector('output, .erp-system-info-switch');
            badge.hidden = groups.length === 0 && section.dataset.section === 'system_info';
            const done = groups.filter(g => g.classList.contains('is-filled')).length;
            const missingReq = groups.some(g => g.classList.contains('is-required') && g.classList.contains('is-empty'));
            badge.textContent = done + '/' + groups.length + ' filled';
            badge.classList.toggle('complete', groups.length > 0 && done === groups.length);
            badge.classList.toggle('missing', missingReq);
        });

        progress.querySelector('.erp-progress-text').textContent =
            filled + ' of ' + visible + ' fields filled';
        progress.querySelector('.erp-progress-bar > span').style.width =
            (visible ? Math.round(filled * 100 / visible) : 0) + '%';
        footerStatus.className = 'erp-footer-status ' + (missing ? 'missing' : 'ok');
        footerStatus.innerHTML = missing
            ? '<i class="fas fa-exclamation-triangle"></i> ' + missing + ' field' + (missing > 1 ? 's' : '') + ' left to fill'
            : '<i class="fas fa-check-circle"></i> Required fields complete';
        if (!missing) formGridWrapper.classList.remove('erp-show-errors');
    }

    formElement.addEventListener('asset-category-field-hidden', event => {
        const key = String(event.detail?.key || '');
        if (!key) return;
        hiddenFields.add(key);
        formControls.forEach(field => {
            if (field.positionKey === key || field.fieldKey === key) field.element.hidden = true;
        });
        refreshFillStatus();
    });

    formElement.addEventListener('input', refreshFillStatus);
    formElement.addEventListener('change', refreshFillStatus);
    formElement.addEventListener('submit', event => {
        if (event.submitter?.name === 'asset_draft_action') return;
        refreshFillStatus();
        const missing = [...requiredControls].find(control => !groupIsFilled([control]));
        if (!missing) return;
        event.preventDefault();
        formGridWrapper.classList.add('erp-show-errors');
        const label = missing.labels?.[0]?.firstChild?.textContent.trim();
        footerStatus.textContent = label ? 'Complete ' + label + ' before saving.' : 'Complete all fields before saving.';
        missing.focus();
    });
    formElement.addEventListener('reset', () => {
        formGridWrapper.classList.remove('erp-show-errors');
        setTimeout(() => { lastSignature = ''; refreshFillStatus(); }, 0);
    });
    // On a failed Save, mark missing required fields red
    formElement.addEventListener('invalid', () => {
        formGridWrapper.classList.add('erp-show-errors');
        refreshFillStatus();
    }, true);
    // Stock In / employee autofill set values from script without input events
    setInterval(refreshFillStatus, 700);
    refreshFillStatus();

});
</script>
