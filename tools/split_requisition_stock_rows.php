<?php
/**
 * tools/split_requisition_stock_rows.php
 * =========================================================================
 * Sub-step 2.6 — Old-data migration script.
 *
 * PURPOSE: Split legacy stock_in rows where requisition_id IS NOT NULL
 *          AND quantity > 1 into individual 1-unit rows.
 *
 * SAFE DEFAULT: Dry-run mode. No database changes are made unless
 *               you pass ?confirm=yes (browser) or --confirm (CLI).
 *
 * USAGE (browser): /tools/split_requisition_stock_rows.php
 *                  /tools/split_requisition_stock_rows.php?confirm=yes
 *
 * USAGE (CLI):     php tools/split_requisition_stock_rows.php
 *                  php tools/split_requisition_stock_rows.php --confirm
 *
 * ACCESS: Super-admin only.
 *
 * !!! IMPORTANT — TAKE A DATABASE BACKUP BEFORE RUNNING WITH confirm=yes !!!
 *     Example: mysqldump -u root -p inventory_db > inventory_backup_YYYYMMDD.sql
 * =========================================================================
 */

// ── Bootstrap ──────────────────────────────────────────────────────────────
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../requisition_receiving_helper.php';

$is_cli = (php_sapi_name() === 'cli');

// ── Auth: super-admin only ─────────────────────────────────────────────────
if (!$is_cli) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['user_id']) && !isset($_SESSION['username'])) {
        http_response_code(403);
        die('Access Denied: Please log in first.');
    }
    if (!function_exists('is_super_admin') || !is_super_admin()) {
        http_response_code(403);
        die('Access Denied: Super-admin account required to run this migration tool.');
    }
}

// ── Confirm flag ───────────────────────────────────────────────────────────
$confirm = false;
if ($is_cli) {
    $confirm = in_array('--confirm', $argv ?? []);
} else {
    $confirm = (isset($_GET['confirm']) && strtolower(trim($_GET['confirm'])) === 'yes');
}
$is_dry_run = !$confirm;

// ── Output helpers ─────────────────────────────────────────────────────────
if (!$is_cli) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Split Requisition Stock Rows</title>';
    echo '<style>
        body{font-family:monospace;background:#0f172a;color:#e2e8f0;padding:25px;line-height:1.7;font-size:14px;}
        h1{color:#38bdf8;border-bottom:1px solid #334155;padding-bottom:8px;}
        .warn{color:#f59e0b;font-weight:bold;}
        .success{color:#10b981;font-weight:bold;}
        .info{color:#38bdf8;}
        .err{color:#ef4444;font-weight:bold;}
        .dim{color:#64748b;}
        pre{background:#1e293b;padding:15px;border-radius:6px;overflow-x:auto;margin:6px 0;}
        .btn{display:inline-block;padding:10px 20px;background:#3b82f6;color:#fff;text-decoration:none;
             border-radius:6px;font-weight:bold;margin-top:15px;cursor:pointer;}
        .btn-danger{background:#dc2626;}
        .section{border:1px solid #334155;border-radius:8px;padding:14px;margin:14px 0;background:#111827;}
        table{border-collapse:collapse;width:100%;margin:8px 0;}
        th,td{padding:5px 10px;border:1px solid #334155;text-align:left;font-size:13px;}
        th{background:#1e293b;color:#94a3b8;}
    </style></head><body>';
    echo '<h1>🔧 Split Requisition Stock Rows — Migration Tool</h1>';
}

function emit(string $msg, string $type = ''): void {
    global $is_cli;
    if ($is_cli) {
        echo $msg . PHP_EOL;
    } else {
        $cls = $type ? " class=\"{$type}\"" : '';
        echo "<div{$cls}>" . htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</div>\n";
    }
}

function emit_raw(string $html): void {
    global $is_cli;
    if (!$is_cli) echo $html . "\n";
}

// ── Banner ─────────────────────────────────────────────────────────────────
emit('');
emit('╔══════════════════════════════════════════════════════════════════╗', 'info');
emit('║  SPLIT REQUISITION STOCK ROWS — OLD-DATA MIGRATION              ║', 'info');
emit('╚══════════════════════════════════════════════════════════════════╝', 'info');
emit('');
emit('!!! DATABASE BACKUP REMINDER !!!', 'warn');
emit('  Take a full DB backup BEFORE running in confirm mode:', 'warn');
emit('  mysqldump -u root -p inventory_db > inventory_backup_' . date('Ymd_His') . '.sql', 'warn');
emit('');
emit('Mode: ' . ($is_dry_run
    ? '>>> DRY-RUN (read-only simulation — no data will change) <<<'
    : '>>> CONFIRM MODE (WILL MODIFY DATABASE) <<<'), $is_dry_run ? 'info' : 'warn');
emit('');

// ── Schema check ──────────────────────────────────────────────────────────
try {
    ensure_requisition_receiving_schema($pdo);
    emit('[OK] Schema check passed.', 'success');
} catch (Exception $e) {
    emit('[FATAL] Schema check failed: ' . $e->getMessage(), 'err');
    if (!$is_cli) echo '</body></html>';
    exit(1);
}
emit('');

// ── 1. Snapshot: SUM(quantity) per category + company BEFORE ──────────────
emit('── Before-snapshot: SUM(quantity) per category + company ──────────', 'dim');
$before_rows = [];
try {
    $snap_stmt = $pdo->query("
        SELECT
            COALESCE(p.category, '(unknown)') AS category,
            COALESCE(NULLIF(TRIM(s.company_code), ''), COALESCE(NULLIF(TRIM(s.consignee_company), ''), '(none)')) AS company,
            SUM(s.quantity) AS total_qty,
            COUNT(*) AS row_count
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        GROUP BY category, company
        ORDER BY category, company
    ");
    $before_rows = $snap_stmt->fetchAll(PDO::FETCH_ASSOC);
    $before_grand = 0;
    foreach ($before_rows as $br) {
        $before_grand += (int)$br['total_qty'];
        emit(sprintf('  %-28s %-10s  SUM(qty)=%-6d rows=%-6d',
            mb_strimwidth($br['category'], 0, 28, '..'),
            mb_strimwidth($br['company'], 0, 10, '..'),
            $br['total_qty'],
            $br['row_count']
        ), 'dim');
    }
    emit(sprintf('  %-40s  GRAND TOTAL = %d units', '', $before_grand), 'info');
} catch (Exception $e) {
    emit('[WARN] Could not fetch before-snapshot: ' . $e->getMessage(), 'warn');
}
emit('');

// ── 2. Find rows to split ─────────────────────────────────────────────────
emit('── Finding stock_in rows with requisition_id IS NOT NULL AND quantity > 1 ──', 'dim');
try {
    $find_stmt = $pdo->query("
        SELECT s.*, p.category AS product_category
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        WHERE s.requisition_id IS NOT NULL
          AND s.requisition_id != ''
          AND s.quantity > 1
        ORDER BY s.id ASC
    ");
    $rows_to_split = $find_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    emit('[FATAL] Query failed: ' . $e->getMessage(), 'err');
    if (!$is_cli) echo '</body></html>';
    exit(1);
}

if (empty($rows_to_split)) {
    emit('[OK] No rows found that need splitting. Nothing to do.', 'success');
    if (!$is_cli) echo '</body></html>';
    exit(0);
}

emit(sprintf('Found %d row(s) to split.', count($rows_to_split)), 'info');
emit('');

// ── 3. Per-row dry-run / execute plan ────────────────────────────────────
$total_new_rows = 0; // additional INSERT rows (not counting the first row kept via UPDATE)
$rows_processed = 0;

if (!$is_dry_run) {
    $pdo->beginTransaction();
}

try {
    foreach ($rows_to_split as $row) {
        $old_id  = (int)$row['id'];
        $qty     = (int)$row['quantity'];
        $req_id  = $row['requisition_id'];
        $item_id = (int)($row['requisition_item_id'] ?? 0);

        emit(sprintf(
            '── Row #%d | Model: %s | Qty: %d | Req: %s | Item#: %d',
            $old_id, $row['brand_model'] ?? '', $qty, $req_id, $item_id
        ), 'info');

        // Fetch beneficiaries for this requisition, ordered stably
        $beneficiaries = [];
        try {
            $b_stmt = $pdo->prepare("
                SELECT beneficiary_emp_id, beneficiary_name, beneficiary_designation,
                       beneficiary_dept, beneficiary_section
                FROM requisition_beneficiaries
                WHERE requisition_id = ?
                ORDER BY id ASC
            ");
            $b_stmt->execute([$req_id]);
            $beneficiaries = $b_stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}

        // Determine how many beneficiaries were already assigned in earlier partial
        // receivings for this item — i.e., already-completed units for this line.
        $already_assigned_count = 0;
        if ($item_id > 0) {
            try {
                $prev_stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM stock_in
                    WHERE requisition_item_id = ?
                      AND id != ?
                      AND details_status = 'completed'
                ");
                $prev_stmt->execute([$item_id, $old_id]);
                $already_assigned_count = (int)$prev_stmt->fetchColumn();
            } catch (Exception $e) {}
        }

        // Build per-unit data array
        $unit_data = [];
        for ($u = 0; $u < $qty; $u++) {
            $b_idx = $already_assigned_count + $u;
            if (isset($beneficiaries[$b_idx])) {
                $b = $beneficiaries[$b_idx];
                $emp_name  = $b['beneficiary_name'] ?? '';
                $emp_id    = $b['beneficiary_emp_id'] ?? '';
                $emp_desig = $b['beneficiary_designation'] ?? '';
                $emp_dept  = $b['beneficiary_dept'] ?? '';
                $emp_sec   = $b['beneficiary_section'] ?? '';
            } else {
                // No beneficiary available — keep whatever was on the original row
                // (only for unit 0; leave blank for the rest to avoid duplication)
                $emp_name  = ($u === 0) ? ($row['purchase_for_user'] ?? '') : '';
                $emp_id    = ($u === 0) ? ($row['purchased_for_user_id'] ?? '') : '';
                $emp_desig = ($u === 0) ? ($row['purchased_user_designation'] ?? '') : '';
                $emp_dept  = ($u === 0) ? ($row['purchased_user_dept'] ?? '') : '';
                $emp_sec   = ($u === 0) ? ($row['purchased_user_section'] ?? '') : '';
            }

            // details_status: 'completed' if has serial, 'pending' otherwise
            $d_status = !empty(trim($row['prd_serial_number'] ?? '')) ? 'completed' : 'pending';
            // Only unit 0 gets the original serial number; others are blank
            $unit_serial = ($u === 0) ? ($row['prd_serial_number'] ?? '') : '';
            $unit_purbani = ($u === 0) ? ($row['purbani_serial_number'] ?? '') : '';
            $unit_product_prd = ($u === 0) ? ($row['product_prd_serial_number'] ?? '') : '';
            $unit_sl_no = ($u === 0) ? ($row['sl_no'] ?? null) : null;

            // unit_price per unit
            $unit_price = (float)($row['unit_price'] ?? 0);
            if ($unit_price <= 0 && $qty > 0 && (float)($row['total_cost'] ?? 0) > 0) {
                $unit_price = round((float)$row['total_cost'] / $qty, 2);
            }

            // If unit has a serial -> completed; no serial -> pending
            $actual_status = !empty(trim($unit_serial)) ? 'completed' : 'pending';

            $unit_data[] = [
                'emp_name'  => $emp_name,
                'emp_id'    => $emp_id,
                'emp_desig' => $emp_desig,
                'emp_dept'  => $emp_dept,
                'emp_sec'   => $emp_sec,
                'd_status'  => $actual_status,
                'serial'    => $unit_serial,
                'purbani'   => $unit_purbani,
                'product_prd' => $unit_product_prd,
                'sl_no'     => $unit_sl_no,
                'unit_price' => $unit_price,
            ];

            emit(sprintf(
                '   Unit %d/%d: beneficiary="%s" (%s) | serial="%s" | details_status=%s',
                $u + 1, $qty, $emp_name, $emp_id, $unit_serial, $actual_status
            ));
        }

        emit(sprintf('   Action: UPDATE row #%d (unit 1), INSERT %d new rows (units 2–%d)', $old_id, $qty - 1, $qty));

        if (!$is_dry_run) {
            // ── Unit 0: UPDATE existing row (keep its ID) ──────────────────
            $u0 = $unit_data[0];
            $upd_stmt = $pdo->prepare("
                UPDATE stock_in SET
                    quantity                 = 1,
                    prd_serial_number        = ?,
                    purbani_serial_number    = ?,
                    product_prd_serial_number = ?,
                    sl_no                    = ?,
                    purchase_for_user        = ?,
                    purchased_for_user_id    = ?,
                    purchased_user_designation = ?,
                    purchased_user_dept      = ?,
                    purchased_user_section   = ?,
                    unit_price               = ?,
                    total_cost               = ?,
                    details_status           = ?,
                    requisition_id           = ?,
                    requisition_item_id      = ?
                WHERE id = ?
            ");
            $upd_stmt->execute([
                $u0['serial'],
                $u0['purbani'],
                $u0['product_prd'],
                $u0['sl_no'],
                $u0['emp_name'],
                $u0['emp_id'],
                $u0['emp_desig'],
                $u0['emp_dept'],
                $u0['emp_sec'],
                $u0['unit_price'],
                $u0['unit_price'], // total_cost = unit_price for 1-unit row
                $u0['d_status'],
                $req_id,
                $item_id ?: null,
                $old_id,
            ]);

            // Fetch docs linked to old row (we'll copy to all new rows)
            $doc_stmt = $pdo->prepare("SELECT * FROM stock_in_documents WHERE stock_in_id = ?");
            $doc_stmt->execute([$old_id]);
            $linked_docs = $doc_stmt->fetchAll(PDO::FETCH_ASSOC);

            // ── Units 1..N-1: INSERT new rows ──────────────────────────────
            $ins_sql = "
                INSERT INTO stock_in (
                    product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number,
                    product_prd_serial_number, brand_model, specification, prd_serial_number,
                    sr_date, consignee_company, challan_no, purchase_from,
                    replacement_warranty, service_warranty,
                    purchase_for_user, purchased_for_user_id, purchased_user_designation,
                    purchased_user_dept, purchased_user_section, existing_user_company,
                    present_status, comments, unit_price, total_cost,
                    requisition_id, requisition_item_id, details_status,
                    assigned_employee_id
                ) VALUES (
                    ?, 1, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?,
                    ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?,
                    ?
                )
            ";
            $ins_stmt = $pdo->prepare($ins_sql);

            for ($u = 1; $u < $qty; $u++) {
                $ud = $unit_data[$u];
                $ins_stmt->execute([
                    $row['product_id'],
                    $row['company_code'],
                    $row['unique_id'],
                    $ud['sl_no'],
                    $ud['purbani'],
                    $ud['product_prd'],
                    $row['brand_model'],
                    $row['specification'],
                    $ud['serial'],
                    $row['sr_date'],
                    $row['consignee_company'],
                    $row['challan_no'],
                    $row['purchase_from'],
                    $row['replacement_warranty'],
                    $row['service_warranty'],
                    $ud['emp_name'],
                    $ud['emp_id'],
                    $ud['emp_desig'],
                    $ud['emp_dept'],
                    $ud['emp_sec'],
                    $row['existing_user_company'],
                    $row['present_status'],
                    $row['comments'],
                    $ud['unit_price'],
                    $ud['unit_price'],
                    $req_id,
                    $item_id ?: null,
                    $ud['d_status'],
                    $ud['emp_id'], // assigned_employee_id
                ]);
                $new_id = (int)$pdo->lastInsertId();

                // Copy documents to this new row
                foreach ($linked_docs as $doc) {
                    $pdo->prepare("
                        INSERT INTO stock_in_documents (
                            stock_in_id, document_type, original_file_name, stored_file_name,
                            file_extension, mime_type, file_size, file_path,
                            uploaded_by, status, remarks
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ")->execute([
                        $new_id,
                        $doc['document_type'],
                        $doc['original_file_name'],
                        $doc['stored_file_name'],
                        $doc['file_extension'],
                        $doc['mime_type'],
                        $doc['file_size'],
                        $doc['file_path'],
                        $doc['uploaded_by'],
                        $doc['status'],
                        $doc['remarks'],
                    ]);
                }
            }
        } // end if !is_dry_run

        $total_new_rows += ($qty - 1);
        $rows_processed++;
        emit('');
    } // end foreach

    // ── Commit ────────────────────────────────────────────────────────────
    if (!$is_dry_run) {
        $pdo->commit();
        emit('[SUCCESS] Transaction committed.', 'success');
        emit(sprintf('  Updated %d original rows (quantity→1, kept IDs).', $rows_processed), 'success');
        emit(sprintf('  Inserted %d new 1-unit rows.', $total_new_rows), 'success');
    } else {
        emit('', '');
        emit('[DRY-RUN COMPLETE] No database modifications were made.', 'info');
        emit(sprintf('  Would update %d original rows (keep ID, set quantity=1).', $rows_processed), 'info');
        emit(sprintf('  Would insert %d new 1-unit rows.', $total_new_rows), 'info');
    }

    emit('');

    // ── 4. After-snapshot: SUM(quantity) per category + company ──────────
    $label_after = $is_dry_run ? '── After-snapshot (simulated — same as before in dry-run) ──' : '── After-snapshot: SUM(quantity) per category + company ──────────';
    emit($label_after, 'dim');
    try {
        $after_stmt = $pdo->query("
            SELECT
                COALESCE(p.category, '(unknown)') AS category,
                COALESCE(NULLIF(TRIM(s.company_code), ''), COALESCE(NULLIF(TRIM(s.consignee_company), ''), '(none)')) AS company,
                SUM(s.quantity) AS total_qty,
                COUNT(*) AS row_count
            FROM stock_in s
            LEFT JOIN products p ON s.product_id = p.id
            GROUP BY category, company
            ORDER BY category, company
        ");
        $after_rows = $after_stmt->fetchAll(PDO::FETCH_ASSOC);
        $after_grand = 0;
        foreach ($after_rows as $ar) {
            $after_grand += (int)$ar['total_qty'];
            emit(sprintf('  %-28s %-10s  SUM(qty)=%-6d rows=%-6d',
                mb_strimwidth($ar['category'], 0, 28, '..'),
                mb_strimwidth($ar['company'], 0, 10, '..'),
                $ar['total_qty'],
                $ar['row_count']
            ), 'dim');
        }
        emit(sprintf('  %-40s  GRAND TOTAL = %d units', '', $after_grand), 'info');

        if (!$is_dry_run) {
            if ($before_grand === $after_grand) {
                emit('', '');
                emit(sprintf('[✓] Grand totals match: %d = %d — no units were lost or duplicated.', $before_grand, $after_grand), 'success');
            } else {
                emit('', '');
                emit(sprintf('[!] Grand total MISMATCH: before=%d, after=%d — investigate!', $before_grand, $after_grand), 'err');
            }
        }
    } catch (Exception $e) {
        emit('[WARN] Could not fetch after-snapshot: ' . $e->getMessage(), 'warn');
    }

    emit('');
    emit('!!! REMINDER: Take a database backup BEFORE running with confirm=yes !!!', 'warn');

    if ($is_dry_run && !$is_cli) {
        emit_raw('<div class="section">');
        emit_raw('<p class="warn">Dry-run only. To execute the real migration:</p>');
        emit_raw('<a href="split_requisition_stock_rows.php?confirm=yes" class="btn btn-danger" '
            . 'onclick="return confirm(\'Have you taken a full database backup?\\n\\nThis will PERMANENTLY modify the database.\\n\\nProceed?\');">'
            . 'Run with confirm=yes (LIVE)</a>');
        emit_raw('</div>');
    }

} catch (Exception $e) {
    if (!$is_dry_run && $pdo->inTransaction()) {
        $pdo->rollBack();
        emit('[ROLLBACK] Transaction rolled back due to error.', 'err');
    }
    emit('[FATAL] ' . $e->getMessage(), 'err');
}

if (!$is_cli) {
    echo '</body></html>';
}
