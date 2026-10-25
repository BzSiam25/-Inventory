<?php
$file_path = 'C:/Users/User/asset/inventory/user_history.php';
$content = file_get_contents($file_path);

// Update table headers
$search_headers = '<thead><tr><th>Cleared Date</th><th>Emp ID</th><th>Name</th><th>Designation</th><th>Dept</th><th>Resign Date</th><th>Last Day</th><th>Device</th><th>Purbani Serial</th></tr></thead>';
$replace_headers = '<thead><tr><th>Cleared Date</th><th>Emp ID</th><th>Name</th><th>Designation</th><th>Dept</th><th>Device</th><th>Purbani Serial</th><th>Return Status</th><th>Condition</th></tr></thead>';

// Update table cells
$search_cells = '<td class="text-danger"><?= !empty($row[\'resign_date\']) ? date(\'d M Y\', strtotime($row[\'resign_date\'])) : \'N/A\' ?></td>
                                <td class="text-danger"><?= !empty($row[\'last_working_date\']) ? date(\'d M Y\', strtotime($row[\'last_working_date\'])) : \'N/A\' ?></td>
                                <td><span class="badge bg-info text-dark"><?= strtoupper(htmlspecialchars($row[\'device_category\'])) ?></span></td>
                                <td class="text-primary fw-bold"><?= htmlspecialchars($row[\'purbani_serial_number\']) ?></td>';

$replace_cells = '<td><span class="badge bg-info text-dark"><?= strtoupper(htmlspecialchars($row[\'device_category\'])) ?></span></td>
                                <td class="text-primary fw-bold"><?= htmlspecialchars($row[\'purbani_serial_number\']) ?></td>
                                <td>
                                    <?php 
                                        $status = $row[\'return_status\'] ?? \'Unknown\';
                                        $bg = \'bg-secondary\';
                                        if ($status === \'Returned to IT\') $bg = \'bg-success\';
                                        elseif ($status === \'Returned to HR\') $bg = \'bg-primary\';
                                        elseif ($status === \'Missing\') $bg = \'bg-danger\';
                                        elseif ($status === \'Pending\') $bg = \'bg-warning text-dark\';
                                        echo "<span class=\"badge $bg\">" . htmlspecialchars($status) . "</span>";
                                    ?>
                                </td>
                                <td>
                                    <?php 
                                        $cond = $row[\'item_condition\'] ?? \'Unknown\';
                                        $bg = \'bg-secondary\';
                                        if ($cond === \'Good\') $bg = \'bg-success\';
                                        elseif ($cond === \'Minor Wear\') $bg = \'bg-warning text-dark\';
                                        elseif ($cond === \'Damaged\') $bg = \'bg-danger\';
                                        elseif ($cond === \'Scrap\') $bg = \'bg-dark\';
                                        echo "<span class=\"badge $bg\">" . htmlspecialchars($cond) . "</span>";
                                    ?>
                                </td>';

$content = str_replace($search_headers, $replace_headers, $content);
$content = str_replace($search_cells, $replace_cells, $content);
$content = str_replace('<td colspan="9"', '<td colspan="9"', $content); // Number of cols remains 9

file_put_contents($file_path, $content);
echo "Updated user_history.php";
?>
