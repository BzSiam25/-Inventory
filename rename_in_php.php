<?php
$file = 'C:/Users/user/inventory/inventory/server.php';
$content = file_get_contents($file);

// Replace serial_number with prd_serial_number where it's not preceded by purbani_
$content = preg_replace('/(?<!purbani_)serial_number/', 'prd_serial_number', $content);

file_put_contents($file, $content);
echo "Replaced serial_number with prd_serial_number in server.php\n";
?>