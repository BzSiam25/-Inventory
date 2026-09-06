<?php
// custom_columns_helper.php
// Fully dynamic custom column/field support directly via assets.custom_fields (JSON).
// Zero dependency on separate DDL schema alterations or metadata tables.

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
            'user_dept', 'assignment_type', 'assigned_department'
        ];
        return array_flip($common);
    }
}

if (!function_exists('get_custom_columns')) {

    /**
     * Return custom columns dynamically discovered from assets.custom_fields JSON.
     * @return array list of ['id','table_name','column_name','label','data_type']
     */
    function get_custom_columns($pdo, $table_name) {
        if (empty($table_name)) return [];
        
        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug = strtolower(trim(str_replace('_', '-', $table_name)));
        $built_in = get_category_built_in_fields($table);
        
        $discovered = [];
        try {
            // Find category_id for this category
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();
            
            if ($cat_id) {
                // Fetch non-empty custom_fields JSON payloads for this category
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
                                    'id' => $key_clean,
                                    'table_name' => $table,
                                    'column_name' => $key_clean,
                                    'label' => ucwords(str_replace(['_', '-'], ' ', $key_clean)),
                                    'data_type' => $data_type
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
     * Add a new custom field key dynamically to assets.custom_fields.
     * Returns [success(bool), message(string)].
     */
    function add_custom_column($pdo, $table_name, $label, $data_type = 'text') {
        $label = trim($label);
        if ($label === '') {
            return [false, 'Field label cannot be empty.'];
        }
        if (!in_array($data_type, ['text', 'number', 'date'], true)) {
            $data_type = 'text';
        }

        // Generate a clean JSON key from the label (e.g. "Old User" -> old_user)
        $base = strtolower(trim($label));
        $base = preg_replace('/[^a-z0-9_]+/', '_', $base);
        $base = trim($base, '_');
        if ($base === '' || preg_match('/^[0-9]/', $base)) {
            $base = 'custom_' . $base;
        }

        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug = strtolower(trim(str_replace('_', '-', $table_name)));

        try {
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                // Initialize the key in the category's assets if records exist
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
     * Drop a custom field key dynamically from assets.custom_fields.
     */
    function drop_custom_column($pdo, $table_name, $column_name) {
        $col = strtolower(trim($column_name));
        if ($col === '') {
            return [false, 'Field name cannot be empty.'];
        }

        $table = strtolower(trim(str_replace(['-', ' '], '_', $table_name)));
        $slug = strtolower(trim(str_replace('_', '-', $table_name)));

        try {
            $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? LIMIT 1");
            $stmt_cat->execute([$table, $slug]);
            $cat_id = $stmt_cat->fetchColumn();

            if ($cat_id) {
                // Remove JSON key from assets in this category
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
            if (isset($_POST[$col])) {
                $out[$col] = trim($_POST[$col]);
            } else {
                $out[$col] = '';
            }
        }
        return $out;
    }

    /**
     * Render custom column inputs for the ENTRY form (returns HTML string).
     */
    function render_custom_entry_fields($pdo, $table_name) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            $label = htmlspecialchars($cc['label']);
            $type = $cc['data_type'];
            $input = '';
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
            $label = htmlspecialchars($cc['label']);
            $html .= '<th>' . $label . '</th>';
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
            $col = $cc['column_name'];
            $val = isset($row[$col]) ? $row[$col] : '';
            $type = $cc['data_type'];
            $input = '';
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
