<?php
$file_path = 'C:/Users/User/asset/inventory/list.php';
$content = file_get_contents($file_path);
$content = str_replace("\$items = \$stmt->fetchAll(PDO::FETCH_ASSOC);", "\$items = \$stmt->fetchAll(PDO::FETCH_ASSOC); if(!\$items) { echo 'ERROR: ' . print_r(\$stmt->errorInfo(), true); }", $content);
file_put_contents($file_path, $content);
?>
