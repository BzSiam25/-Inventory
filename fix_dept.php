<?php
$file = 'C:/Users/User/asset/inventory/user_history.php';
$content = file_get_contents($file);

$search = '$dept_stmt = $pdo->query("SELECT DISTINCT department FROM user_history WHERE department IS NOT NULL AND department != \'\' ORDER BY department ASC");';
$replace = '$dept_stmt = $pdo->query("
    SELECT DISTINCT department FROM (
        SELECT department FROM employee_info WHERE department IS NOT NULL AND department != \'\'
        UNION
        SELECT department FROM user_history WHERE department IS NOT NULL AND department != \'\'
    ) as all_depts ORDER BY department ASC
");';

$content = str_replace($search, $replace, $content);
file_put_contents($file, $content);
echo "Done";
?>
