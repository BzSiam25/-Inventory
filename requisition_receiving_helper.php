<?php
// requisition_receiving_helper.php
// Central engine for Requisition Partial Receiving, Due Management, and Automated Stock-In Hook

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/notification_helper.php';

if (!function_exists('ensure_requisition_receiving_schema')) {
    /**
     * Non-destructive migration to ensure columns and correct historical backfills exist.
     */
    function ensure_requisition_receiving_schema($pdo) {
        static $migrated = false;
        if ($migrated || !$pdo) return;

        try {
            // 1. Columns for requisition_items
            $item_cols = [
                "requested_qty INT NOT NULL DEFAULT 0",
                "received_qty INT NOT NULL DEFAULT 0",
                "due_qty INT NOT NULL DEFAULT 0",
                "receiving_status VARCHAR(50) NOT NULL DEFAULT 'Pending'"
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

        return [
            'requisition' => $parent,
            'beneficiaries' => $beneficiaries,
            'items' => $items,
            'total_requested' => $total_requested,
            'total_received' => $total_received,
            'total_due' => $total_due,
            'overall_status' => $overall_status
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
        if (!$pdo || empty($requisition_id)) {
            throw new Exception("Invalid database connection or requisition ID.");
        }

        // Fetch current requisition and items
        $data = get_product_requisition_receiving_data($pdo, $requisition_id);
        if (!$data) {
            throw new Exception("Requisition not found: " . htmlspecialchars($requisition_id));
        }

        $items = $data['items'];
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
                $items_to_process[] = [
                    'item' => $current_item,
                    'receiving_qty' => $qty_num,
                    'req_qty' => $current_req,
                    'recv_so_far' => $current_recv
                ];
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

        // Begin Transaction
        $pdo->beginTransaction();

        try {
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
                    present_status, comments, unit_price, total_cost
                ) VALUES (
                    ?, ?, ?, ?, NULL, '', '',
                    ?, ?, '', ?, ?,
                    ?, ?, '', '',
                    ?, ?, ?,
                    ?, ?, ?,
                    'In Stock', ?, ?, ?
                )
            ");

            $stmt_update_product_stock = $pdo->prepare("UPDATE products SET current_stock = current_stock + ? WHERE id = ?");
            $stmt_update_branch_stock = $pdo->prepare("INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE current_stock = current_stock + ?");

            foreach ($items_to_process as $entry) {
                $item = $entry['item'];
                $recv_qty = $entry['receiving_qty'];
                $req_qty = $entry['req_qty'];
                $recv_so_far = $entry['recv_so_far'];

                $new_received = $recv_so_far + $recv_qty;
                $new_due = max(0, $req_qty - $new_received);
                $item_status = ($new_due == 0) ? 'Completed' : 'Partial';

                // 1. Update requisition item
                $stmt_update_item->execute([$req_qty, $new_received, $new_due, $item_status, $item['id']]);

                // 2. Resolve Master Product Catalog & Respective Category
                $item_name_clean = trim($item['item_name']);
                $unit_price = isset($metadata['unit_price'][$item['id']]) ? floatval($metadata['unit_price'][$item['id']]) : 0.00;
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

                // 3. Resolve item-specific beneficiary if specified in required_for
                $row_b_name = $beneficiary_name;
                $row_b_emp = $beneficiary_emp_id;
                if (!empty($item['required_for'])) {
                    if (preg_match('/^(.*?)\s*\((.*?)\)$/', trim($item['required_for']), $b_matches)) {
                        $row_b_name = trim($b_matches[1]);
                        $row_b_emp = trim($b_matches[2]);
                    } else {
                        $row_b_name = trim($item['required_for']);
                    }
                }

                $row_company = !empty($item['company_name']) ? trim($item['company_name']) : $company_code;

                // 4. Insert exact received quantity into stock_in table
                $auto_comment = "Auto-received from Requisition #" . $requisition_id;
                if (!empty($user_comments)) {
                    $auto_comment .= " | " . $user_comments;
                }

                $stock_in_stmt->execute([
                    $product_id,
                    $recv_qty,
                    $row_company,
                    '', // unique_id
                    $item_name_clean,
                    $item['specification'] ?? '',
                    $sr_date,
                    $row_company,
                    $challan_no,
                    $purchase_from,
                    $row_b_name,
                    $row_b_emp,
                    $beneficiary_desig,
                    $beneficiary_dept,
                    $beneficiary_sec,
                    $row_company,
                    $auto_comment,
                    $unit_price,
                    $total_calc_cost
                ]);

                // 5. Update products & respective branch inventory counts
                $stmt_update_product_stock->execute([$recv_qty, $product_id]);
                $stmt_update_branch_stock->execute([$product_id, $row_company, $recv_qty, $recv_qty]);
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

            $pdo->commit();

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
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
