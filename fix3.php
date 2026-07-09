<?php
$file_path = 'C:/Users/User/asset/inventory/list.php';
$content = file_get_contents($file_path);

$replacement = '<?php echo isset($item["updated_at"]) ? date("d M Y, h:i A", strtotime($item["updated_at"])) : "N/A"; ?>';

$content = str_replace(">Just now<", ">$replacement<", $content);

file_put_contents($file_path, $content);
echo "Done!";
?>
