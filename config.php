<?php
// config.php
require_once __DIR__ . '/config/app.php';

$host = "127.0.0.1";
$port = 3306;
$db_name = "inventory_db";
$username = "root";
$password = "pgadmin";

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$db_name", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    $is_json_request = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') ||
                       (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
                       preg_match('/(process|fetch|get)_.*\.php$/', $_SERVER['PHP_SELF']);

    if ($is_json_request) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['status' => 'error', 'message' => 'Database connection failed: ' . $e->getMessage()]);
        exit;
    } else {
        die("<html><body style='font-family: sans-serif; padding: 20px; text-align: center;'>
            <h2 style='color: #d9534f;'>Database Connection Error</h2>
            <p>Could not connect to the database. Please ensure the MySQL service is running on port 3306.</p>
            <p style='color: #777; font-size: 0.9em;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>
            <button onclick='location.reload()' style='padding: 10px 20px; cursor: pointer;'>Retry</button>
        </body></html>");
    }
}

if (!function_exists('get_factory_names')) {
    function get_factory_names() {
        global $pdo;
        static $cache = null;
        if ($cache !== null) return $cache;
        try {
            $stmt = $pdo->query("SELECT company_code, company_name FROM companies WHERE is_active = 1 ORDER BY company_code");
            $cache = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cache[$row['company_code']] = $row['company_name'];
            }
        } catch (Exception $e) {
            $cache = [
                'HO' => 'Head Office',
                'STML' => 'Shohagpur Textiles Mills LTD.',
                'KSML' => 'Karim Spinning Mills LTD.',
                'KTL' => 'Karim Textile LTD.',
                'PFL' => 'Purbani Fabrics LTD.',
                'PYDL' => 'Purbani Yarn Dyeing LTD.',
                'PRSL' => 'Purbani Rotor Spinning LTD.',
                'PSSL' => 'Purbani Synthetic Spinning LTD.',
                'PFS' => 'Purbani Fashion LTD.',
            ];
        }
        return $cache;
    }
}

if (!function_exists('get_table_for_category')) {
    function get_table_for_category($pdo, $category) {
        $cat = strtolower(trim($category));
        $mappings = [
            'desktop' => 'desktop_pc',
            'desktop-pc' => 'desktop_pc',
            'desktop_pc' => 'desktop_pc',
            'accessories' => 'accessories_and_others',
            'accessories_and_others' => 'accessories_and_others',
            'router-ap' => 'router_and_ap',
            'router_ap' => 'router_and_ap',
            'router_and_ap' => 'router_and_ap',
            'dvr-nvr' => 'dvr_nvr',
            'dvr_nvr' => 'dvr_nvr',
            'dvr/nvr' => 'dvr_nvr',
        ];
        if (isset($mappings[$cat])) {
            $table = $mappings[$cat];
        } else {
            $table = str_replace('-', '_', $cat);
        }
        try {
            $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
            $stmt->execute([$table]);
            if ($stmt->rowCount() > 0) {
                return $table;
            }
        } catch (Exception $e) {}
        return null;
    }
}

if (!function_exists('get_shortname_for_category')) {
    function get_shortname_for_category($pdo, $category) {
        $cat = strtolower(trim($category));
        $mappings = [
            'desktop' => 'Desktop_PC',
            'desktop-pc' => 'Desktop_PC',
            'desktop_pc' => 'Desktop_PC',
            'laptop' => 'Laptop',
            'server' => 'Server',
            'printer' => 'Printer',
            'scanner' => 'Scanner',
            'router-ap' => 'Router_and_AP',
            'router_ap' => 'Router_and_AP',
            'switch' => 'Switch',
            'cctv' => 'CCTV',
            'dvr-nvr' => 'DVR',
            'projector' => 'Projector',
            'pabx' => 'PABX',
            'attendance' => 'Attendance_Device',
            'accessories' => 'Accessories_and_Others',
        ];
        $search = $mappings[$cat] ?? $category;
        try {
            $stmt = $pdo->prepare("SELECT short_name FROM list WHERE item_name = ? OR item_name LIKE ?");
            $stmt->execute([$search, '%' . $search . '%']);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res) {
                return $res['short_name'];
            }
        } catch (Exception $e) {}
        return strtoupper(substr(str_replace('-', '', $cat), 0, 3));
    }
}

if (!function_exists('insert_asset_record')) {
    function insert_asset_record($pdo, $table, $data, $emp_id) {
        $stmt = $pdo->query("DESCRIBE `$table`");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $col_set = array_flip(array_map('strtolower', $columns));

        $has = function($col) use ($col_set) {
            return isset($col_set[strtolower($col)]);
        };

        $get_col = function($col) use ($columns) {
            foreach ($columns as $c) {
                if (strtolower($c) === strtolower($col)) {
                    return $c;
                }
            }
            return $col;
        };

        $insert_data = [];

        if ($has('company_code')) {
            $insert_data[$get_col('company_code')] = $data['company_code'];
        }
        if ($has('unique_code')) {
            $insert_data[$get_col('unique_code')] = $data['unique_id'];
        }
        
        if ($has('serial_no')) {
            if (empty($data['sl_no']) || !is_numeric($data['sl_no'])) {
                $stmt_max = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM `$table` WHERE company_code = ?");
                $stmt_max->execute([$data['company_code']]);
                $res = $stmt_max->fetch(PDO::FETCH_ASSOC);
                $serial_no = ($res['max_s'] ?? 0) + 1;
            } else {
                $serial_no = (int)$data['sl_no'];
            }
            $insert_data[$get_col('serial_no')] = $serial_no;
        } else {
            $serial_no = 1;
        }

        if ($has('purbani_serial_number')) {
            if (empty($data['product_serial_number'])) {
                $purbani_serial_number = $data['company_code'] . '-' . $data['unique_id'] . '-' . $serial_no;
            } else {
                $purbani_serial_number = $data['product_serial_number'];
            }
            $insert_data[$get_col('purbani_serial_number')] = $purbani_serial_number;
        }

        if ($has('product_id')) {
            $insert_data[$get_col('product_id')] = $data['product_id'];
        }

        if ($has('item_name')) {
            $insert_data[$get_col('item_name')] = $data['item_name'];
        }

        if ($has('serial_number')) {
            $insert_data[$get_col('serial_number')] = $data['serial_number'];
        }

        if ($has('brand_model')) {
            $insert_data[$get_col('brand_model')] = $data['brand_model'];
        }

        if ($has('specification')) {
            $insert_data[$get_col('specification')] = $data['specification'];
        }

        if ($has('purchase_date')) {
            $insert_data[$get_col('purchase_date')] = empty($data['sr_date']) ? date('Y-m-d') : $data['sr_date'];
        }

        if ($has('purchase_from_vendor')) {
            $insert_data[$get_col('purchase_from_vendor')] = $data['purchase_from'];
        } elseif ($has('purchase_from')) {
            $insert_data[$get_col('purchase_from')] = $data['purchase_from'];
        }

        if ($has('replacement_warranty')) {
            $insert_data[$get_col('replacement_warranty')] = $data['replacement_warranty'];
        }
        if ($has('service_warranty')) {
            $insert_data[$get_col('service_warranty')] = $data['service_warranty'];
        }
        if ($has('warranty_period')) {
            $insert_data[$get_col('warranty_period')] = $data['replacement_warranty'];
        }

        if ($has('comments')) {
            $insert_data[$get_col('comments')] = $data['comments'];
        }

        if ($has('emp_id')) {
            $insert_data[$get_col('emp_id')] = $emp_id;
        }

        $status = empty($data['present_status']) ? 'In Stock' : $data['present_status'];
        if ($has('present_condition')) {
            $insert_data[$get_col('present_condition')] = $status;
        }

        // Validate employee ID against employee_info to prevent FK constraint failure
        $validated_emp_id = null;
        if (!empty($data['purchased_for_user_id'])) {
            $stmt_check = $pdo->prepare("SELECT emp_id FROM employee_info WHERE emp_id = ?");
            $stmt_check->execute([$data['purchased_for_user_id']]);
            if ($stmt_check->rowCount() > 0) {
                $validated_emp_id = (int)$data['purchased_for_user_id'];
            }
        }

        if ($has('purchased_for_user')) {
            $insert_data[$get_col('purchased_for_user')] = $data['purchase_for_user'];
        }
        if ($has('purchased_for_user_id')) {
            $insert_data[$get_col('purchased_for_user_id')] = $validated_emp_id;
        }
        if ($has('purchased_for_user_designation')) {
            $insert_data[$get_col('purchased_for_user_designation')] = $data['purchased_user_designation'];
        }
        if ($has('purchased_for_dept')) {
            $insert_data[$get_col('purchased_for_dept')] = $data['purchased_user_dept'];
        }

        if ($has('existing_user')) {
            $insert_data[$get_col('existing_user')] = $data['purchase_for_user'];
        }
        if ($has('existing_user_name')) {
            $insert_data[$get_col('existing_user_name')] = $data['purchase_for_user'];
        }
        if ($has('existing_user_id')) {
            $insert_data[$get_col('existing_user_id')] = $validated_emp_id;
        }
        if ($has('existing_user_designation')) {
            $insert_data[$get_col('existing_user_designation')] = $data['purchased_user_designation'];
        }
        if ($has('existing_dept')) {
            $insert_data[$get_col('existing_dept')] = $data['purchased_user_dept'];
        }
        if ($has('existing_company')) {
            $insert_data[$get_col('existing_company')] = $data['company_code'];
        }

        if ($has('delete_flag')) {
            $insert_data[$get_col('delete_flag')] = 0;
        }
        if ($has('transfer_flag')) {
            $insert_data[$get_col('transfer_flag')] = 0;
        }
        if ($has('scrap_flag')) {
            $insert_data[$get_col('scrap_flag')] = 0;
        }
        if ($has('h_w_replace_history')) {
            $insert_data[$get_col('h_w_replace_history')] = 'N/A';
        }

        $fields = array_keys($insert_data);
        $placeholders = array_map(fn($f) => ":$f", $fields);
        
        $sql = "INSERT INTO `$table` (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt_insert = $pdo->prepare($sql);
        
        $binds = [];
        foreach ($insert_data as $field => $val) {
            $binds[":$field"] = $val;
        }
        $stmt_insert->execute($binds);
    }
}

if (!function_exists('insert_binned_or_scrapped_record')) {
    function insert_binned_or_scrapped_record($pdo, $target_table, $item_data, $ignore = true) {
        unset($item_data['delete_flag'], $item_data['transfer_flag'], $item_data['scrap_flag']);
        if ($target_table !== 'scrap') {
            unset($item_data['location']);
        }
        $item_data = array_map(fn($value) => $value === null ? '' : $value, $item_data);

        static $table_columns_cache = [];
        if (!isset($table_columns_cache[$target_table])) {
            $stmt = $pdo->query("DESCRIBE `$target_table`");
            $table_columns_cache[$target_table] = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $filtered_data = array_intersect_key($item_data, $table_columns_cache[$target_table]);

        if (empty($filtered_data)) return false;

        $columns = array_keys($filtered_data);
        $placeholders = array_map(fn($col) => ":$col", $columns);
        $values = array_combine($placeholders, $filtered_data);

        $ignore_sql = $ignore ? "IGNORE " : "";
        $sql = "INSERT {$ignore_sql}INTO `$target_table` (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($values);
    }
}

if (!function_exists('record_stock_out_assignment')) {
    function record_stock_out_assignment($pdo, $product_id, $company_code, $emp_id = null, $remarks = 'Assigned via Category Entry Form') {
        if (!$product_id) return false;
        try {
            $out_date = date('Y-m-d');
            $emp_val = !empty($emp_id) ? (string)$emp_id : 'N/A';
            
            // 1. Insert into stock_out history table
            $stmt_out = $pdo->prepare("INSERT INTO stock_out (product_id, quantity, out_date, emp_id, remarks, company_code) VALUES (?, 1, ?, ?, ?, ?)");
            $stmt_out->execute([$product_id, $out_date, $emp_val, $remarks, $company_code]);

            // 2. Deduct from specific branch stock
            $stmt_b = $pdo->prepare("UPDATE branch_stocks SET current_stock = GREATEST(0, current_stock - 1) WHERE product_id = ? AND company_name = ?");
            $stmt_b->execute([$product_id, $company_code]);

            // 3. Deduct from master overall stock
            $stmt_m = $pdo->prepare("UPDATE products SET current_stock = GREATEST(0, current_stock - 1) WHERE id = ?");
            $stmt_m->execute([$product_id]);

            return true;
        } catch (Exception $e) {
            error_log("Error in record_stock_out_assignment: " . $e->getMessage());
            return false;
        }
    }
}
?>
