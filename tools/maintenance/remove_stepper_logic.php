<?php
$file_path = 'C:/Users/User/asset/inventory/resign.php';
$content = file_get_contents($file_path);

// 1. Remove the approve_manager/hr logic
$search1 = "} elseif (isset(\$_POST['action']) && in_array(\$_POST['action'], ['approve_manager', 'approve_hr'])) {";
$start1 = strpos($content, $search1);
if ($start1 !== false) {
    // Find the end of this block
    // We know it ends right before "// Calculate Stats"
    $end1 = strpos($content, "// Calculate Stats", $start1);
    if ($end1 !== false) {
        $content = substr_replace($content, "}\n\n", $start1, $end1 - $start1);
    }
}

// 2. Remove the clearance_status insert
$search2 = '$pdo->prepare("INSERT INTO clearance_status (emp_id, current_step) VALUES (?, 3) ON DUPLICATE KEY UPDATE current_step = 3")->execute([$searched_emp_id]);
        $current_step = 3;';
$content = str_replace($search2, '', $content);

// 3. Remove the Stepper HTML entirely
$search_stepper_start = '<?php if (!empty($searched_emp_id)): ?>
        <!-- STEPPER -->';
$search_stepper_end = '<!-- SEARCH SECTION -->';

$start3 = strpos($content, $search_stepper_start);
$end3 = strpos($content, $search_stepper_end, $start3);
if ($start3 !== false && $end3 !== false) {
    $content = substr_replace($content, '', $start3, $end3 - $start3);
}

// 4. Remove stepper CSS if present
$search_css_start = '/* Stepper */';
$search_css_end = '/* Search Section */';
$start4 = strpos($content, $search_css_start);
$end4 = strpos($content, $search_css_end, $start4);
if ($start4 !== false && $end4 !== false) {
    $content = substr_replace($content, '', $start4, $end4 - $start4);
}

file_put_contents($file_path, $content);
echo "Cleanup done.";
?>
