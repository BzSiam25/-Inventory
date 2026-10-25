<?php
$file_path = 'C:/Users/User/asset/inventory/list.php';
$content = file_get_contents($file_path);

$content = str_replace("        <?php else: ?>\n\n            <?php\n            // Logic for calculating pagination metrics if in view/edit mode", "        <?php endif; ?>\n\n            <?php\n            // Logic for calculating pagination metrics if in view/edit mode", $content);

file_put_contents($file_path, $content);
echo "Done!";
?>
