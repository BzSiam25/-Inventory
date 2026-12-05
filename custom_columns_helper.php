<?php
// custom_columns_helper.php
// Dynamic custom column/field support.
// - system_info table: uses physical ALTER TABLE columns exclusively (isolated from assets).
// - All other categories: uses assets.custom_fields JSON for dynamic field discovery.

require_once __DIR__ . '/asset_system_info_helper.php';

if (!function_exists('asset_entry_sections')) {
function asset_entry_sections(): array {
    return [
        'general' => 'General Information',
        'specification' => 'Asset Specification',
        'assignment' => 'Assignment Information',
        'employee' => 'Employee Information',
        'purchase' => 'Purchase Information',
        'warranty' => 'Warranty Information',
        'system_info' => 'System Info',
        'additional' => 'Additional Information',
        'custom' => 'Custom Fields',
    ];
}
}

if (!function_exists('get_category_built_in_fields')) {
    /**
     * Predefined standard & category fields that have fixed HTML inputs
     * and should not be rendered twice as dynamic custom fields.
     */
    function get_category_built_in_fields($table_name = '') {
        $common = [
            'id', 'category_id', 'company_code', 'unique_code', 'serial_no', 'purbani_serial_number',
            'prd_serial_number', 'item_name', 'brand_model', 'purchase_from', 'purchase_date',
            'warranty_period', 'present_condition', 'comments', 'emp_id', 'delete_flag',
            'transfer_flag', 'scrap_flag', 'location', 'date_and_time', 'custom_fields',
            'created_at', 'updated_at', 'existing_user', 'existing_user_id', 'existing_user_name',
            'existing_user_designation', 'existing_dept', 'existing_company', 'existing_section',
            'purchased_for_user', 'purchased_for_user_id', 'purchased_for_dept',
            'purchased_for_user_section', 'purchased_for_user_company', 'purchase_from_vendor',
            'replacement_warranty', 'service_warranty', 'servicing_date', 'h_w_replace_history',
            'return_status', 'item_condition', 'processor', 'ram', 'nv', 'ssd', 'hdd',
            'motherboard', 'display_size', 'installed_location', 'color_bw', 'toner_cartiage',
            'mode', 'purchase_for', 'quantity', 'assign_date', 'user_id', 'user_designation',
            'user_dept', 'assignment_type', 'assigned_department',
            // Category-specific standard fields
            'used_for', 'specification', 'unit_price', 'installed_date', 'graphics_card',
            // Legacy spreadsheet import remnants (never treated as custom columns)
            'orig_ndex', 'user_section', 'existing_user_s_name', 'existing_user_s_designation',
            'existing_user_s_dept', 'existing_user_s_company', 'existing_users_company',
            'existing_user_dept', 'purchase_for_user', 'purchase_for_user_id',
            'purchase_for_user_designation', 'purchase_for_user_department', 'purchased_user_s_company',
            'asdfgh',
            // system_info specific standard fields — all built-in, never treated as custom
            'company', 'device_type', 'installed_services', 'host_name', 'ip_address', 'gateway',
            'login_url', 'login_port', 'ssh_port', 'other_device_port', 'login_user', 'login_password',
            'vnc_password', 'mac_address', 'os_version', 'wifi_ssid', 'ssid_password', 'wifi_ssid_5g',
            'ssid_password_5g', 'wifi_mode', 'db_user', 'db_password', 'db_version',
            'installed_location', 'present_condition', 'p2p', 'sn', 'purbani_serial_number',
            'brand_model', 'specification', 'others_info', 'remarks', 'rack_number',
            'motherboard', 'processor', 'ram', 'ssd', 'hdd', 'nv', 'display_size',
            'existing_user', 'existing_user_id', 'existing_dept', 'existing_section',
            'existing_user_designation', 'assign_date', 'installation_date', 'antivirus', 'urbackup_status',
            'local_printer', 'ups', 'pabx_no', 'printer_type', 'color_bw', 'toner_cartiage',
            'last_repairing_date', 'last_repairing_parts', 'new_purchase_parts', 'last_repairing_cost',
            'total_repairing_cost', 'replacement_cost', 'h_w_replace_history', 'repair_count',
            'servicing_date', 'unique_code', 'existing_company', 'source', 'system_info_id'
        ];
        $table = strtolower(trim(str_replace(['-', ' '], '_', (string)$table_name)));
        // Infrastructure and provenance keys must never be exposed as editable custom fields.
        $protected = [
            'id','category_id','company_code','unique_code','serial_no','purbani_serial_number',
            'prd_serial_number','item_name','brand_model','purchase_from','purchase_date','warranty_period',
            'present_condition','comments','emp_id','delete_flag','transfer_flag','scrap_flag','location',
            'date_and_time','custom_fields','created_at','updated_at','unit_price',
            'stock_in_id','stock_in_product_id','stock_in_ref_serial','stock_in_source_id',
            'purchase_documents','purchase_source','procurement_source','procurement_assignment',
            'return_stock','office_transfer','old_stock_assignment','it_clearance','clearance_pending',
            'shared_assignment_fields','requisition_id','requisition_item_id','vendor_receipt_id',
            'original_asset_id','source_asset_id',
        ];
        if ($table === '' || $table === 'system_info') return array_flip(array_merge($common,$protected));

        $file = $table === 'rf_laptop' ? 'laptop' : $table;
        $physical = preg_match('/^[a-z0-9_]+$/D',$file) && $file !== 'category_template' && is_file(__DIR__.'/'.$file.'.php');
        $source = __DIR__.'/'.($physical?$file:'category_template').'.php';
        static $formFields=[];
        if (!isset($formFields[$source])) {
            $html=file_get_contents($source);
            preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="([a-zA-Z][a-zA-Z0-9_]*)"/i',$html,$matches);
            $formFields[$source]=array_values(array_unique(array_map('strtolower',$matches[1])));
        }
        // New categories use the generic form. Standard business fields missing from that
        // form can be registered explicitly, instead of being blocked or silently hidden.
        return array_flip(array_merge($physical?$common:[], $protected, $formFields[$source]));
    }
}

if (!function_exists('custom_column_key')) {
function custom_column_key(string $label): string {
    $base=trim(preg_replace('/[^a-z0-9_]+/','_',strtolower(trim($label))),'_');
    $aliases=[
        'purchase_for_user_id'=>'purchased_for_user_id',
        'purchased_user_id'=>'purchased_for_user_id',
        'purchase_for_user'=>'purchased_for_user',
        'purchase_for_user_designation'=>'purchased_for_user_designation',
        'purchase_for_user_department'=>'purchased_for_dept',
        'purchased_for_user_department'=>'purchased_for_dept',
    ];
    $base=$aliases[$base]??$base;
    return $base===''||preg_match('/^[0-9]/',$base)?'custom_'.$base:$base;
}
}

if (!function_exists('ensure_custom_columns_table')) {
    /**
     * Ensure the custom_columns registry table exists.
     */
    function ensure_custom_columns_table($pdo) {
        static $ensured = false;
        if ($ensured || !$pdo) return;
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `custom_columns` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `category_slug` VARCHAR(100) NOT NULL,
                `company_code` VARCHAR(50) NULL DEFAULT NULL,
                `column_name` VARCHAR(100) NOT NULL,
                `label` VARCHAR(150) NOT NULL,
                `data_type` ENUM('text', 'number', 'date') DEFAULT 'text',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `idx_category_company_column` (`category_slug`, `company_code`, `column_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // Backward compatibility: ensure company_code column and composite unique index exist
            $col_check = $pdo->query("SHOW COLUMNS FROM custom_columns LIKE 'company_code'");
            if ($col_check && !$col_check->fetch()) {
                $pdo->exec("ALTER TABLE custom_columns ADD COLUMN company_code VARCHAR(50) NULL DEFAULT NULL AFTER category_slug");
                try { $pdo->exec("ALTER TABLE custom_columns DROP INDEX idx_category_column"); } catch (Exception $e) {}
                try { $pdo->exec("ALTER TABLE custom_columns ADD UNIQUE KEY idx_category_company_column (category_slug, company_code, column_name)"); } catch (Exception $e) {}
            }

            // Display position: the field/column name this custom column is shown after
            // ('__first__' = at the beginning, NULL/'' = at the end)
            $pos_check = $pdo->query("SHOW COLUMNS FROM custom_columns LIKE 'position_after'");
            if ($pos_check && !$pos_check->fetch()) {
                $pdo->exec("ALTER TABLE custom_columns ADD COLUMN position_after VARCHAR(100) NULL DEFAULT NULL AFTER data_type");
            }
            $section_check = $pdo->query("SHOW COLUMNS FROM custom_columns LIKE 'entry_section'");
            if ($section_check && !$section_check->fetch()) {
                $pdo->exec("ALTER TABLE custom_columns ADD COLUMN entry_section VARCHAR(32) NULL DEFAULT NULL AFTER position_after");
            }
            $ensured = true;
        } catch (Exception $e) {}
    }
}

if (!function_exists('get_custom_columns')) {

    /**
     * Return custom columns for a given table/category, optionally scoped to a company.
     *
     * For system_info: discovers exclusively from physical table columns via SHOW COLUMNS.
     *                  Fully isolated from the assets master table.
     * For other categories: retrieves strictly from the explicit custom_columns registry table.
     *                       Returns empty array [] if no columns have been manually added.
     *
     * @return array list of ['id','table_name','column_name','label','data_type','company_code']
     */
    function get_custom_columns($pdo, $table_name, $company_code = null, bool $includeSystemInfo = false) {
        if (empty($table_name)) return [];

        $table    = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug     = strtolower(trim(str_replace('_', '-', $table_name)));
        $built_in = get_category_built_in_fields($table);

        $discovered = [];
        try {
            // ── SYSTEM INFO: physical column discovery only ──────────────────────
            if ($table === 'system_info') {
                try {
                    $stmt_cols = $pdo->query("SHOW COLUMNS FROM system_info");
                    if ($stmt_cols) {
                        $db_cols = $stmt_cols->fetchAll(PDO::FETCH_ASSOC);
                        // Also fetch registered label and placement/section from custom_columns table if recorded
                        $reg = [];
                        try {
                            $reg_stmt = $pdo->query("SELECT column_name, label, position_after FROM custom_columns WHERE category_slug = 'system_info'");
                            if ($reg_stmt) {
                                while ($r = $reg_stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $reg[strtolower($r['column_name'])] = $r;
                                }
                            }
                        } catch (Exception $e) {}

                        foreach ($db_cols as $c) {
                            $f = strtolower(trim($c['Field']));
                            if (!isset($built_in[$f])) {
                                $dt       = 'text';
                                $type_str = strtolower($c['Type'] ?? '');
                                if (strpos($type_str, 'int') !== false
                                    || strpos($type_str, 'decimal') !== false
                                    || strpos($type_str, 'float') !== false) {
                                    $dt = 'number';
                                } elseif (strpos($type_str, 'date') !== false) {
                                    $dt = 'date';
                                }
                                $discovered[$f] = [
                                    'id'          => $f,
                                    'table_name'  => 'system_info',
                                    'column_name' => $f,
                                    'label'       => !empty($reg[$f]['label']) ? $reg[$f]['label'] : ucwords(str_replace(['_', '-'], ' ', $f)),
                                    'data_type'   => $dt,
                                    'company_code'=> null,
                                    'position_after' => !empty($reg[$f]['position_after']) ? $reg[$f]['position_after'] : 'additional'
                                ];
                            }
                        }
                    }
                } catch (Exception $e) {}

                return array_values($discovered);
            }

            // ── ALL OTHER CATEGORIES: explicit registry from custom_columns table only ──
            // Do NOT scan or guess from assets.custom_fields JSON
            ensure_custom_columns_table($pdo);
            $params = [$table, $slug];
            $section_clause = $includeSystemInfo ? '' : " AND (entry_section IS NULL OR entry_section <> 'system_info')";
            $comp_clause = "";
            if (!empty($company_code)) {
                $comp_clause = " AND (company_code = ? OR company_code IS NULL OR company_code = '')";
                $params[] = trim($company_code);
            }
            $stmt = $pdo->prepare("
                SELECT id, category_slug, company_code, column_name, label, data_type, position_after, entry_section
                FROM custom_columns
                WHERE (category_slug = ? OR category_slug = ?) $comp_clause $section_clause
                ORDER BY id ASC
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $r) {
                $col = strtolower(trim($r['column_name']));
                if ($col === '' || isset($built_in[$col])) {
                    continue;
                }
                $discovered[$col] = [
                    'id'          => $r['id'],
                    'table_name'  => $table,
                    'column_name' => $col,
                    'label'       => $r['label'] ?: ucwords(str_replace(['_', '-'], ' ', $col)),
                    'data_type'   => $r['data_type'] ?: 'text',
                    'company_code'=> $r['company_code'] ?? null,
                    'position_after' => $r['position_after'] ?? '',
                    'entry_section' => $r['entry_section'] ?? '',
                ];
            }
        } catch (Exception $e) {
            return [];
        }

        return array_values($discovered);
    }

    /**
     * Add a new custom field dynamically, optionally scoped to a specific company.
     *
     * For system_info: ALTER TABLE system_info ADD COLUMN (no assets table interaction).
     * For other categories: INSERT into custom_columns table & JSON_SET on assets.custom_fields.
     *
     * @return array [success(bool), message(string)]
     */
    function add_custom_column($pdo, $table_name, $label, $data_type = 'text', $company_code = null, $position_after = '', $entrySection = '') {
        $label = trim($label);
        $position_after = strtolower(trim((string)$position_after));
        if ($position_after !== '__first__') {
            $position_after = preg_replace('/[^a-z0-9_]/', '', $position_after);
        }
        if ($label === '') {
            return [false, 'Field label cannot be empty.'];
        }
        if (!in_array($data_type, ['text', 'number', 'date'], true)) {
            $data_type = 'text';
        }

        // Generate a clean column name from the label (e.g. "Rack Number" -> rack_number)
        $base = custom_column_key($label);

        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug  = strtolower(trim(str_replace('_', '-', $table_name)));
        $company_code = !empty($company_code) ? trim($company_code) : 'HO';
        if (!preg_match('/^[a-z][a-z0-9_]*$/D',$table)) return [false,'Select a valid category before adding a field.'];
        if (!is_string($entrySection) || ($entrySection !== '' && !isset(asset_entry_sections()[$entrySection]))) {
            return [false, 'Select a valid section.'];
        }

        // Guard against adding built-in core columns
        $built_in = get_category_built_in_fields($table);
        $systemLabels = array_map('custom_column_key', asset_system_info_fields());
        if (isset($built_in[$base]) || ($entrySection === 'system_info'
                && (isset($systemLabels[$base]) || in_array($base, $systemLabels, true)))) {
            return [false, "Field '{$label}' is a standard system field and cannot be added as a custom column."];
        }

        try {
            // ── SYSTEM INFO: physical column only ───────────────────────────────
            if ($table === 'system_info') {
                $check = $pdo->prepare("SHOW COLUMNS FROM system_info LIKE ?");
                $check->execute([$base]);
                if (!$check->fetch()) {
                    $sql_type = 'VARCHAR(255) NULL';
                    if ($data_type === 'number') {
                        $sql_type = 'DECIMAL(12,2) NULL';
                    } elseif ($data_type === 'date') {
                        $sql_type = 'DATE NULL';
                    }
                    $pdo->exec("ALTER TABLE system_info ADD COLUMN `$base` $sql_type");
                }
                // Also record in custom_columns for label and section metadata
                try {
                    ensure_custom_columns_table($pdo);
                    $sec = !empty($position_after) ? $position_after : 'additional';
                    $stmt_ins = $pdo->prepare("
                        INSERT INTO custom_columns (category_slug, company_code, column_name, label, data_type, position_after)
                        VALUES ('system_info', NULL, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE label = VALUES(label), data_type = VALUES(data_type), position_after = VALUES(position_after)
                    ");
                    $stmt_ins->execute([$base, $label, $data_type, $sec]);
                } catch (Exception $e) {}

                return [true, "Custom field '{$label}' added to system_info table."];
            }

            // ── OTHER CATEGORIES: explicit registry in custom_columns table ────────
            ensure_custom_columns_table($pdo);
            $isSystemInfo = $entrySection === 'system_info';
            foreach (get_custom_columns($pdo, $table, $company_code, true) as $column) {
                if ($column['column_name'] === $base && ($column['entry_section'] === 'system_info') !== $isSystemInfo) {
                    return [false, "A field named '{$label}' already exists in a different section."];
                }
            }
            $stmt_ins = $pdo->prepare("
                INSERT INTO custom_columns (category_slug, company_code, column_name, label, data_type, position_after, entry_section)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE label = VALUES(label), data_type = VALUES(data_type),
                    position_after = VALUES(position_after), entry_section = VALUES(entry_section)
            ");
            $stmt_ins->execute([$table, $company_code, $base, $label, $data_type, $position_after ?: null, $entrySection ?: null]);
            if ($isSystemInfo) {
                return [true, "Custom field '{$label}' added to System Info."];
            }

            // Also ensure category assets have this JSON key initialized for this company
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                if (!empty($company_code)) {
                    $stmt = $pdo->prepare("
                        UPDATE assets
                        SET custom_fields = JSON_INSERT(COALESCE(custom_fields, '{}'), ?, '')
                        WHERE category_id = ? AND company_code = ?
                    ");
                    $stmt->execute(['$.' . $base, $cat_id, $company_code]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE assets
                        SET custom_fields = JSON_INSERT(COALESCE(custom_fields, '{}'), ?, '')
                        WHERE category_id = ?
                    ");
                    $stmt->execute(['$.' . $base, $cat_id]);
                }
            }
            $target_desc = !empty($company_code) ? " for company '{$company_code}'" : "";
            return [true, "Custom field '{$label}' added successfully{$target_desc}."];
        } catch (Exception $e) {
            return [false, 'Error initializing dynamic field: ' . $e->getMessage()];
        }
    }

    /**
     * Drop a custom field dynamically, optionally scoped to a company.
     *
     * For system_info: ALTER TABLE system_info DROP COLUMN (no assets table interaction).
     * For other categories: DELETE from custom_columns & JSON_REMOVE on assets.custom_fields.
     *
     * @return array [success(bool), message(string)]
     */
    function drop_custom_column($pdo, $table_name, $column_name, $company_code = null) {
        $col = strtolower(trim($column_name));
        if ($col === '') {
            return [false, 'Field name cannot be empty.'];
        }

        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug  = strtolower(trim(str_replace('_', '-', $table_name)));
        $company_code = !empty($company_code) ? trim($company_code) : null;

        // Guard against dropping built-in core columns
        $built_in = get_category_built_in_fields($table);
        if (isset($built_in[$col])) {
            return [false, 'Cannot delete built-in system columns.'];
        }

        try {
            // ── SYSTEM INFO: physical column only ───────────────────────────────
            if ($table === 'system_info') {
                $check = $pdo->prepare("SHOW COLUMNS FROM system_info LIKE ?");
                $check->execute([$col]);
                if ($check->fetch()) {
                    $pdo->exec("ALTER TABLE system_info DROP COLUMN `$col`");
                }
                try {
                    $stmt_del = $pdo->prepare("DELETE FROM custom_columns WHERE category_slug = 'system_info' AND column_name = ?");
                    $stmt_del->execute([$col]);
                } catch (Exception $e) {}
                return [true, "Custom field '{$column_name}' deleted from system_info table."];
            }

            // ── OTHER CATEGORIES: explicit registry removal ────────────────────
            ensure_custom_columns_table($pdo);
            $registered = array_column(get_custom_columns($pdo, $table, $company_code, true), null, 'column_name');
            if (!empty($company_code)) {
                $stmt_del = $pdo->prepare("
                    DELETE FROM custom_columns 
                    WHERE (category_slug = ? OR category_slug = ?) AND column_name = ? 
                      AND (company_code = ? OR company_code IS NULL OR company_code = '')
                ");
                $stmt_del->execute([$table, $slug, $col, $company_code]);
            } else {
                $stmt_del = $pdo->prepare("
                    DELETE FROM custom_columns 
                    WHERE (category_slug = ? OR category_slug = ?) AND column_name = ?
                ");
                $stmt_del->execute([$table, $slug, $col]);
            }

            // Removing a displayed standard business field must retain historical values.
            // Its registry entry controls visibility, while provenance remains with the asset.
            if (($registered[$col]['entry_section'] ?? '') === 'system_info' || isset(get_category_built_in_fields()[$col])) {
                return [true, "Custom field '{$column_name}' removed from this category's form."];
            }
            // Also remove from assets custom_fields
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                if (!empty($company_code)) {
                    $stmt = $pdo->prepare("
                        UPDATE assets
                        SET custom_fields = JSON_REMOVE(custom_fields, ?)
                        WHERE category_id = ? AND company_code = ?
                          AND JSON_CONTAINS_PATH(custom_fields, 'one', ?)
                    ");
                    $stmt->execute(['$.' . $col, $cat_id, $company_code, '$.' . $col]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE assets
                        SET custom_fields = JSON_REMOVE(custom_fields, ?)
                        WHERE category_id = ?
                          AND JSON_CONTAINS_PATH(custom_fields, 'one', ?)
                    ");
                    $stmt->execute(['$.' . $col, $cat_id, '$.' . $col]);
                }
            }
            return [true, "Custom field '{$column_name}' deleted successfully."];
        } catch (Exception $e) {
            return [false, 'Error removing dynamic field: ' . $e->getMessage()];
        }
    }

    /**
     * Collect custom column values from $_POST (keyed by column_name).
     */
    function collect_custom_post($pdo, $table_name, $company_code = null) {
        $out = [];
        foreach (get_custom_columns($pdo, $table_name, $company_code) as $cc) {
            $col = $cc['column_name'];
            $out[$col] = isset($_POST[$col]) ? trim($_POST[$col]) : '';
        }
        return $out;
    }

    /**
     * Render custom column inputs for the ENTRY form (returns HTML string).
     */
    function render_custom_entry_fields($pdo, $table_name, $company_code = null) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name, $company_code) as $cc) {
            $col   = htmlspecialchars($cc['column_name']);
            $label = htmlspecialchars($cc['label']);
            $type  = $cc['data_type'];
            $after = ' data-cc-after="' . htmlspecialchars($cc['position_after'] ?? '') . '"';
            $after .= ' data-entry-section="' . htmlspecialchars($cc['entry_section'] ?? '') . '"';
            if ($type === 'date') {
                $input = '<input type="date" class="form-control" id="' . $col . '" name="' . $col . '" placeholder="' . $label . '"' . $after . '>';
            } elseif ($type === 'number') {
                $input = '<input type="number" class="form-control" id="' . $col . '" name="' . $col . '" placeholder="' . $label . '"' . $after . '>';
            } else {
                $input = '<input type="text" class="form-control" id="' . $col . '" name="' . $col . '" placeholder="' . $label . '"' . $after . '>';
            }
            $html .= '<div class="col-md-4 custom-field-item" data-custom="' . $col . '">'
                   . '<div class="form-floating">'
                   . $input
                   . '<label for="' . $col . '">' . $label . '</label>'
                   . '</div></div>';
        }
        return $html;
    }

    /**
     * Render a <th> header cell for each custom column (edit table).
     */
    function render_custom_edit_th($pdo, $table_name, $company_code = null, array $labels = []) {
        $html = '';
        $has_position = false;
        foreach (get_custom_columns($pdo, $table_name, $company_code) as $cc) {
            $after = $cc['position_after'] ?? '';
            if ($after !== '') $has_position = true;
            $html .= '<th data-cc-col="' . htmlspecialchars($cc['column_name']) . '" data-cc-after="' . htmlspecialchars($after) . '">'
                   . htmlspecialchars($labels[$cc['column_name']] ?? $cc['label']) . '</th>';
        }
        if ($has_position) {
            $html .= custom_column_position_script_tag();
        }
        return $html;
    }

    /**
     * <script> include for js/custom_column_position.js, emitted at most once per page.
     * A <script> inside a table row is valid HTML and runs in place.
     */
    function custom_column_position_script_tag() {
        static $emitted = false;
        if ($emitted) return '';
        $emitted = true;
        $file = __DIR__ . '/js/custom_column_position.js';
        $ver  = file_exists($file) ? filemtime($file) : '1';
        return '<script src="js/custom_column_position.js?v=' . $ver . '"></script>';
    }

    /**
     * Render a <th> header cell for each custom column (view table).
     */
    function render_custom_view_th($pdo, $table_name, $company_code = null, array $labels = []) {
        return render_custom_edit_th($pdo, $table_name, $company_code, $labels);
    }

    /**
     * Render custom column <td> inputs for a row in the EDIT table.
     */
    function render_custom_edit_td($pdo, $table_name, $row, $company_code = null) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name, $company_code) as $cc) {
            $col  = $cc['column_name'];
            $val  = isset($row[$col]) ? $row[$col] : '';
            $type = $cc['data_type'];
            if ($type === 'date') {
                $input = '<input type="date" name="' . $col . '" value="' . htmlspecialchars($val) . '" class="form-control form-control-sm">';
            } elseif ($type === 'number') {
                $input = '<input type="number" name="' . $col . '" value="' . htmlspecialchars($val) . '" class="form-control form-control-sm">';
            } else {
                $input = '<input type="text" name="' . $col . '" value="' . htmlspecialchars($val) . '" class="form-control form-control-sm">';
            }
            $html .= '<td data-cc-col="' . htmlspecialchars($col) . '">' . $input . '</td>';
        }
        return $html;
    }

    /**
     * Render custom column <td> display for a row in the VIEW table.
     */
    function render_custom_view_td($pdo, $table_name, $row, $company_code = null) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name, $company_code) as $cc) {
            $col = $cc['column_name'];
            $val = isset($row[$col]) ? $row[$col] : '';
            $html .= '<td data-cc-col="' . htmlspecialchars($col) . '">' . htmlspecialchars($val ?? '') . '</td>';
        }
        return $html;
    }
}

if (!function_exists('apply_custom_column_positions')) {
    /**
     * Reorder a list of column names so each custom column sits where "Add Column" placed it.
     *
     * @param string[] $columns     column names in their natural order
     * @param array    $custom_cols result of get_custom_columns()
     * @return string[]
     */
    function apply_custom_column_positions(array $columns, array $custom_cols) {
        foreach ($custom_cols as $cc) {
            $col   = $cc['column_name'];
            $after = $cc['position_after'] ?? '';
            $pos   = array_search($col, $columns, true);
            if ($after === '' || $pos === false) continue;
            if ($after === '__first__') {
                array_splice($columns, $pos, 1);
                array_unshift($columns, $col);
                continue;
            }
            $target = array_search($after, $columns, true);
            if ($target === false || $after === $col) continue;
            array_splice($columns, $pos, 1);
            $target = array_search($after, $columns, true);
            array_splice($columns, $target + 1, 0, [$col]);
        }
        return $columns;
    }
}

if (!function_exists('handle_custom_column_post_action')) {
    /**
     * Unified handler for Add / Drop column POST actions.
     * Can be invoked from category controllers or centrally.
     */
    function handle_custom_column_post_action($pdo, $default_category = '', $default_company = 'HO') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cc_action'])) {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $target_comp  = !empty($_POST['company']) ? trim($_POST['company']) : $default_company;
            $target_cat   = !empty($_POST['category']) ? trim($_POST['category']) : $default_category;
            $target_table = strtolower(str_replace(['-', ' '], '_', $target_cat));
            $ret_action   = (!empty($_POST['return_action']) && $_POST['return_action'] === 'entry') ? 'entry' : 'edit';
            $redirect_page = basename($_SERVER['PHP_SELF']);

            if ($_POST['cc_action'] === 'add_column') {
                $res = add_custom_column($pdo, $target_table, $_POST['cc_label'] ?? '', $_POST['cc_type'] ?? 'text', $target_comp, $_POST['cc_after'] ?? '', $_POST['cc_section'] ?? '');
                $_SESSION['message'] = $res[1];
                $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
                header("Location: {$redirect_page}?company=" . urlencode($target_comp) . "&action=entry&category=" . urlencode($target_cat));
                exit();
            }
            if ($_POST['cc_action'] === 'drop_column') {
                $res = drop_custom_column($pdo, $target_table, $_POST['cc_column'] ?? '', $target_comp);
                $_SESSION['message'] = $res[1];
                $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
                header("Location: {$redirect_page}?company=" . urlencode($target_comp) . "&action=" . urlencode($ret_action) . "&category=" . urlencode($target_cat));
                exit();
            }
        }
    }
}

