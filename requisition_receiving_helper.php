<?php
// requisition_receiving_helper.php
// Central engine for Requisition Partial Receiving, Due Management, and Automated Stock-In Hook

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/notification_helper.php';
require_once __DIR__ . '/asset_spec_schema.php';
require_once __DIR__ . '/requisition_vendor_helper.php';
require_once __DIR__ . '/requisition_allocation_helper.php';
require_once __DIR__ . '/service_receiving_helper.php';

if (!function_exists('ensure_requisition_receiving_schema')) {
    /**
     * Non-destructive migration to ensure columns and correct historical backfills exist.
     */
    function ensure_requisition_receiving_schema($pdo) {
        static $migrated = false;
        if ($migrated || !$pdo) return;
        if (defined('INVENTORY_DUE_LIVE_READ') && INVENTORY_DUE_LIVE_READ) { $migrated = true; return; }

        try {
            // 1. Columns for requisition_items
            $item_cols = [
                "requested_qty INT NOT NULL DEFAULT 0",
                "received_qty INT NOT NULL DEFAULT 0",
                "due_qty INT NOT NULL DEFAULT 0",
                "receiving_status VARCHAR(50) NOT NULL DEFAULT 'Pending'",
                "unit VARCHAR(20) NOT NULL DEFAULT 'P'"
            ];
            foreach ($item_cols as $c) {
                try {
                    $pdo->exec("ALTER TABLE requisition_items ADD COLUMN IF NOT EXISTS $c");
                } catch (Exception $e) {}
            }

            // 2. Column for product_requisition
            try {
                $pdo->exec("ALTER TABLE product_requisition ADD COLUMN IF NOT EXISTS receiving_status VARCHAR(50) NOT NULL DEFAULT 'Pending'");
            } catch (Exception $e) {}
            try {
                $pdo->exec("ALTER TABLE product_requisition ADD COLUMN IF NOT EXISTS payment_slip_path VARCHAR(255) NULL DEFAULT NULL");
            } catch (Exception $e) {}

            // 2B. Ensure stock_in_documents table exists for document tracking
            try {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS stock_in_documents (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        stock_in_id INT NOT NULL DEFAULT 0,
                        document_type VARCHAR(100) NOT NULL DEFAULT 'Other',
                        original_file_name VARCHAR(255) NOT NULL,
                        stored_file_name VARCHAR(255) NOT NULL,
                        file_extension VARCHAR(20) NOT NULL,
                        mime_type VARCHAR(100) NOT NULL,
                        file_size INT NOT NULL DEFAULT 0,
                        file_path VARCHAR(255) NOT NULL,
                        uploaded_by VARCHAR(100) DEFAULT NULL,
                        uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        status VARCHAR(50) DEFAULT 'active',
                        remarks TEXT,
                        INDEX idx_stock_in_id (stock_in_id),
                        INDEX idx_status (status)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
            } catch (Exception $e) {}

            // 2C. Columns for stock_in table to support multi-unit requisition tracking
            $stock_in_cols = [
                'specification_data' => "LONGTEXT NULL",
                'requisition_id' => "VARCHAR(100) NULL DEFAULT NULL",
                'requisition_item_id' => "INT NULL DEFAULT NULL",
                'assigned_employee_id' => "VARCHAR(100) NULL DEFAULT NULL",
                'details_status' => "VARCHAR(50) NOT NULL DEFAULT 'completed'"
            ];
            try {
                $existing_stock_in_cols = $pdo->query("SHOW COLUMNS FROM stock_in")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($stock_in_cols as $col_name => $col_def) {
                    if (!in_array($col_name, $existing_stock_in_cols)) {
                        $pdo->exec("ALTER TABLE stock_in ADD COLUMN $col_name $col_def");
                    }
                }
            } catch (Exception $e) {}

            // Add indexes on requisition_item_id, details_status, requisition_id, and assigned_employee_id
            try {
                $existing_indexes = $pdo->query("SHOW INDEX FROM stock_in")->fetchAll(PDO::FETCH_ASSOC);
                $index_names = array_column($existing_indexes, 'Key_name');
                if (!in_array('idx_stock_in_req_item', $index_names)) {
                    $pdo->exec("CREATE INDEX idx_stock_in_req_item ON stock_in (requisition_item_id)");
                }
                if (!in_array('idx_stock_in_details_status', $index_names)) {
                    $pdo->exec("CREATE INDEX idx_stock_in_details_status ON stock_in (details_status)");
                }
                if (!in_array('idx_stock_in_req', $index_names)) {
                    $pdo->exec("CREATE INDEX idx_stock_in_req ON stock_in (requisition_id)");
                }
                if (!in_array('idx_stock_in_assigned_emp', $index_names)) {
                    $pdo->exec("CREATE INDEX idx_stock_in_assigned_emp ON stock_in (assigned_employee_id)");
                }
            } catch (Exception $e) {}

            // 3. Safe Backfill for items (only uninitialized rows)
            $pdo->exec("
                UPDATE requisition_items 
                SET requested_qty = CASE WHEN (requested_qty = 0 OR requested_qty IS NULL) AND quantity > 0 THEN quantity ELSE requested_qty END,
                    due_qty = GREATEST(0, (CASE WHEN (requested_qty > 0) THEN requested_qty ELSE (CASE WHEN quantity > 0 THEN quantity ELSE 0 END) END) - COALESCE(received_qty, 0)),
                    receiving_status = CASE 
                        WHEN GREATEST(0, (CASE WHEN (requested_qty > 0) THEN requested_qty ELSE (CASE WHEN quantity > 0 THEN quantity ELSE 0 END) END) - COALESCE(received_qty, 0)) <= 0 AND (CASE WHEN requested_qty > 0 THEN requested_qty ELSE quantity END) > 0 THEN 'Completed' 
                        WHEN COALESCE(received_qty, 0) > 0 THEN 'Partial' 
                        ELSE 'Pending' 
                    END
                WHERE requested_qty = 0 OR requested_qty IS NULL OR due_qty IS NULL
            ");

            // 4. Safe Sync for parent product_requisition status
            $pdo->exec("
                UPDATE product_requisition p
                JOIN (
                    SELECT 
                        requisition_id,
                        SUM(CASE WHEN requested_qty > 0 THEN requested_qty ELSE quantity END) AS sum_req,
                        SUM(received_qty) AS sum_recv,
                        SUM(due_qty) AS sum_due
                    FROM requisition_items
                    GROUP BY requisition_id
                ) it ON p.requisition_id = it.requisition_id
                SET p.receiving_status = CASE
                    WHEN it.sum_due <= 0 AND it.sum_req > 0 THEN 'Completed'
                    WHEN it.sum_recv > 0 THEN 'Partial'
                    ELSE 'Pending'
                END
                WHERE p.receiving_status IS NULL OR p.receiving_status = ''
            ");

            // 5. Safe migration for legacy single-item product_requisition rows not yet in requisition_items
            try {
                $pdo->exec("
                    INSERT INTO requisition_items (requisition_id, item_name, specification, quantity, requested_qty, received_qty, due_qty, receiving_status, company_name)
                    SELECT pr.requisition_id, pr.item_name, pr.specification, pr.quantity, 
                           COALESCE(NULLIF(pr.quantity, 0), 1), 0, COALESCE(NULLIF(pr.quantity, 0), 1), 'Pending', pr.company_name
                    FROM product_requisition pr
                    WHERE (pr.item_name IS NOT NULL AND TRIM(pr.item_name) != '')
                      AND NOT EXISTS (SELECT 1 FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id)
                ");
            } catch (Exception $e) {}

            // 6. Safe backfill/sync for product_requisition summary columns from requisition_items
            try {
                $pdo->exec("
                    UPDATE product_requisition p
                    JOIN (
                        SELECT 
                            requisition_id,
                            GROUP_CONCAT(DISTINCT NULLIF(item_name, '') SEPARATOR ', ') AS agg_item_name,
                            GROUP_CONCAT(DISTINCT NULLIF(specification, '') SEPARATOR '; ') AS agg_spec,
                            SUM(COALESCE(NULLIF(requested_qty, 0), quantity, 1)) AS agg_qty,
                            GROUP_CONCAT(DISTINCT NULLIF(required_for, '') SEPARATOR ', ') AS agg_req_for,
                            GROUP_CONCAT(DISTINCT NULLIF(purpose_reason, '') SEPARATOR '; ') AS agg_purpose,
                            MIN(NULLIF(product_status, '')) AS agg_status,
                            GROUP_CONCAT(DISTINCT NULLIF(serial_no, '') SEPARATOR ', ') AS agg_serial
                        FROM requisition_items
                        GROUP BY requisition_id
                    ) ri ON p.requisition_id = ri.requisition_id
                    SET p.item_name = COALESCE(ri.agg_item_name, p.item_name),
                        p.specification = COALESCE(ri.agg_spec, p.specification),
                        p.quantity = CASE WHEN ri.agg_qty > 0 THEN ri.agg_qty ELSE p.quantity END,
                        p.required_for = COALESCE(ri.agg_req_for, p.required_for),
                        p.purpose_reason = COALESCE(ri.agg_purpose, p.purpose_reason),
                        p.product_status = COALESCE(ri.agg_status, p.product_status),
                        p.serial_no = COALESCE(ri.agg_serial, p.serial_no)
                ");
            } catch (Exception $e) {}

            // 7. Safe backfill/sync for multi-beneficiary details into product_requisition summary fields
            try {
                $pdo->exec("
                    UPDATE product_requisition p
                    JOIN (
                        SELECT 
                            requisition_id,
                            GROUP_CONCAT(DISTINCT NULLIF(beneficiary_name, '') SEPARATOR ', ') AS agg_b_name,
                            GROUP_CONCAT(DISTINCT NULLIF(beneficiary_emp_id, '') SEPARATOR ', ') AS agg_b_emp_id,
                            GROUP_CONCAT(DISTINCT NULLIF(beneficiary_designation, '') SEPARATOR ', ') AS agg_b_desig,
                            GROUP_CONCAT(DISTINCT NULLIF(beneficiary_dept, '') SEPARATOR ', ') AS agg_b_dept,
                            GROUP_CONCAT(DISTINCT NULLIF(beneficiary_section, '') SEPARATOR ', ') AS agg_b_sec
                        FROM requisition_beneficiaries
                        GROUP BY requisition_id
                    ) rb ON p.requisition_id = rb.requisition_id
                    SET p.beneficiary_name = COALESCE(rb.agg_b_name, p.beneficiary_name),
                        p.beneficiary_emp_id = COALESCE(rb.agg_b_emp_id, p.beneficiary_emp_id),
                        p.beneficiary_designation = COALESCE(rb.agg_b_desig, p.beneficiary_designation),
                        p.beneficiary_dept = COALESCE(rb.agg_b_dept, p.beneficiary_dept),
                        p.beneficiary_section = COALESCE(rb.agg_b_sec, p.beneficiary_section)
                ");
            } catch (Exception $e) {}

            $migrated = true;
        } catch (Exception $e) {
            error_log("Requisition receiving schema migration failed: " . $e->getMessage());
        }
    }
}

if (!function_exists('get_product_requisition_receiving_data')) {
    /**
     * Retrieve full requisition receiving context including items and due balances.
     */
    function get_product_requisition_receiving_data($pdo, $requisition_id) {
        ensure_requisition_receiving_schema($pdo);
        if (!$pdo || empty($requisition_id)) return null;

        // Fetch parent
        $stmt = $pdo->prepare("SELECT * FROM product_requisition WHERE requisition_id = ? LIMIT 1");
        $stmt->execute([$requisition_id]);
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$parent) return null;

        // Fetch beneficiaries
        $stmt_b = $pdo->prepare("SELECT * FROM requisition_beneficiaries WHERE requisition_id = ? ORDER BY id ASC");
        $stmt_b->execute([$requisition_id]);
        $beneficiaries = $stmt_b->fetchAll(PDO::FETCH_ASSOC);

        // Fetch items
        $stmt_i = $pdo->prepare("SELECT * FROM requisition_items WHERE requisition_id = ? ORDER BY id ASC");
        $stmt_i->execute([$requisition_id]);
        $items = $stmt_i->fetchAll(PDO::FETCH_ASSOC);

        $total_requested = 0;
        $total_received = 0;
        $total_due = 0;

        foreach ($items as &$it) {
            $req = (int)($it['requested_qty'] > 0 ? $it['requested_qty'] : $it['quantity']);
            $recv = (int)($it['received_qty'] ?? 0);
            $due = max(0, $req - $recv);
            $item_status = ($due <= 0 && $req > 0) ? 'Completed' : (($recv > 0) ? 'Partial' : 'Pending');

            $it['requested_qty'] = $req;
            $it['received_qty'] = $recv;
            $it['due_qty'] = $due;
            $it['receiving_status'] = $item_status;

            $total_requested += $req;
            $total_received += $recv;
            $total_due += $due;
        }
        unset($it);

        $overall_status = ($total_due <= 0 && $total_requested > 0) ? 'Completed' : (($total_received > 0) ? 'Partial' : 'Pending');

        // Fetch existing payment slip or associated documents for this requisition
        $existing_docs = [];
        if (!empty($parent['payment_slip_path'])) {
            $existing_docs[] = [
                'file_path' => $parent['payment_slip_path'],
                'document_type' => 'Payment Slip',
                'file_name' => basename($parent['payment_slip_path'])
            ];
        }
        try {
            $st_docs = $pdo->prepare("
                SELECT d.id, d.document_type, d.original_file_name, d.file_path, v.vendor_name, v.invoice_no
                FROM stock_in_documents d 
                JOIN stock_in s ON d.stock_in_id = s.id LEFT JOIN requisition_vendor_receipts v ON v.id=s.vendor_receipt_id
                WHERE s.requisition_id = ? AND d.status = 'active'
                ORDER BY d.id DESC
            ");
            $st_docs->execute([$requisition_id]);
            while ($row_d = $st_docs->fetch(PDO::FETCH_ASSOC)) {
                $already = false;
                foreach ($existing_docs as &$ed) {
                    if ($ed['file_path'] === $row_d['file_path']) {
                        $ed['vendor_name']=$row_d['vendor_name']??'';$ed['invoice_no']=$row_d['invoice_no']??'';
                        $already = true;
                        break;
                    }
                }
                unset($ed);
                if (!$already) {
                    $existing_docs[] = [
                        'file_path' => $row_d['file_path'],
                        'document_type' => $row_d['document_type'],
                        'vendor_name'=>$row_d['vendor_name']??'', 'invoice_no'=>$row_d['invoice_no']??'',
                        'file_name' => $row_d['original_file_name'] ?: basename($row_d['file_path'])
                    ];
                }
            }
        } catch (Exception $e) {}

        return [
            'requisition' => $parent,
            'beneficiaries' => $beneficiaries,
            'items' => $items,
            'total_requested' => $total_requested,
            'total_received' => $total_received,
            'total_due' => $total_due,
            'overall_status' => $overall_status,
            'existing_documents' => $existing_docs,
            'payment_slip_path' => $parent['payment_slip_path'] ?? ''
        ];
    }
}

if (!function_exists('resolve_category_for_requisition_item')) {
    /**
     * Resolves the proper category for an item by cross-referencing
     * the categories master table and standard IT hardware keywords.
     */
    function resolve_category_for_requisition_item($pdo, $item_name, $specification = '', $fallback = 'General Hardware') {
        $text = strtolower(trim((string)$item_name . ' ' . (string)$specification));

        if ($pdo) {
            try {
                $cat_stmt = $pdo->query("SELECT name FROM categories ORDER BY CHAR_LENGTH(name) DESC");
                $categories = $cat_stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($categories as $cat) {
                    $clean_cat = strtolower(trim($cat));
                    if ($clean_cat === '') continue;
                    if (preg_match('/(^|[^a-z0-9])' . preg_quote($clean_cat, '/') . '([^a-z0-9]|$)/i', $text)) {
                        return $cat;
                    }
                }
            } catch (Exception $e) {}
        }

        if (preg_match('/\b(laptop|notebook|macbook|thinkpad|elitebook|probook)\b/i', $text)) return 'Laptop';
        if (preg_match('/\b(desktop|desktop-pc|desktop_pc|workstation|all-in-one|optiplex|tower|cpu)\b/i', $text)) return 'Desktop-PC';
        if (preg_match('/\b(printer|toner|cartridge|plotter)\b/i', $text)) return 'Printer';
        if (preg_match('/\b(scanner)\b/i', $text)) return 'Scanner';
        if (preg_match('/\b(photocopier|copier)\b/i', $text)) return 'Photocopier';
        if (preg_match('/\b(server|storage|nas|san|rack)\b/i', $text)) return 'Server';
        if (preg_match('/\b(router|access point|ap|wifi)\b/i', $text)) return 'Router and AP';
        if (preg_match('/\b(switch)\b/i', $text)) return 'Switch';
        if (preg_match('/\b(cctv|camera)\b/i', $text)) return 'CCTV Camera';
        if (preg_match('/\b(dvr|nvr)\b/i', $text)) return 'DVR-NVR';
        if (preg_match('/\b(projector)\b/i', $text)) return 'Projector';
        if (preg_match('/\b(pabx|ip phone|telephone|phone)\b/i', $text)) return 'PABX';
        if (preg_match('/\b(attendance|biometric)\b/i', $text)) return 'Attendance Device';
        if (preg_match('/\b(smart tv|television|smart-tv)\b/i', $text)) return 'Smart TV';
        if (preg_match('/\b(firewall|fortigate)\b/i', $text)) return 'Firewall';
        if (preg_match('/\b(sensor)\b/i', $text)) return 'Sensor';
        if (preg_match('/\b(starlink)\b/i', $text)) return 'Starlink Device';
        if (preg_match('/\b(ram|ssd|hdd|hard disk|memory|mouse|keyboard|monitor|display|ups|cable|adapter|headphone)\b/i', $text)) return 'Accessories and Others';

        return !empty($fallback) ? $fallback : 'General Hardware';
    }
}

if (!function_exists('get_category_badge_definition')) {
    /**
     * Resolves category badge metadata (name, icon, CSS class, tab filter key).
     */
    function get_category_badge_definition($category_name_or_key) {
        $raw = strtolower(trim((string)$category_name_or_key));
        $norm = str_replace(['_', '-'], ' ', $raw);
        $norm = preg_replace('/\s+/', ' ', $norm);

        if (preg_match('/\b(laptop|notebook|macbook|thinkpad|elitebook|probook|zenbook|pavilion|latitude|inspiron|vostro|tuf)\b/i', $norm)) {
            return ['key' => 'laptop', 'name' => 'Laptop', 'icon' => 'fas fa-laptop', 'badge_class' => 'badge-cat-laptop'];
        }
        if (preg_match('/\b(desktop|desktop pc|workstation|all in one|optiplex|tower|\bpc\b|\bcpu\b|imac)\b/i', $norm)) {
            return ['key' => 'desktop', 'name' => 'Desktop-PC', 'icon' => 'fas fa-desktop', 'badge_class' => 'badge-cat-desktop'];
        }
        if (preg_match('/\b(printer|laserjet|inkjet|toner|cartridge|plotter)\b/i', $norm)) {
            return ['key' => 'printer_scanner', 'name' => 'Printer', 'icon' => 'fas fa-print', 'badge_class' => 'badge-cat-printer'];
        }
        if (preg_match('/\b(scanner)\b/i', $norm)) {
            return ['key' => 'printer_scanner', 'name' => 'Scanner', 'icon' => 'fas fa-print', 'badge_class' => 'badge-cat-scanner'];
        }
        if (preg_match('/\b(photocopier|copier)\b/i', $norm)) {
            return ['key' => 'printer_scanner', 'name' => 'Photocopier', 'icon' => 'fas fa-copy', 'badge_class' => 'badge-cat-photocopier'];
        }
        if (preg_match('/\b(server|poweredge|proliant|rack|\bnas\b|\bsan\b|storage)\b/i', $norm)) {
            return ['key' => 'server', 'name' => 'Server', 'icon' => 'fas fa-server', 'badge_class' => 'badge-cat-server'];
        }
        if (preg_match('/\b(switch|catalyst)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Switch', 'icon' => 'fas fa-network-wired', 'badge_class' => 'badge-cat-switch'];
        }
        if (preg_match('/\b(router|access point|\bap\b|wifi)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Router & AP', 'icon' => 'fas fa-wifi', 'badge_class' => 'badge-cat-network'];
        }
        if (preg_match('/\b(cctv|camera|dahua|hikvision|bullet|dome)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'CCTV Camera', 'icon' => 'fas fa-video', 'badge_class' => 'badge-cat-cctv'];
        }
        if (preg_match('/\b(dvr|nvr)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'DVR-NVR', 'icon' => 'fas fa-hdd', 'badge_class' => 'badge-cat-dvr'];
        }
        if (preg_match('/\b(projector)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Projector', 'icon' => 'fas fa-film', 'badge_class' => 'badge-cat-projector'];
        }
        if (preg_match('/\b(pabx|ip phone|telephone|phone|intercom)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'PABX', 'icon' => 'fas fa-phone-alt', 'badge_class' => 'badge-cat-pabx'];
        }
        if (preg_match('/\b(attendance|biometric|zkteco)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Attendance Device', 'icon' => 'fas fa-fingerprint', 'badge_class' => 'badge-cat-attendance'];
        }
        if (preg_match('/\b(smart tv|television|\btv\b)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Smart TV', 'icon' => 'fas fa-tv', 'badge_class' => 'badge-cat-tv'];
        }
        if (preg_match('/\b(firewall|fortigate|sophos)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Firewall', 'icon' => 'fas fa-shield-alt', 'badge_class' => 'badge-cat-firewall'];
        }
        if (preg_match('/\b(sensor)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Sensor', 'icon' => 'fas fa-microchip', 'badge_class' => 'badge-cat-sensor'];
        }
        if (preg_match('/\b(starlink)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Starlink Device', 'icon' => 'fas fa-satellite-dish', 'badge_class' => 'badge-cat-starlink'];
        }
        if (preg_match('/\b(accessories|ram|ssd|hdd|hard disk|memory|mouse|keyboard|monitor|display|ups|cable|adapter|headphone|parts)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Accessories', 'icon' => 'fas fa-tools', 'badge_class' => 'badge-cat-accessories'];
        }
        if ($raw === 'email' || $norm === 'email requisition') {
            return ['key' => 'email', 'name' => 'Email Requisition', 'icon' => 'fas fa-envelope', 'badge_class' => 'badge-cat-email'];
        }

        return [
            'key' => 'others',
            'name' => (!empty($category_name_or_key) && strtolower($category_name_or_key) !== 'general hardware') ? ucwords($norm) : 'General Hardware',
            'icon' => 'fas fa-box',
            'badge_class' => 'badge-cat-others'
        ];
    }
}

if (!function_exists('match_category_keywords')) {
    function match_category_keywords($text, $categories_master = []) {
        if (!empty($categories_master)) {
            foreach ($categories_master as $cm) {
                $c_clean = strtolower(trim($cm['name']));
                if ($c_clean === '' || $c_clean === 'others' || $c_clean === 'accessories and others') continue;
                if (preg_match('/(^|[^a-z0-9])' . preg_quote($c_clean, '/') . '([^a-z0-9]|$)/i', $text)) {
                    return $cm['name'];
                }
            }
        }
        return null;
    }
}

if (!function_exists('resolve_requisition_categories')) {
    /**
     * Resolves all distinct categories for a requisition based on its item lines and catalog mappings.
     */
    function resolve_requisition_categories($items, $req_type = '', $is_email = false, $products_cat_map = [], $categories_master = []) {
        if ($is_email) {
            $badge = get_category_badge_definition('email');
            return [
                'badges' => [$badge],
                'keys' => ['email'],
                'primary' => $badge
            ];
        }

        $detected_categories = [];

        if (!empty($items) && is_array($items)) {
            foreach ($items as $it) {
                $name_clean = strtolower(trim((string)($it['item_name'] ?? '')));
                $spec_clean = strtolower(trim((string)($it['specification'] ?? '')));
                $resolved_cat = null;

                // 1. Direct catalog lookup in products table
                if (!empty($name_clean) && isset($products_cat_map[$name_clean])) {
                    $resolved_cat = $products_cat_map[$name_clean];
                }

                // 2. Direct match in categories table
                if (empty($resolved_cat) && !empty($categories_master)) {
                    foreach ($categories_master as $cm) {
                        $c_name = strtolower(trim($cm['name']));
                        $c_slug = strtolower(trim($cm['slug']));
                        if ($name_clean === $c_name || $name_clean === $c_slug) {
                            $resolved_cat = $cm['name'];
                            break;
                        }
                    }
                }

                // 3. Keyword / alias detection on item name & specification
                if (empty($resolved_cat)) {
                    $combined = $name_clean . ' ' . $spec_clean;
                    $resolved_cat = match_category_keywords($combined, $categories_master);
                    if (empty($resolved_cat)) {
                        $b_test = get_category_badge_definition($combined);
                        if ($b_test['key'] !== 'others') {
                            $resolved_cat = $b_test['name'];
                        }
                    }
                }

                if (!empty($resolved_cat)) {
                    $badge = get_category_badge_definition($resolved_cat);
                    $detected_categories[$badge['name']] = $badge;
                }
            }
        }

        // 4. Fallback to req_type / others_type
        if (empty($detected_categories) && !empty($req_type) && strtolower($req_type) !== 'it product' && strtolower($req_type) !== 'general hardware') {
            $badge = get_category_badge_definition($req_type);
            $detected_categories[$badge['name']] = $badge;
        }

        // 5. Default fallback
        if (empty($detected_categories)) {
            $badge = get_category_badge_definition('General Hardware');
            $detected_categories[$badge['name']] = $badge;
        }

        $badges = array_values($detected_categories);
        $keys = array_values(array_unique(array_column($badges, 'key')));
        $primary = $badges[0];

        return [
            'badges' => $badges,
            'keys' => $keys,
            'primary' => $primary
        ];
    }
}


if (!function_exists('process_requisition_partial_receiving')) {
    /**
     * Process shipment receipt:
     * - Validates item receiving quantities strictly per row (0 <= qty <= current_due).
     * - Updates requisition_items received_qty, due_qty, receiving_status.
     * - Updates product_requisition aggregate status (Partial vs Completed).
     * - Automatically creates stock_in records and updates catalog quantities.
     */
    function process_requisition_partial_receiving($pdo, $requisition_id, $received_qtys, $metadata = []) {
        ensure_requisition_receiving_schema($pdo);
        ensure_requisition_vendor_schema($pdo);
        require_once __DIR__.'/requisition_invoice_helper.php';
        ensure_requisition_invoice_schema($pdo);
        if (!$pdo || empty($requisition_id)) {
            throw new Exception("Invalid database connection or requisition ID.");
        }

        // Fetch current requisition and items
        $data = get_product_requisition_receiving_data($pdo, $requisition_id);
        if (!$data) {
            throw new Exception("Requisition not found: " . htmlspecialchars($requisition_id));
        }

        $parent = $data['requisition'];
        $items = $data['items'];

        // Enforce Company RBAC Isolation on Shipment Receiving FIRST
        $req_company = !empty($parent['company_name']) ? $parent['company_name'] : (!empty($items[0]['company_name']) ? $items[0]['company_name'] : 'HO');
        if (function_exists('check_company_access') && !check_company_access($req_company)) {
            throw new Exception("Access Denied: You do not have permission to receive shipments for " . htmlspecialchars($req_company) . ".");
        }

        $items_by_id = [];
        foreach ($items as $it) {
            $items_by_id[$it['id']] = $it;
        }

        // Validate quantities strictly per item
        $total_receiving_now = 0;
        $items_to_process = [];

        foreach ($received_qtys as $item_id => $qty_input) {
            $item_id = (int)$item_id;
            $qty_num = (int)$qty_input;

            if ($qty_num < 0) {
                throw new Exception("Received quantity cannot be negative.");
            }

            if (!isset($items_by_id[$item_id])) {
                continue;
            }

            $current_item = $items_by_id[$item_id];
            $current_req = (int)($current_item['requested_qty'] > 0 ? $current_item['requested_qty'] : $current_item['quantity']);
            $current_recv = (int)($current_item['received_qty'] ?? 0);
            $current_due = max(0, $current_req - $current_recv);

            if ($qty_num > $current_due) {
                throw new Exception("Received quantity ({$qty_num}) exceeds remaining due balance ({$current_due}) for item: " . htmlspecialchars($current_item['item_name']));
            }

            if ($qty_num > 0) {
                $total_receiving_now += $qty_num;
                $vendor_lines = normalize_requisition_vendor_lines($metadata['vendor_lines'][$item_id] ?? [], $qty_num, [
                    'vendor' => trim($metadata['purchase_from'] ?? ''),
                    'invoice' => trim($metadata['challan_no'] ?? ''),
                    'unit_price' => (float)($metadata['unit_price'][$item_id] ?? 0),
                    'serial' => isset($metadata['unit_serials'][$item_id])?requisition_serial_entries($metadata['unit_serials'][$item_id],$qty_num):trim($metadata['serial_no'][$item_id] ?? ($current_item['serial_no'] ?? '')),
                    'specification' => trim((string)($metadata['specification'][$item_id] ?? '')),
                    'replacement_warranty' => trim((string)($metadata['replacement_warranty'][$item_id] ?? ($metadata['replacement_warranty'] ?? ''))),
                    'service_warranty' => trim((string)($metadata['service_warranty'][$item_id] ?? ($metadata['service_warranty'] ?? '')))
                ]);
                $seen_serials=[];foreach($vendor_lines as $line){foreach(requisition_unit_serials($line['serial'],$line['quantity']) as $serial){if($serial==='')continue;$key=strtolower($serial);if(isset($seen_serials[$key]))throw new InvalidArgumentException('A hardware serial cannot be repeated across vendor allocations.');$seen_serials[$key]=true;}}
                foreach ($vendor_lines as $vendor_line) {
                $vendor_line['invoice_id']=(int)($metadata['vendor_lines'][$item_id][$vendor_line['upload_index']]['invoice_id']??($metadata['invoice_ids'][$item_id]??0));
                if(!empty($metadata['entry_fields_validated'])){
                    $original=$metadata['vendor_lines'][$item_id][$vendor_line['upload_index']]??[];
                    $vendor_line['receiving_date']=$original['receiving_date']??$metadata['sr_date'];
                    $vendor_line['company_code']=$original['company_code']??$metadata['company_code'];
                    if(isset($original['unit_specs']))$vendor_line['unit_specs']=$original['unit_specs'];
                    if(isset($original['specification']))$vendor_line['specification']=$original['specification'];
                    if(isset($original['replacement_warranty']))$vendor_line['replacement_warranty']=$original['replacement_warranty'];
                    if(isset($original['service_warranty']))$vendor_line['service_warranty']=$original['service_warranty'];
                }
                $items_to_process[] = [
                    'item' => $current_item,
                    'receiving_qty' => $vendor_line['quantity'],
                    'req_qty' => $current_req,
                    'recv_so_far' => $current_recv,
                    'vendor_line' => $vendor_line
                ];
                $current_recv += $vendor_line['quantity'];
                }
            }
        }

        if ($total_receiving_now <= 0) {
            throw new Exception("Please specify a receiving quantity greater than 0 for at least one item.");
        }

        // Beneficiary info from requisition
        $parent = $data['requisition'];



        $first_b = !empty($data['beneficiaries']) ? $data['beneficiaries'][0] : [];
        $beneficiary_name = !empty($first_b['beneficiary_name']) ? $first_b['beneficiary_name'] : (!empty($parent['beneficiary_name']) ? $parent['beneficiary_name'] : ($parent['requested_by'] ?? ''));
        $beneficiary_emp_id = !empty($first_b['beneficiary_emp_id']) ? $first_b['beneficiary_emp_id'] : (!empty($parent['beneficiary_emp_id']) ? $parent['beneficiary_emp_id'] : ($parent['emp_id'] ?? ''));
        $beneficiary_desig = !empty($first_b['beneficiary_designation']) ? $first_b['beneficiary_designation'] : (!empty($parent['beneficiary_designation']) ? $parent['beneficiary_designation'] : ($parent['designation'] ?? ''));
        $beneficiary_dept = !empty($first_b['beneficiary_dept']) ? $first_b['beneficiary_dept'] : (!empty($parent['beneficiary_dept']) ? $parent['beneficiary_dept'] : ($parent['dept'] ?? ''));
        $beneficiary_sec = !empty($first_b['beneficiary_section']) ? $first_b['beneficiary_section'] : (!empty($parent['beneficiary_section']) ? $parent['beneficiary_section'] : ($parent['section'] ?? ''));

        $sr_date = !empty($metadata['sr_date']) ? $metadata['sr_date'] : date('Y-m-d');
        $challan_no = trim($metadata['challan_no'] ?? '');
        $purchase_from = !empty($metadata['purchase_from']) ? trim($metadata['purchase_from']) : "Requisition #" . $requisition_id;
        $company_code = !empty($metadata['company_code']) ? trim($metadata['company_code']) : ($items[0]['company_name'] ?: 'HO');
        $user_comments = trim($metadata['comments'] ?? '');

        // Support an existing transaction without committing the caller's work.
        $nestedReceipt=$pdo->inTransaction();
        if($nestedReceipt)$pdo->exec('SAVEPOINT requisition_receipt');else $pdo->beginTransaction();
        $receiptCommitted=false;

        try {
            // Lock all affected items and recheck quantities to prevent concurrent over-receiving.
            $locked_received = [];
            $locked_requested = [];
            $lock_item = $pdo->prepare('SELECT requested_qty, quantity, received_qty FROM requisition_items WHERE id = ? AND requisition_id = ? FOR UPDATE');
            foreach ($items_to_process as &$locked_entry) {
                $locked_id = $locked_entry['item']['id'];
                if (!isset($locked_received[$locked_id])) {
                    $lock_item->execute([$locked_id, $requisition_id]);
                    $locked_row = $lock_item->fetch(PDO::FETCH_ASSOC);
                    if (!$locked_row) throw new Exception('Requisition item no longer exists.');
                    $locked_received[$locked_id] = (int)$locked_row['received_qty'];
                    $locked_entry['req_qty'] = (int)($locked_row['requested_qty'] > 0 ? $locked_row['requested_qty'] : $locked_row['quantity']);
                    $locked_requested[$locked_id] = $locked_entry['req_qty'];
                }
                $locked_entry['req_qty'] = $locked_requested[$locked_id];
                $locked_entry['recv_so_far'] = $locked_received[$locked_id];
                $locked_received[$locked_id] += $locked_entry['receiving_qty'];
                if ($locked_received[$locked_id] > $locked_entry['req_qty']) throw new Exception('Due balance changed. Reload and receive again.');
            }
            unset($locked_entry);
            $vendor_receipt_insert = $pdo->prepare('INSERT INTO requisition_vendor_receipts (requisition_id,requisition_item_id,vendor_name,invoice_no,quantity,unit_price,received_date,company_code,document_path,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $link_vendor_receipt = $pdo->prepare('UPDATE stock_in SET vendor_receipt_id = ? WHERE id = ?');
            $stmt_update_item = $pdo->prepare("
                UPDATE requisition_items 
                SET requested_qty = ?, received_qty = ?, due_qty = ?, receiving_status = ? 
                WHERE id = ?
            ");

            $stock_in_stmt = $pdo->prepare("
                INSERT INTO stock_in (
                    product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
                    brand_model, specification, prd_serial_number, sr_date, consignee_company,
                    challan_no, purchase_from, replacement_warranty, service_warranty,
                    purchase_for_user, purchased_for_user_id, purchased_user_designation,
                    purchased_user_dept, purchased_user_section, existing_user_company,
                    present_status, comments, unit_price, total_cost,
                    requisition_id, requisition_item_id, assigned_employee_id, details_status
                ) VALUES (
                    ?, 1, ?, '', ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?,
                    'In Stock', ?, ?, ?,
                    ?, ?, ?, 'pending'
                )
            ");

            $stmt_update_product_stock = $pdo->prepare("UPDATE products SET current_stock = current_stock + ? WHERE id = ?");
            $stmt_update_branch_stock = $pdo->prepare("INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE current_stock = current_stock + ?");

            $created_stock_in_ids = [];
            $stock_vendor_document_keys=[];
            foreach ($items_to_process as $entry) {
                $item = $entry['item'];
                $vendor_line = $entry['vendor_line'];
                if(!empty($vendor_line['invoice_id'])){
                    $invoice=apply_requisition_invoice($pdo,$requisition_id,$vendor_line['invoice_id'],(int)$item['id'],(int)$entry['receiving_qty'],$metadata,$item['id'].':'.$vendor_line['upload_index']);
                    $vendor_line['vendor']=$invoice['vendor_name'];$vendor_line['invoice']=$invoice['invoice_no'];
                }
                $purchase_from = $vendor_line['vendor'] ?: (trim($metadata['purchase_from'] ?? '') ?: 'Requisition #' . $requisition_id);
                $challan_no = $vendor_line['invoice'];
                $sr_date=$vendor_line['receiving_date']??($metadata['sr_date']??date('Y-m-d'));
                $recv_qty = $entry['receiving_qty'];
                $req_qty = $entry['req_qty'];
                $recv_so_far = $entry['recv_so_far'];

                $new_received = $recv_so_far + $recv_qty;
                $new_due = max(0, $req_qty - $new_received);
                $item_status = ($new_due == 0) ? 'Completed' : 'Partial';

                // 1. Update requisition item
                $stmt_update_item->execute([$req_qty, $new_received, $new_due, $item_status, $item['id']]);

                // 1B. Extract & Sync Serial Number (if provided in metadata or item record)
                $input_serial = $vendor_line['serial'];
                if ($input_serial !== '') {
                    try {
                        $st_sn_up = $pdo->prepare("UPDATE requisition_items SET serial_no = ? WHERE id = ?");
                        $st_sn_up->execute([$input_serial, $item['id']]);
                    } catch (Exception $e) {}

                    try {
                        $st_parent_sn = $pdo->prepare("UPDATE product_requisition SET serial_no = ? WHERE requisition_id = ? AND (serial_no IS NULL OR serial_no = '')");
                        $st_parent_sn->execute([$input_serial, $requisition_id]);
                    } catch (Exception $e) {}
                }
                $serial_parts = requisition_unit_serials($input_serial, (int)$recv_qty);

                // 2. Resolve Master Product Catalog & Respective Category
                $item_name_clean = trim($item['item_name']);
                $unit_price = (float)$vendor_line['unit_price'];
                $total_calc_cost = $unit_price * $recv_qty;

                $st_prod = $pdo->prepare("SELECT id, product_name, category, tracking_type FROM products WHERE LOWER(TRIM(product_name)) = LOWER(TRIM(?)) LIMIT 1");
                $st_prod->execute([$item_name_clean]);
                $prod_row = $st_prod->fetch(PDO::FETCH_ASSOC);

                if ($prod_row) {
                    $product_id = (int)$prod_row['id'];
                    $category_name = $prod_row['category'];
                } else {
                    $resolved_cat = resolve_category_for_requisition_item($pdo, $item_name_clean, $item['specification'] ?? '', $parent['required_type'] ?? 'General Hardware');
                    $st_ins_prod = $pdo->prepare("INSERT INTO products (product_name, category, current_stock, tracking_type, unit_price) VALUES (?, ?, 0, 'Quantity Only', ?)");
                    $st_ins_prod->execute([$item_name_clean, $resolved_cat, $unit_price]);
                    $product_id = (int)$pdo->lastInsertId();
                    $category_name = $resolved_cat;
                }

                // 3. Determine candidate beneficiaries for this specific requisition line
                $raw_required_for = trim($item['required_for'] ?? '');
                $extracted_emp_ids = [];
                if (!empty($raw_required_for)) {
                    if (preg_match_all('/\(([^)]+)\)/', $raw_required_for, $id_matches)) {
                        foreach ($id_matches[1] as $m_val) {
                            $m_clean = trim($m_val);
                            if ($m_clean !== '') {
                                $extracted_emp_ids[] = $m_clean;
                            }
                        }
                    }
                }

                $beneficiaries_master = !empty($data['beneficiaries']) ? $data['beneficiaries'] : [];
                $line_candidates = [];

                if (!empty($extracted_emp_ids)) {
                    foreach ($beneficiaries_master as $bm) {
                        $b_emp = trim($bm['beneficiary_emp_id'] ?? '');
                        if ($b_emp !== '' && in_array($b_emp, $extracted_emp_ids, true)) {
                            $line_candidates[] = $bm;
                        }
                    }
                }

                if (empty($line_candidates) && !empty($beneficiaries_master)) {
                    if (!empty($raw_required_for)) {
                        foreach ($beneficiaries_master as $bm) {
                            $b_name = trim($bm['beneficiary_name'] ?? '');
                            if ($b_name !== '' && stripos($raw_required_for, $b_name) !== false) {
                                $line_candidates[] = $bm;
                            }
                        }
                    }
                    if (empty($line_candidates)) {
                        $line_candidates = $beneficiaries_master;
                    }
                }

                if (empty($line_candidates)) {
                    $fb_name = '';
                    $fb_emp = '';
                    if (!empty($raw_required_for)) {
                        if (preg_match('/^(.*?)\s*\((.*?)\)$/', $raw_required_for, $b_matches)) {
                            $fb_name = trim($b_matches[1]);
                            $fb_emp = trim($b_matches[2]);
                        } else {
                            $fb_name = $raw_required_for;
                        }
                    } elseif (!empty($parent['beneficiary_name']) || !empty($parent['beneficiary_emp_id'])) {
                        $fb_name = trim($parent['beneficiary_name'] ?? '');
                        $fb_emp = trim($parent['beneficiary_emp_id'] ?? '');
                    } elseif (!empty($parent['requested_by']) || !empty($parent['emp_id'])) {
                        $fb_name = trim($parent['requested_by'] ?? '');
                        $fb_emp = trim($parent['emp_id'] ?? '');
                    }

                    if ($fb_name !== '' || $fb_emp !== '') {
                        $line_candidates[] = [
                            'beneficiary_name' => $fb_name,
                            'beneficiary_emp_id' => $fb_emp,
                            'beneficiary_designation' => $parent['beneficiary_designation'] ?? ($parent['designation'] ?? ''),
                            'beneficiary_dept' => $parent['beneficiary_dept'] ?? ($parent['dept'] ?? ''),
                            'beneficiary_section' => $parent['beneficiary_section'] ?? ($parent['section'] ?? '')
                        ];
                    }
                }

                $is_shared_target = requisition_is_shared_target($raw_required_for);
                if ($is_shared_target) $line_candidates = [];

                // Query beneficiaries already assigned to this requisition item to prevent duplicates on partial receivings
                $st_already = $pdo->prepare("
                    SELECT assigned_employee_id, purchase_for_user 
                    FROM stock_in 
                    WHERE requisition_id = ? 
                      AND requisition_item_id = ?
                ");
                $st_already->execute([$requisition_id, $item['id']]);
                $already_rows = $st_already->fetchAll(PDO::FETCH_ASSOC);

                $already_emp_ids = [];
                $already_names = [];
                foreach ($already_rows as $ar) {
                    $e = trim($ar['assigned_employee_id'] ?? '');
                    if ($e !== '') {
                        $already_emp_ids[$e] = true;
                    }
                    $n = trim($ar['purchase_for_user'] ?? '');
                    if ($n !== '') {
                        $already_names[$n] = true;
                    }
                }
                $already_count = count($already_rows);

                // Filter candidates in stable order, skipping already assigned
                $unassigned_beneficiaries = [];
                $skipped_count = 0;
                foreach ($line_candidates as $cand) {
                    $c_emp = trim($cand['beneficiary_emp_id'] ?? '');
                    $c_name = trim($cand['beneficiary_name'] ?? '');

                    if ($c_emp !== '' && isset($already_emp_ids[$c_emp])) {
                        continue;
                    }
                    if ($c_emp === '' && $c_name !== '' && isset($already_names[$c_name])) {
                        continue;
                    }
                    if ($c_emp === '' && $c_name === '' && $skipped_count < $already_count) {
                        $skipped_count++;
                        continue;
                    }
                    $unassigned_beneficiaries[] = $cand;
                }

                $row_company = $vendor_line['company_code']??(!empty($item['company_name']) ? trim($item['company_name']) : $company_code);
                $vendor_document_key=$item['id'].':'.($vendor_line['upload_index']??'');
                $shipment_document_path=empty($metadata['payment_documents'])?($metadata['payment_slip_path']??($metadata['payment_invoice']??null)):null;
                foreach(($metadata['payment_documents']??[]) as $document)if(empty($document['vendor_key'])){$shipment_document_path=$document['payment_slip_path'];break;}
                $vendor_document_path=null;
                foreach(($metadata['payment_documents']??[]) as $document)if(($document['vendor_key']??null)===$vendor_document_key){$vendor_document_path=$document['payment_slip_path'];break;}
                $vendor_receipt_insert->execute([$requisition_id, $item['id'], $purchase_from, $challan_no, $entry['receiving_qty'], $vendor_line['unit_price'], $sr_date, $row_company, $vendor_document_path ?? $shipment_document_path, $_SESSION['emp_id'] ?? null]);
                $vendor_receipt_id = (int)$pdo->lastInsertId();
                if(!empty($vendor_line['invoice_id']))$pdo->prepare('UPDATE requisition_vendor_receipts SET invoice_id=? WHERE id=?')->execute([$vendor_line['invoice_id'],$vendor_receipt_id]);

                // 4. Insert each received unit as an individual row (quantity = 1 each)
                $auto_comment = "Auto-received from Requisition #" . $requisition_id;
                if (!empty($user_comments)) {
                    $auto_comment .= " | " . $user_comments;
                }

                for ($u = 0; $u < $recv_qty; $u++) {
                    $assigned_b = null;
                    if (!empty($unassigned_beneficiaries)) {
                        $assigned_b = array_shift($unassigned_beneficiaries);
                        $c_emp = trim($assigned_b['beneficiary_emp_id'] ?? '');
                        if ($c_emp !== '') {
                            $already_emp_ids[$c_emp] = true;
                        }
                        $c_name = trim($assigned_b['beneficiary_name'] ?? '');
                        if ($c_name !== '') {
                            $already_names[$c_name] = true;
                        }
                    }

                    if ($assigned_b) {
                        $unit_b_name  = trim($assigned_b['beneficiary_name'] ?? '');
                        $unit_b_emp   = trim($assigned_b['beneficiary_emp_id'] ?? '');
                        $unit_b_desig = trim($assigned_b['beneficiary_designation'] ?? '');
                        $unit_b_dept  = trim($assigned_b['beneficiary_dept'] ?? '');
                        $unit_b_sec   = trim($assigned_b['beneficiary_section'] ?? '');

                        // If beneficiary_emp_id is empty but name is provided, attempt resolution from employee_info
                        if ($unit_b_emp === '' && $unit_b_name !== '') {
                            try {
                                $st_f_emp = $pdo->prepare("SELECT emp_id, designation, department, section FROM employee_info WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
                                $st_f_emp->execute([$unit_b_name]);
                                $f_emp = $st_f_emp->fetch(PDO::FETCH_ASSOC);
                                if ($f_emp && !empty($f_emp['emp_id'])) {
                                    $unit_b_emp = (string)$f_emp['emp_id'];
                                    if (empty($unit_b_desig)) $unit_b_desig = $f_emp['designation'] ?? '';
                                    if (empty($unit_b_dept))  $unit_b_dept  = $f_emp['department'] ?? '';
                                    if (empty($unit_b_sec))   $unit_b_sec   = $f_emp['section'] ?? '';
                                }
                            } catch (Exception $e) {}
                        }

                        $assigned_emp_id = $unit_b_emp !== '' ? $unit_b_emp : null;
                    } else {
                        // If beneficiaries are fewer than received units, leave employee info empty
                        $unit_b_name  = '';
                        $unit_b_emp   = '';
                        $unit_b_desig = '';
                        $unit_b_dept  = $is_shared_target ? requisition_shared_target_label($raw_required_for) : '';
                        $unit_b_sec   = '';
                        $assigned_emp_id = null;
                    }

                    $unit_serial = $serial_parts[$u];
                    $unitSpec = $vendor_line['unit_specs'][$u] ?? null;

                    $stock_in_stmt->execute([
                        $product_id,
                        $row_company,
                        null, // Purbani sequence is generated when pending details are completed.
                        '', // Hardware serials must not become company asset tags.
                        $unit_serial,
                        $unitSpec !== null ? ($unitSpec['brand_model'] ?? '') : (!empty($item['specification']) ? trim($item['specification']) : $item_name_clean),
                        $unitSpec !== null ? asset_spec_summary($unitSpec,asset_spec_fields($category_name)) : (!empty($metadata['entry_fields_validated']) ? trim((string)($vendor_line['specification'] ?? '')) : (!empty($vendor_line['specification']) ? trim($vendor_line['specification']) : (!empty($item['specification']) ? trim($item['specification']) : ''))),
                        $unit_serial,
                        $sr_date,
                        $row_company,
                        $challan_no,
                        $purchase_from,
                        trim((string)($vendor_line['replacement_warranty'] ?? ($metadata['replacement_warranty'][$item['id']] ?? ($metadata['replacement_warranty'] ?? '')))),
                        trim((string)($vendor_line['service_warranty'] ?? ($metadata['service_warranty'][$item['id']] ?? ($metadata['service_warranty'] ?? '')))),
                        $unit_b_name,
                        $unit_b_emp,
                        $unit_b_desig,
                        $unit_b_dept,
                        $unit_b_sec,
                        $row_company,
                        $auto_comment,
                        $unit_price,
                        $unit_price,
                        $requisition_id,
                        $item['id'],
                        $assigned_emp_id
                    ]);
                    $created_id = (int)$pdo->lastInsertId();
                    if($unitSpec !== null){$pdo->prepare('UPDATE stock_in SET specification_data=? WHERE id=?')->execute([json_encode($unitSpec,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$created_id]);}
                    $created_stock_in_ids[] = $created_id;
                    $stock_vendor_document_keys[$created_id]=$vendor_document_key;
                    $link_vendor_receipt->execute([$vendor_receipt_id, $created_id]);
                }

                // 5. Update products & respective branch inventory counts
                $stmt_update_product_stock->execute([$recv_qty, $product_id]);
                $stmt_update_branch_stock->execute([$product_id, $row_company, $recv_qty, $recv_qty]);
            }

            // 5B. Attach Payment Slip / Document to Requisition & Stock-In records
            $payment_documents=$metadata['payment_documents']??(!empty($metadata['payment_slip_path'])?[$metadata]:[]);
            foreach ($payment_documents as $document_index=>$document) {
                $document_metadata=array_merge($metadata,$document);
                $slip_path   = trim($document_metadata['payment_slip_path']);
                $orig_name   = !empty($document_metadata['payment_slip_original_name']) ? $document_metadata['payment_slip_original_name'] : pathinfo($slip_path, PATHINFO_FILENAME);
                $stored_name = basename($slip_path);
                $ext         = !empty($document_metadata['payment_slip_ext']) ? $document_metadata['payment_slip_ext'] : strtolower(pathinfo($slip_path, PATHINFO_EXTENSION));
                $mime        = !empty($document_metadata['payment_slip_mime']) ? $document_metadata['payment_slip_mime'] : 'application/octet-stream';
                $size        = (int)($document_metadata['payment_slip_size'] ?? 0);
                $uploaded_by = $_SESSION['emp_id'] ?? ($_SESSION['username'] ?? 'system');

                // Update product_requisition parent table
                if($document_index===0) try {
                    $stmt_up_req = $pdo->prepare("UPDATE product_requisition SET payment_slip_path = ? WHERE requisition_id = ?");
                    $stmt_up_req->execute([$slip_path, $requisition_id]);
                } catch (Exception $e) {}

                // Insert into stock_in_documents for each generated stock_in record
                try {
                    $stmt_doc = $pdo->prepare("
                        INSERT INTO stock_in_documents (
                            stock_in_id, document_type, original_file_name, stored_file_name,
                            file_extension, mime_type, file_size, file_path,
                            uploaded_by, status, remarks
                        ) VALUES (
                            ?, 'Payment Slip', ?, ?,
                            ?, ?, ?, ?,
                            ?, 'active', ?
                        )
                    ");
                    foreach ($created_stock_in_ids as $sid) {
                        if ($sid > 0 && (empty($document['vendor_key']) || ($stock_vendor_document_keys[$sid]??null)===$document['vendor_key'])) {
                            $stmt_doc->execute([
                                $sid,
                                $orig_name,
                                $stored_name,
                                $ext,
                                $mime,
                                $size,
                                $slip_path,
                                $uploaded_by,
                                "Payment slip / invoice document uploaded during Requisition #{$requisition_id} receipt."
                            ]);
                        }
                    }
                } catch (Exception $e) {
                    throw $e;
                }
            }

            // 6. Evaluate Requisition Overall Status (Partial vs Completed)
            $stmt_check_all = $pdo->prepare("SELECT requested_qty, quantity, received_qty, due_qty FROM requisition_items WHERE requisition_id = ?");
            $stmt_check_all->execute([$requisition_id]);
            $all_after = $stmt_check_all->fetchAll(PDO::FETCH_ASSOC);

            $parent_due_sum = 0;
            $parent_recv_sum = 0;
            $parent_req_sum = 0;
            foreach ($all_after as $af) {
                $r = (int)($af['requested_qty'] > 0 ? $af['requested_qty'] : $af['quantity']);
                $rc = (int)($af['received_qty'] ?? 0);
                $d = max(0, $r - $rc);
                $parent_req_sum += $r;
                $parent_recv_sum += $rc;
                $parent_due_sum += $d;
            }

            if ($parent_due_sum <= 0 && $parent_req_sum > 0) {
                $parent_status = 'Completed';
            } elseif ($parent_recv_sum > 0) {
                $parent_status = 'Partial';
            } else {
                $parent_status = 'Pending';
            }

            $stmt_update_parent = $pdo->prepare("UPDATE product_requisition SET receiving_status = ? WHERE requisition_id = ?");
            $stmt_update_parent->execute([$parent_status, $requisition_id]);

            if($nestedReceipt)$pdo->exec('RELEASE SAVEPOINT requisition_receipt');else $pdo->commit();
            $receiptCommitted=true;

            // 7. Create Notification
            $status_label = ($parent_status === 'Completed') ? 'Fully Received' : 'Partially Received';
            create_notification(
                $pdo,
                'Stock In',
                "Requisition #{$requisition_id} {$status_label}",
                "Processed {$total_receiving_now} unit(s) for Requisition #{$requisition_id} (Status: {$parent_status}).",
                $requisition_id,
                'Requisition',
                null,
                $beneficiary_name,
                "requisition_history.php?search_id=" . urlencode($beneficiary_emp_id)
            );

            return [
                'success' => true,
                'message' => "Successfully received {$total_receiving_now} item(s) for Requisition <strong>" . htmlspecialchars($requisition_id) . "</strong>. Requisition status updated to <strong>{$parent_status}</strong>.",
                'new_status' => $parent_status,
                'received_count' => $total_receiving_now,
                'remaining_due' => $parent_due_sum
            ];

        } catch (Exception $e) {
            if (!$receiptCommitted && $pdo->inTransaction()) {
                if($nestedReceipt){$pdo->exec('ROLLBACK TO SAVEPOINT requisition_receipt');$pdo->exec('RELEASE SAVEPOINT requisition_receipt');}else $pdo->rollBack();
            }
            throw $e;
        }
    }
}

if (!function_exists('get_system_due_metrics')) {
    /**
     * Compute comprehensive system-wide or company-scoped due requisition metrics.
     */
    function get_system_due_metrics($pdo, $enforced_company = null) {
        ensure_requisition_receiving_schema($pdo);
        if (!$pdo) {
            return [
                'total_due_qty' => 0,
                'total_due_items' => 0,
                'total_due_requisitions' => 0,
                'total_requested_qty' => 0,
                'total_received_qty' => 0,
                'total_completed_items' => 0
            ];
        }

        // Automatic company context resolution if not explicitly passed
        if ($enforced_company === null && function_exists('is_super_admin') && !is_super_admin()) {
            $enforced_company = function_exists('get_user_company') ? get_user_company() : '';
        }

        try {
            $where_clause = "";
            $params = [];
            if (!empty($enforced_company) && $enforced_company !== 'all') {
                $where_clause = "WHERE (COALESCE(NULLIF(ri.company_name, ''), NULLIF(pr.company_name, ''), 'HO') = :enforced_comp)";
                $params[':enforced_comp'] = $enforced_company;
            }

            $sql = "
                SELECT 
                    COALESCE(SUM(GREATEST(0,(CASE WHEN ri.requested_qty > 0 THEN ri.requested_qty WHEN ri.quantity > 0 THEN ri.quantity ELSE 1 END)-GREATEST(0,COALESCE(ri.received_qty,0)))),0) AS total_due_qty,
                    COUNT(DISTINCT CASE WHEN GREATEST(0,(CASE WHEN ri.requested_qty > 0 THEN ri.requested_qty WHEN ri.quantity > 0 THEN ri.quantity ELSE 1 END)-GREATEST(0,COALESCE(ri.received_qty,0)))>0 THEN ri.id END) AS total_due_items,
                    COUNT(DISTINCT CASE WHEN GREATEST(0,(CASE WHEN ri.requested_qty > 0 THEN ri.requested_qty WHEN ri.quantity > 0 THEN ri.quantity ELSE 1 END)-GREATEST(0,COALESCE(ri.received_qty,0)))>0 THEN ri.requisition_id END) AS total_due_requisitions,
                    COALESCE(SUM((CASE WHEN ri.requested_qty > 0 THEN ri.requested_qty WHEN ri.quantity > 0 THEN ri.quantity ELSE 1 END)),0) AS total_requested_qty,
                    COALESCE(SUM(GREATEST(0,COALESCE(ri.received_qty,0))),0) AS total_received_qty,
                    COUNT(DISTINCT CASE WHEN GREATEST(0,(CASE WHEN ri.requested_qty > 0 THEN ri.requested_qty WHEN ri.quantity > 0 THEN ri.quantity ELSE 1 END)-GREATEST(0,COALESCE(ri.received_qty,0)))=0 THEN ri.id END) AS total_completed_items
                FROM requisition_items ri
                INNER JOIN product_requisition pr ON ri.requisition_id = pr.requisition_id
                $where_clause
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res) {
                $metrics = [
                    'total_due_qty' => (int)$res['total_due_qty'],
                    'total_due_items' => (int)$res['total_due_items'],
                    'total_due_requisitions' => (int)$res['total_due_requisitions'],
                    'total_requested_qty' => (int)$res['total_requested_qty'],
                    'total_received_qty' => (int)$res['total_received_qty'],
                    'total_completed_items' => (int)$res['total_completed_items']
                ];
                foreach (get_service_receiving_metrics($pdo, $enforced_company) as $key=>$value) $metrics[$key] += $value;
                return $metrics;
            }
        } catch (Exception $e) {
            if (defined('INVENTORY_DUE_LIVE_READ') && INVENTORY_DUE_LIVE_READ) throw $e;
            error_log("Failed to fetch system due metrics: " . $e->getMessage());
        }

        return [
            'total_due_qty' => 0,
            'total_due_items' => 0,
            'total_due_requisitions' => 0,
            'total_requested_qty' => 0,
            'total_received_qty' => 0,
            'total_completed_items' => 0
        ];
    }
}

if (!function_exists('get_all_due_requisition_items')) {
    /**
     * Retrieve all items with due_qty > 0 across past and present requisitions,
     * fully normalized with requisition headers, primary beneficiaries, and resolved categories.
     * Supports strict company isolation for non-super-admins.
     */
    function get_all_due_requisition_items($pdo, $filters = [], $enforced_company = null) {
        ensure_requisition_receiving_schema($pdo);
        if (!$pdo) return [];

        // Automatic company context resolution if not explicitly passed
        if ($enforced_company === null && function_exists('is_super_admin') && !is_super_admin()) {
            $enforced_company = function_exists('get_user_company') ? get_user_company() : '';
        }

        try {
            // Preload master categories and product catalog for dynamic badge resolution
            $categories_master = [];
            try {
                $stmt_cats = $pdo->query("SELECT id, name, slug, short_name FROM categories ORDER BY CHAR_LENGTH(name) DESC");
                $categories_master = $stmt_cats->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {}

            $products_cat_map = [];
            try {
                $stmt_prods = $pdo->query("SELECT LOWER(TRIM(product_name)) as p_name, category FROM products WHERE category IS NOT NULL AND category != ''");
                while ($pr = $stmt_prods->fetch(PDO::FETCH_ASSOC)) {
                    $products_cat_map[$pr['p_name']] = trim($pr['category']);
                }
            } catch (Exception $e) {}

            // Preload beneficiaries indexed by requisition_id
            $beneficiaries_by_req = [];
            try {
                $stmt_b = $pdo->query("SELECT * FROM requisition_beneficiaries ORDER BY id ASC");
                while ($b = $stmt_b->fetch(PDO::FETCH_ASSOC)) {
                    $beneficiaries_by_req[$b['requisition_id']][] = $b;
                }
            } catch (Exception $e) {}

            // Query requisition_items joined with product_requisition
            $where_clauses = [];
            $params = [];
            if (!empty($enforced_company) && $enforced_company !== 'all') {
                $where_clauses[] = "(COALESCE(NULLIF(ri.company_name, ''), NULLIF(pr.company_name, ''), 'HO') = :enforced_comp)";
                $params[':enforced_comp'] = $enforced_company;
            }

            $sql = "
                SELECT 
                    ri.id AS item_id,
                    ri.requisition_id,
                    ri.item_name,
                    ri.specification,
                    ri.quantity AS raw_quantity,
                    ri.requested_qty,
                    ri.received_qty,
                    ri.due_qty,
                    ri.receiving_status,
                    ri.unit,
                    ri.company_name AS item_company,
                    ri.required_for,
                    pr.id AS pr_id,
                    pr.req_date,
                    pr.requested_by,
                    pr.designation AS req_designation,
                    pr.dept AS req_dept,
                    pr.section AS req_section,
                    pr.emp_id AS req_emp_id,
                    pr.beneficiary_name AS pr_beneficiary_name,
                    pr.beneficiary_emp_id AS pr_beneficiary_emp_id,
                    pr.beneficiary_designation AS pr_beneficiary_designation,
                    pr.beneficiary_dept AS pr_beneficiary_dept,
                    pr.beneficiary_section AS pr_beneficiary_section,
                    pr.company_name AS pr_company_name,
                    pr.required_type,
                    pr.created_at AS req_created_at
                FROM requisition_items ri
                INNER JOIN product_requisition pr ON ri.requisition_id = pr.requisition_id
                " . (!empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "") . "
                ORDER BY pr.id DESC, ri.id ASC
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $raw_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $due_items = [];
            $search_term = !empty($filters['q']) ? strtolower(trim($filters['q'])) : '';
            $cat_filter = !empty($filters['category']) ? strtolower(trim($filters['category'])) : '';
            $company_filter = (!empty($enforced_company) && $enforced_company !== 'all') ? $enforced_company : (!empty($filters['company']) ? trim($filters['company']) : '');

            foreach ($raw_items as $row) {
                $req_qty = (int)($row['requested_qty'] > 0 ? $row['requested_qty'] : (int)$row['raw_quantity']);
                if ($req_qty <= 0) $req_qty = 1;
                $recv_qty = max(0,(int)($row['received_qty'] ?? 0));
                $calc_due = max(0, $req_qty - $recv_qty);

                // Strictly filter for due_qty > 0
                if ($calc_due <= 0) {
                    continue;
                }

                // Resolve Beneficiary
                $req_id = $row['requisition_id'];
                $b_list = $beneficiaries_by_req[$req_id] ?? [];
                
                $b_name = '';
                $b_emp_id = '';
                $b_desig = '';
                $b_dept = '';
                $b_sec = '';

                // If item has specific required_for beneficiary
                if (!empty($row['required_for'])) {
                    if (preg_match('/^(.*?)\s*\((.*?)\)$/', trim($row['required_for']), $bm)) {
                        $b_name = trim($bm[1]);
                        $b_emp_id = trim($bm[2]);
                    } else {
                        $b_name = trim($row['required_for']);
                    }
                }

                if (empty($b_name) && !empty($b_list)) {
                    $b_name = $b_list[0]['beneficiary_name'] ?? '';
                    $b_emp_id = $b_list[0]['beneficiary_emp_id'] ?? '';
                    $b_desig = $b_list[0]['beneficiary_designation'] ?? '';
                    $b_dept = $b_list[0]['beneficiary_dept'] ?? '';
                    $b_sec = $b_list[0]['beneficiary_section'] ?? '';
                }

                if (empty($b_name)) {
                    $b_name = !empty($row['pr_beneficiary_name']) ? $row['pr_beneficiary_name'] : ($row['requested_by'] ?? 'N/A');
                    $b_emp_id = !empty($row['pr_beneficiary_emp_id']) ? $row['pr_beneficiary_emp_id'] : ($row['req_emp_id'] ?? '');
                    $b_desig = !empty($row['pr_beneficiary_designation']) ? $row['pr_beneficiary_designation'] : ($row['req_designation'] ?? '');
                    $b_dept = !empty($row['pr_beneficiary_dept']) ? $row['pr_beneficiary_dept'] : ($row['req_dept'] ?? '');
                    $b_sec = !empty($row['pr_beneficiary_section']) ? $row['pr_beneficiary_section'] : ($row['req_section'] ?? '');
                }

                // Resolve Category
                $item_clean = trim((string)$row['item_name']);
                $spec_clean = trim((string)$row['specification']);
                $cat_res = resolve_category_for_requisition_item($pdo, $item_clean, $spec_clean, $row['required_type'] ?? 'General Hardware');
                $cat_badge = get_category_badge_definition($cat_res);

                $company_code = !empty($row['item_company']) ? $row['item_company'] : (!empty($row['pr_company_name']) ? $row['pr_company_name'] : 'HO');

                // Filter by company
                if (!empty($company_filter) && $company_filter !== 'all' && strcasecmp($company_code, $company_filter) !== 0) {
                    continue;
                }

                // Filter by category
                if (!empty($cat_filter) && $cat_filter !== 'all') {
                    if ($cat_badge['key'] !== $cat_filter && strcasecmp($cat_badge['name'], $cat_filter) !== 0) {
                        continue;
                    }
                }

                // Search query
                if (!empty($search_term)) {
                    $haystack = strtolower(implode(' ', [
                        $row['requisition_id'],
                        $item_clean,
                        $spec_clean,
                        $b_name,
                        $b_emp_id,
                        $b_desig,
                        $b_dept,
                        $company_code,
                        $row['requested_by'] ?? ''
                    ]));
                    if (strpos($haystack, $search_term) === false) {
                        continue;
                    }
                }

                $due_items[] = [
                    'item_id' => (int)$row['item_id'],
                    'requisition_id' => $row['requisition_id'],
                    'item_name' => $item_clean,
                    'specification' => $spec_clean,
                    'requested_qty' => $req_qty,
                    'received_qty' => $recv_qty,
                    'due_qty' => $calc_due,
                    'unit' => !empty($row['unit']) ? $row['unit'] : 'P',
                    'receiving_status' => $row['receiving_status'] ?: 'Pending',
                    'req_date' => $row['req_date'],
                    'company_code' => $company_code,
                    'beneficiary_name' => $b_name,
                    'beneficiary_emp_id' => $b_emp_id,
                    'beneficiary_designation' => $b_desig,
                    'beneficiary_dept' => $b_dept,
                    'beneficiary_section' => $b_sec,
                    'requested_by' => $row['requested_by'],
                    'category_name' => $cat_res,
                    'category_meta' => $cat_badge,
                    'created_at' => $row['req_created_at'] ?: $row['req_date'],
                    'print_url' => 'print_product_req.php?req_id=' . urlencode($row['requisition_id']),
                    'edit_url' => 'edit_product_req.php?req_id=' . urlencode($row['requisition_id'])
                ];
            }

            $due_items = array_merge($due_items, get_service_due_items($pdo, $filters, $enforced_company));
            usort($due_items, static fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
            return $due_items;
        } catch (Exception $e) {
            if (defined('INVENTORY_DUE_LIVE_READ') && INVENTORY_DUE_LIVE_READ) throw $e;
            error_log("Failed to fetch due requisition items: " . $e->getMessage());
            return [];
        }
    }
}
