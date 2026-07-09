<?php
$file_path = 'C:/Users/User/asset/inventory/resign.php';
$content = file_get_contents($file_path);

$start = strpos($content, '<!-- STEPPER -->');
$end = strpos($content, '<!-- SEARCH SECTION -->');

if ($start !== false && $end !== false) {
    $content = substr_replace($content, '', $start, $end - $start);
    file_put_contents($file_path, $content);
    echo "Stepper removed!";
} else {
    echo "Could not find stepper markers.";
}
?>
