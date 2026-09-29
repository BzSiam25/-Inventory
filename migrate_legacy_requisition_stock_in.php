<?php
// migrate_legacy_requisition_stock_in.php
// Standalone migration tool to split legacy multi-unit stock_in rows into 1-unit rows
// and populate requisition tracking columns (requisition_id, requisition_item_id, details_status).

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';

$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Only super-admins or logged in staff can run
    if (!isset($_SESSION['user_id']) && !isset($_SESSION['username'])) {
        die("Access Denied: Please log in as an authorized administrator to access the migration tool.");
    }
}

// Check run mode
$is_dry_run = true; // Default safe mode
if ($is_cli) {
    global $argv;
    if (in_array('--execute', $argv ?? [])) {
        $is_dry_run = false;
    }
} else {
    if (isset($_GET['execute']) && $_GET['execute'] == '1') {
        $is_dry_run = false;
    }
}

// Headers for browser
if (!$is_cli) {
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html><html><head><title>Stock-In Requisition Migration</title>";
    echo "<style>body{font-family:monospace;background:#0f172a;color:#e2e8f0;padding:25px;line-height:1.5;}";
    echo ".banner{background:#1e293b;border:1px solid #334155;padding:15px;border-radius:8px;margin-bottom:20px;}";
    echo ".warn{color:#f59e0b;font-weight:bold;}.success{color:#10b981;font-weight:bold;}.info{color:#38bdf8;}";
    echo ".btn{display:inline-block;padding:10px 18px;background:#3b82f6;color:#fff;text-decoration:none;border-radius:6px;font-weight:bold;margin-top:15px;}";
    echo ".btn-danger{background:#ef4444;} pre{background:#1e293b;padding:15px;border-radius:6px;overflow-x:auto;}";
    echo "</style></head><body>";
}

function out($msg, $type = 'normal') {
    global $is_cli;
    if ($is_cli) {
        echo $msg . "\n";
    } else {
        $cls = '';
        if ($type === 'warn') $cls = ' class="warn"';
        if ($type === 'success') $cls = ' class="success"';
        if ($type === 'info') $cls = ' class="info"';
        echo "<div{$cls}>" . htmlspecialchars($msg) . "</div>";
    }
}

out("==================================================================", 'info');
out("   INVENTORY REQUISITION STOCK-IN DATA MIGRATION & SPLIT TOOL    ", 'info');
out("==================================================================", 'info');
out("");
out("[DATABASE BACKUP REMINDER]", 'warn');
out("Before running this script with --execute or ?execute=1, ensure you have backed up the database:", 'warn');
out("Example: mysqldump -u root -p inventory_db > inventory_backup_" . date('Ymd_His') . ".sql", 'warn');
out("");
out("Current Mode: " . ($is_dry_run ? ">>> DRY-RUN (Simulating changes, no data will be modified) <<<" : ">>> EXECUTE MODE (Modifying database) <<<"), $is_dry_run ? 'info' : 'warn');
out("");

// Ensure schema is updated first
try {
    ensure_requisition_receiving_schema($pdo);
    out("[OK] Schema check passed: stock_in columns (requisition_id, requisition_item_id, details_status) verified.", 'success');
} catch (Exception $e) {
    out("[ERROR] Schema update failed: " . $e->getMessage(), 'warn');
    exit;
}

// 1. Scan for rows in stock_in originating from requisitions
$stmt = $pdo->query("
    SELECT * 
    FROM stock_in 
    WHERE (comments LIKE '%Requisition #%' OR comments LIKE '%Auto-received%' OR (requisition_id IS NOT NULL AND requisition_id != ''))
    ORDER BY id ASC
");
$all_req_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

out("Found " . count($all_req_rows) . " stock_in rows originating from requisitions.");
out("");

$multi_qty_rows = [];
$single_qty_backfill = [];

foreach ($all_req_rows as $row) {
    if ((int)$row['quantity'] > 1) {
        $multi_qty_rows[] = $row;
    } elseif (empty($row['requisition_id'])) {
        $single_qty_backfill[] = $row;
    }
}

out("  - Multi-unit rows to split (quantity > 1): " . count($multi_qty_rows));
out("  - Single-unit rows needing column link (quantity = 1, requisition_id empty): " . count($single_qty_backfill));
out("");

if (empty($multi_qty_rows) && empty($single_qty_backfill)) {
    out("[SUCCESS] All requisition stock_in rows are already properly split and indexed! Nothing to do.", 'success');
    if (!$is_cli) echo "</body></html>";
    exit;
}

if (!$is_dry_run) {
    $pdo->beginTransaction();
}

try {
    // Process Multi-unit Rows (Split into 1-unit rows)
    $split_count = 0;
    $new_rows_created = 0;

    foreach ($multi_qty_rows as $old_row) {
        $old_id = (int)$old_row['id'];
        $qty = (int)$old_row['quantity'];
        $comments = $old_row['comments'] ?? '';
        
        // Extract Requisition ID from comments or column
        $req_id = $old_row['requisition_id'] ?? '';
        if (empty($req_id) && preg_match('/Requisition\s*#([a-zA-Z0-9_\-]+)/i', $comments, $m)) {
            $req_id = trim($m[1]);
        }

        // Fetch Requisition Data & Beneficiaries if available
        $beneficiaries = [];
        $matched_item_id = (int)($old_row['requisition_item_id'] ?? 0);
        if (!empty($req_id)) {
            $st_b = $pdo->prepare("SELECT * FROM requisition_beneficiaries WHERE requisition_id = ? ORDER BY id ASC");
            $st_b->execute([$req_id]);
            $beneficiaries = $st_b->fetchAll(PDO::FETCH_ASSOC);

            if ($matched_item_id <= 0) {
                // Try matching item by name / specification
                $st_it = $pdo->prepare("
                    SELECT id FROM requisition_items 
                    WHERE requisition_id = ? 
                      AND (LOWER(TRIM(item_name)) = LOWER(TRIM(?)) OR LOWER(TRIM(item_name)) LIKE ?)
                    LIMIT 1
                ");
                $st_it->execute([$req_id, $old_row['brand_model'], '%' . strtolower(trim($old_row['brand_model'])) . '%']);
                $it_res = $st_it->fetch(PDO::FETCH_ASSOC);
                if ($it_res) {
                    $matched_item_id = (int)$it_res['id'];
                }
            }
        }

        out("-> Row #{$old_id}: Model '{$old_row['brand_model']}', Qty {$qty}, Requisition '{$req_id}', Item ID #{$matched_item_id}");

        $created_sub_ids = [];
        for ($u = 0; $u < $qty; $u++) {
            $u_name = $old_row['purchase_for_user'];
            $u_emp = $old_row['purchased_for_user_id'];
            $u_desig = $old_row['purchased_user_designation'];
            $u_dept = $old_row['purchased_user_dept'];
            $u_sec = $old_row['purchased_user_section'];

            // Assign individual beneficiary if available
            if (isset($beneficiaries[$u])) {
                $u_name = $beneficiaries[$u]['beneficiary_name'] ?? $u_name;
                $u_emp = $beneficiaries[$u]['beneficiary_emp_id'] ?? $u_emp;
                $u_desig = $beneficiaries[$u]['beneficiary_designation'] ?? $u_desig;
                $u_dept = $beneficiaries[$u]['beneficiary_dept'] ?? $u_dept;
                $u_sec = $beneficiaries[$u]['beneficiary_section'] ?? $u_sec;
            }

            $u_status = !empty($old_row['prd_serial_number']) ? 'completed' : 'pending';
            $unit_cost = ($qty > 0 && (float)$old_row['total_cost'] > 0) ? round((float)$old_row['total_cost'] / $qty, 2) : (float)$old_row['unit_price'];

            out("     Unit " . ($u + 1) . "/{$qty}: Beneficiary '{$u_name}' ({$u_emp}), details_status: '{$u_status}'");

            if (!$is_dry_run) {
                $ins_st = $pdo->prepare("
                    INSERT INTO stock_in (
                        product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
                        brand_model, specification, prd_serial_number, sr_date, consignee_company,
                        challan_no, purchase_from, replacement_warranty, service_warranty,
                        purchase_for_user, purchased_for_user_id, purchased_user_designation,
                        purchased_user_dept, purchased_user_section, existing_user_company,
                        present_status, comments, unit_price, total_cost,
                        requisition_id, requisition_item_id, details_status
                    ) VALUES (
                        ?, 1, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?
                    )
                ");

                $ins_st->execute([
                    $old_row['product_id'],
                    $old_row['company_code'],
                    $old_row['unique_id'],
                    ($u === 0 ? $old_row['sl_no'] : null),
                    ($u === 0 ? $old_row['purbani_serial_number'] : ''),
                    ($u === 0 ? $old_row['product_prd_serial_number'] : ''),
                    $old_row['brand_model'],
                    $old_row['specification'],
                    ($u === 0 ? $old_row['prd_serial_number'] : ''),
                    $old_row['sr_date'],
                    $old_row['consignee_company'],
                    $old_row['challan_no'],
                    $old_row['purchase_from'],
                    $old_row['replacement_warranty'],
                    $old_row['service_warranty'],
                    $u_name,
                    $u_emp,
                    $u_desig,
                    $u_dept,
                    $u_sec,
                    $old_row['existing_user_company'],
                    $old_row['present_status'],
                    $old_row['comments'],
                    $unit_cost,
                    $unit_cost,
                    $req_id,
                    $matched_item_id ?: null,
                    $u_status
                ]);
                $created_sub_ids[] = (int)$pdo->lastInsertId();
            }
            $new_rows_created++;
        }

        if (!$is_dry_run) {
            // Re-link any documents linked to old row
            if (!empty($created_sub_ids)) {
                $doc_st = $pdo->prepare("SELECT * FROM stock_in_documents WHERE stock_in_id = ?");
                $doc_st->execute([$old_id]);
                $docs = $doc_st->fetchAll(PDO::FETCH_ASSOC);
                foreach ($docs as $d) {
                    foreach ($created_sub_ids as $nid) {
                        $pdo->prepare("
                            INSERT INTO stock_in_documents (
                                stock_in_id, document_type, original_file_name, stored_file_name,
                                file_extension, mime_type, file_size, file_path, uploaded_by, status, remarks
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ")->execute([
                            $nid, $d['document_type'], $d['original_file_name'], $d['stored_file_name'],
                            $d['file_extension'], $d['mime_type'], $d['file_size'], $d['file_path'],
                            $d['uploaded_by'], $d['status'], $d['remarks']
                        ]);
                    }
                }
            }

            // Remove legacy multi-unit parent row
            $pdo->prepare("DELETE FROM stock_in WHERE id = ?")->execute([$old_id]);
        }
        $split_count++;
    }

    // Process Single-unit Rows (Backfill requisition_id, requisition_item_id, details_status)
    $backfill_count = 0;
    foreach ($single_qty_backfill as $s_row) {
        $s_id = (int)$s_row['id'];
        $comments = $s_row['comments'] ?? '';
        $req_id = '';
        if (preg_match('/Requisition\s*#([a-zA-Z0-9_\-]+)/i', $comments, $m)) {
            $req_id = trim($m[1]);
        }

        if (!empty($req_id)) {
            // Find item id
            $st_it = $pdo->prepare("
                SELECT id FROM requisition_items 
                WHERE requisition_id = ? 
                  AND (LOWER(TRIM(item_name)) = LOWER(TRIM(?)) OR LOWER(TRIM(item_name)) LIKE ?)
                LIMIT 1
            ");
            $st_it->execute([$req_id, $s_row['brand_model'], '%' . strtolower(trim($s_row['brand_model'])) . '%']);
            $it_res = $st_it->fetch(PDO::FETCH_ASSOC);
            $matched_item_id = $it_res ? (int)$it_res['id'] : null;

            $d_status = !empty($s_row['prd_serial_number']) ? 'completed' : 'pending';

            out("-> Backfilling Row #{$s_id}: Requisition '{$req_id}', Item ID #{$matched_item_id}, details_status: '{$d_status}'");

            if (!$is_dry_run) {
                $up_st = $pdo->prepare("
                    UPDATE stock_in 
                    SET requisition_id = ?, requisition_item_id = ?, details_status = ? 
                    WHERE id = ?
                ");
                $up_st->execute([$req_id, $matched_item_id, $d_status, $s_id]);
            }
            $backfill_count++;
        }
    }

    if (!$is_dry_run) {
        $pdo->commit();
        out("");
        out("[SUCCESS] Migration executed and committed successfully!", 'success');
        out("  - Split {$split_count} legacy rows into {$new_rows_created} single-unit rows.", 'success');
        out("  - Backfilled {$backfill_count} existing single-unit rows.", 'success');
    } else {
        out("");
        out("[DRY-RUN COMPLETE] No database modifications were made.", 'info');
        out("  - Would split {$split_count} legacy rows into {$new_rows_created} single-unit rows.", 'info');
        out("  - Would backfill {$backfill_count} existing single-unit rows.", 'info');
        out("");
        if (!$is_cli) {
            echo "<a href='migrate_legacy_requisition_stock_in.php?execute=1' class='btn btn-danger' onclick='return confirm(\"Are you sure you want to execute the migration? Have you taken a database backup?\");'>EXECUTE MIGRATION NOW</a>";
        } else {
            out("To execute the migration, run: php migrate_legacy_requisition_stock_in.php --execute", 'warn');
        }
    }

} catch (Exception $e) {
    if (!$is_dry_run && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    out("[FATAL ERROR] " . $e->getMessage(), 'warn');
}

if (!$is_cli) {
    echo "</body></html>";
}
