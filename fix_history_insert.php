<?php
$file_path = 'C:/Users/User/asset/inventory/resign.php';
$content = file_get_contents($file_path);

$search_query = 'INSERT INTO user_history (emp_id, emp_name, designation, department, resign_date, last_working_date, device_category, purbani_serial_number, original_prd_serial_number) VALUES (:emp_id, :emp_name, :designation, :department, :resign_date, :last_working_date, :device_category, :purbani_serial_number, :original_prd_serial_number)';
$replace_query = 'INSERT INTO user_history (emp_id, emp_name, designation, department, resign_date, last_working_date, device_category, purbani_serial_number, original_prd_serial_number, return_status, item_condition) VALUES (:emp_id, :emp_name, :designation, :department, :resign_date, :last_working_date, :device_category, :purbani_serial_number, :original_prd_serial_number, :return_status, :item_condition)';

$search_execute = "':original_prd_serial_number' => \$item['original_serial'] ?? 'N/A'\n                    ]);";
$replace_execute = "':original_prd_serial_number' => \$item['original_serial'] ?? 'N/A',\n                        ':return_status' => \$r_status,\n                        ':item_condition' => \$i_condition\n                    ]);";

$content = str_replace($search_query, $replace_query, $content);
$content = str_replace($search_execute, $replace_execute, $content);

file_put_contents($file_path, $content);
echo "Updated resign.php";
?>
