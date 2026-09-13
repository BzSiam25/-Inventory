<?php
// custom_columns_helper.php
// Dynamic custom column/field support.
// - system_info table: uses physical ALTER TABLE columns exclusively (isolated from assets).
// - All other categories: uses assets.custom_fields JSON for dynamic field discovery.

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
        return array_flip($common);
    }
}

if (!function_exists('get_custom_columns')) {

    /**
     * Return custom columns for a given table/category.
     *
     * For system_info: discovers exclusively from physical table columns via SHOW COLUMNS.
     *                  Fully isolated from the assets master table.
     * For other categories: discovers from assets.custom_fields JSON payloads.
     *
     * @return array list of ['id','table_name','column_name','label','data_type']
     */
    function get_custom_columns($pdo, $table_name) {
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
                                    'label'       => ucwords(str_replace(['_', '-'], ' ', $f)),
                                    'data_type'   => $dt,
                                ];
                            }
                        }
                    }
                } catch (Exception $e) {}

                return array_values($discovered);
            }

            // ── OTHER CATEGORIES: assets.custom_fields JSON discovery ────────────
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                $stmt = $pdo->prepare("
                    SELECT custom_fields
                    FROM assets
                    WHERE category_id = ?
                      AND custom_fields IS NOT NULL
                      AND custom_fields != ''
                      AND custom_fields != '{}'
                ");
                $stmt->execute([$cat_id]);

                while ($cf_json = $stmt->fetchColumn()) {
                    if (empty($cf_json)) continue;
                    $decoded = json_decode($cf_json, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $key => $val) {
                            $key_clean = strtolower(trim($key));
                            if ($key_clean === '' || isset($built_in[$key_clean])) {
                                continue;
                            }
                            if (!isset($discovered[$key_clean])) {
                                $data_type = 'text';
                                if (is_numeric($val) && !preg_match('/^0[0-9]+/', (string)$val)) {
                                    $data_type = 'number';
                                } elseif (is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                                    $data_type = 'date';
                                }
                                $discovered[$key_clean] = [
                                    'id'          => $key_clean,
                                    'table_name'  => $table,
                                    'column_name' => $key_clean,
                                    'label'       => ucwords(str_replace(['_', '-'], ' ', $key_clean)),
                                    'data_type'   => $data_type,
                                ];
                            }
                        }
                    }
                }
            }
        } catch (Exception $e) {
            return [];
        }

        return array_values($discovered);
    }

    /**
     * Add a new custom field dynamically.
     *
     * For system_info: ALTER TABLE system_info ADD COLUMN (no assets table interaction).
     * For other categories: JSON_SET on assets.custom_fields.
     *
     * @return array [success(bool), message(string)]
     */
    function add_custom_column($pdo, $table_name, $label, $data_type = 'text') {
        $label = trim($label);
        if ($label === '') {
            return [false, 'Field label cannot be empty.'];
        }
        if (!in_array($data_type, ['text', 'number', 'date'], true)) {
            $data_type = 'text';
        }

        // Generate a clean column name from the label (e.g. "Rack Number" -> rack_number)
        $base = strtolower(trim($label));
        $base = preg_replace('/[^a-z0-9_]+/', '_', $base);
        $base = trim($base, '_');
        if ($base === '' || preg_match('/^[0-9]/', $base)) {
            $base = 'custom_' . $base;
        }

        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug  = strtolower(trim(str_replace('_', '-', $table_name)));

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
                return [true, "Custom field '{$label}' added to system_info table."];
            }

            // ── OTHER CATEGORIES: assets JSON ────────────────────────────────────
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                $stmt = $pdo->prepare("
                    UPDATE assets
                    SET custom_fields = JSON_SET(COALESCE(custom_fields, '{}'), ?, '')
                    WHERE category_id = ?
                ");
                $stmt->execute(['$.' . $base, $cat_id]);
            }
            return [true, "Custom field '{$label}' added successfully."];
        } catch (Exception $e) {
            return [false, 'Error initializing dynamic field: ' . $e->getMessage()];
        }
    }

    /**
     * Drop a custom field dynamically.
     *
     * For system_info: ALTER TABLE system_info DROP COLUMN (no assets table interaction).
     * For other categories: JSON_REMOVE on assets.custom_fields.
     *
     * @return array [success(bool), message(string)]
     */
    function drop_custom_column($pdo, $table_name, $column_name) {
        $col = strtolower(trim($column_name));
        if ($col === '') {
            return [false, 'Field name cannot be empty.'];
        }

        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug  = strtolower(trim(str_replace('_', '-', $table_name)));

        try {
            // ── SYSTEM INFO: physical column only ───────────────────────────────
            if ($table === 'system_info') {
                $check = $pdo->prepare("SHOW COLUMNS FROM system_info LIKE ?");
                $check->execute([$col]);
                if ($check->fetch()) {
                    $pdo->exec("ALTER TABLE system_info DROP COLUMN `$col`");
                }
                return [true, "Custom field '{$column_name}' deleted from system_info table."];
            }

            // ── OTHER CATEGORIES: assets JSON ────────────────────────────────────
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                $stmt = $pdo->prepare("
                    UPDATE assets
                    SET custom_fields = JSON_REMOVE(custom_fields, ?)
                    WHERE category_id = ?
                      AND JSON_CONTAINS_PATH(custom_fields, 'one', ?)
                ");
                $stmt->execute(['$.' . $col, $cat_id, '$.' . $col]);
            }
            return [true, "Custom field '{$column_name}' deleted successfully."];
        } catch (Exception $e) {
            return [false, 'Error removing dynamic field: ' . $e->getMessage()];
        }
    }

    /**
     * Collect custom column values from $_POST (keyed by column_name).
     */
    function collect_custom_post($pdo, $table_name) {
        $out = [];
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            $out[$col] = isset($_POST[$col]) ? trim($_POST[$col]) : '';
        }
        return $out;
    }

    /**
     * Render custom column inputs for the ENTRY form (returns HTML string).
     */
    function render_custom_entry_fields($pdo, $table_name) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col   = $cc['column_name'];
            $label = htmlspecialchars($cc['label']);
            $type  = $cc['data_type'];
            if ($type === 'date') {
                $input = '<input type="date" class="form-control" id="' . $col . '" name="' . $col . '">';
            } elseif ($type === 'number') {
                $input = '<input type="number" class="form-control" id="' . $col . '" name="' . $col . '">';
            } else {
                $input = '<input type="text" class="form-control" id="' . $col . '" name="' . $col . '">';
            }
            $html .= '<div class="col-md-4 custom-field-item" data-custom="' . $col . '">'
                   . '<div class="form-group">'
                   . '<input type="text" class="form-control form-control-lg text-uppercase" value="' . $label . '" disabled>'
                   . $input
                   . '</div></div>';
        }
        return $html;
    }

    /**
     * Render a <th> header cell for each custom column (edit table).
     */
    function render_custom_edit_th($pdo, $table_name) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $html .= '<th>' . htmlspecialchars($cc['label']) . '</th>';
        }
        return $html;
    }

    /**
     * Render a <th> header cell for each custom column (view table).
     */
    function render_custom_view_th($pdo, $table_name) {
        return render_custom_edit_th($pdo, $table_name);
    }

    /**
     * Render custom column <td> inputs for a row in the EDIT table.
     */
    function render_custom_edit_td($pdo, $table_name, $row) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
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
            $html .= '<td>' . $input . '</td>';
        }
        return $html;
    }

    /**
     * Render custom column <td> display for a row in the VIEW table.
     */
    function render_custom_view_td($pdo, $table_name, $row) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            $val = isset($row[$col]) ? $row[$col] : '';
            $html .= '<td>' . htmlspecialchars($val) . '</td>';
        }
        return $html;
    }
}
