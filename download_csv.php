<?php
require 'config.php'; // Include database connection

if (isset($_GET['category']) && isset($_GET['short_code'])) {
    $category = htmlspecialchars($_GET['category']);
    $short_code = htmlspecialchars($_GET['short_code']);

    $company_code = $short_code;
    $table_name = get_table_for_category($pdo, $category);

    try {
        // Check if there's a search term
        $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

        if (($_GET['asset_view_filter'] ?? '') === '1' && $table_name !== 'scrap'
            && preg_match('/^[a-z0-9_]+$/D', $table_name) && asset_ledger_fields($table_name)) {
            $value = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
            [$where, $params] = asset_category_record_filter($table_name, $company_code, $value, '',
                asset_category_view_visibility($table_name), asset_category_selected_id($_GET));
            $stmt = $pdo->prepare("SELECT * FROM `$table_name`$where ORDER BY serial_no, id");
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
        } elseif ($table_name === 'scrap') {
            if ($search) {
                $clean_search = urldecode(trim($search));
                $stmt = $pdo->prepare("SELECT * FROM scrap WHERE (company_code = :company_code OR location = :company_code) AND (purbani_serial_number LIKE :search OR serial_no LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search_like OR existing_user LIKE :search_like) ORDER BY serial_no");
                $stmt->bindValue(':search', "%$clean_search%", PDO::PARAM_STR);
                $stmt->bindValue(':search_like', "%$clean_search%", PDO::PARAM_STR);
                $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM scrap WHERE (company_code = :company_code OR location = :company_code) ORDER BY serial_no");
                $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
            }
        } elseif ($search) {
            $clean_search = urldecode(trim($search));
            if ($table_name === 'printer') {
                $where_clause = " WHERE ((purbani_serial_number = :search 
                            OR prd_serial_number = :search 
                            OR existing_user = :search 
                            OR CAST(existing_user_id AS CHAR) = :search 
                            OR assigned_department = :search 
                            OR existing_dept = :search) 
                   AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code))";
            } else {
                $where_clause = " WHERE ((purbani_serial_number = :search 
                            OR existing_user_id = :search 
                            OR purchased_for_user_id = :search 
                            OR serial_no = :search
                            OR prd_serial_number = :search 
                            OR brand_model = :search) 
                   AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code))";
            }
            
            $stmt = $pdo->prepare("SELECT * FROM `$table_name` $where_clause");
            $stmt->bindValue(':search', $clean_search, PDO::PARAM_STR);
            $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        } else {
            // Fixed query without search term but considering company_code filter
            $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
            WHERE ((company_code = :company_code AND delete_flag = 0 AND transfer_flag = 0) 
            OR (location = :company_code AND delete_flag = 0)) ORDER BY serial_no");
            $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        }

        // Execute the query
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Remove unwanted columns (delete_flag, transfer_flag, location)
        foreach ($items as $key => $item) {
            unset($items[$key]['delete_flag']);
            unset($items[$key]['transfer_flag']);
            unset($items[$key]['location']);
            unset($items[$key]['scrap_flag']);
            unset($items[$key]['created_at']);
            unset($items[$key]['updated_at']);
        }

        // Set CSV headers
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="all_data.csv"');

        $output = fopen('php://output', 'w');

        // UTF-8 BOM so Excel opens Bangla/Unicode text correctly
        fwrite($output, "\xEF\xBB\xBF");

        // Add CSV headers
        $ledger = asset_ledger_fields($table_name);
        if (!empty($items) || $ledger) {
            $restricted = asset_ledger_system_fields($table_name);
            $keys = array_keys(asset_ledger_public_item($table_name, $items[0] ?? []));
            $keys = asset_ledger_order($table_name, array_merge($keys, array_keys($ledger)));
            fputcsv($output, array_map(static fn(string $key): string => $ledger[$key] ?? $key, $keys));
            foreach ($items as $row) {
                fputcsv($output, array_map(static fn(string $key): string => isset($restricted[$key]) ? 'Restricted'
                    : asset_ledger_value($row, $key, $ledger[$key] ?? $key), $keys));
            }
        }

        fclose($output);
        exit;
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage();
    }
} else {
    echo "Invalid request";
}
