<?php
$file_path = 'C:/Users/User/asset/inventory/manage_employees.php';
$content = file_get_contents($file_path);

// 1. Manual Entry Processing
$search1 = "        \$company = trim(\$_POST['company'] ?? ''); // Map 'company' correctly

        if (!empty(\$emp_id) && !empty(\$name)) {
            try {
                \$stmt = \$pdo->prepare(\"INSERT INTO employee_info (emp_id, name, email, designation, department, company) VALUES (?, ?, ?, ?, ?, ?)\");
                \$stmt->execute([\$emp_id, \$name, \$email, \$designation, \$department, \$company]);";

$replace1 = "        \$company = trim(\$_POST['company'] ?? ''); // Map 'company' correctly
        \$date_of_joining = !empty(\$_POST['date_of_joining']) ? \$_POST['date_of_joining'] : null;

        if (!empty(\$emp_id) && !empty(\$name)) {
            try {
                \$stmt = \$pdo->prepare(\"INSERT INTO employee_info (emp_id, name, email, designation, department, company, date_of_joining) VALUES (?, ?, ?, ?, ?, ?, ?)\");
                \$stmt->execute([\$emp_id, \$name, \$email, \$designation, \$department, \$company, \$date_of_joining]);";
$content = str_replace($search1, $replace1, $content);

// 2. Excel Upload Processing SQL
$search2 = "                    INSERT INTO employee_info (emp_id, name, email, designation, department, company)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    name = VALUES(name), email = VALUES(email), designation = VALUES(designation), department = VALUES(department), company = VALUES(company)
                \");";
$replace2 = "                    INSERT INTO employee_info (emp_id, name, email, designation, department, company, date_of_joining)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    name = VALUES(name), email = VALUES(email), designation = VALUES(designation), department = VALUES(department), company = VALUES(company), date_of_joining = VALUES(date_of_joining)
                \");";
$content = str_replace($search2, $replace2, $content);

// 3. Excel Processing cell matching
$search3 = "                    // Expected columns: emp_id, name, email, designation, department, company
                    // Assuming columns map sequentially 0 to 5.
                    if (count(\$cells) < 1 || empty(\$cells[0])) continue; // Skip empty rows

                    \$emp_id_val = \$cells[0] ?? null;
                    \$name_val = \$cells[1] ?? null;
                    \$email_val = \$cells[2] ?? null;
                    \$designation_val = \$cells[3] ?? null;
                    \$dept_val = \$cells[4] ?? null;
                    \$company_val = \$cells[5] ?? null;

                    try {
                        \$insert_stmt->execute([\$emp_id_val, \$name_val, \$email_val, \$designation_val, \$dept_val, \$company_val]);";
$replace3 = "                    // Expected columns: emp_id, name, email, designation, department, company, date_of_joining
                    // Assuming columns map sequentially 0 to 6.
                    if (count(\$cells) < 1 || empty(\$cells[0])) continue; // Skip empty rows

                    \$emp_id_val = \$cells[0] ?? null;
                    \$name_val = \$cells[1] ?? null;
                    \$email_val = \$cells[2] ?? null;
                    \$designation_val = \$cells[3] ?? null;
                    \$dept_val = \$cells[4] ?? null;
                    \$company_val = \$cells[5] ?? null;
                    \$doj_val = \$cells[6] ?? null;
                    if(empty(\$doj_val)) \$doj_val = null;

                    try {
                        \$insert_stmt->execute([\$emp_id_val, \$name_val, \$email_val, \$designation_val, \$dept_val, \$company_val, \$doj_val]);";
$content = str_replace($search3, $replace3, $content);

// 4. Form HTML - Manual Entry
$search4 = "                        <div class=\"col-md-6\">
                            <label class=\"form-label\">Company (Factory)</label>
                            <input type=\"text\" name=\"company\" class=\"form-control\" placeholder=\"e.g. PFL\" required>
                        </div>
                        <div class=\"col-12 mt-4\">";
$replace4 = "                        <div class=\"col-md-6\">
                            <label class=\"form-label\">Company (Factory)</label>
                            <input type=\"text\" name=\"company\" class=\"form-control\" placeholder=\"e.g. PFL\" required>
                        </div>
                        <div class=\"col-md-6\">
                            <label class=\"form-label\">Date of Joining</label>
                            <input type=\"date\" name=\"date_of_joining\" class=\"form-control\">
                        </div>
                        <div class=\"col-12 mt-4\">";
$content = str_replace($search4, $replace4, $content);

// 5. Form HTML - Excel Input Label
$search5 = "Expected columns: Emp ID, Name, Email, Designation, Department, Company.</small>";
$replace5 = "Expected columns: Emp ID, Name, Email, Designation, Department, Company, Date of Joining.</small>";
$content = str_replace($search5, $replace5, $content);

// 6. Table Headers
$search6 = "                            <th>Company</th>
                            <?php if (\$is_admin): ?>";
$replace6 = "                            <th>Company</th>
                            <th>Date of Joining</th>
                            <?php if (\$is_admin): ?>";
$content = str_replace($search6, $replace6, $content);

// 7. Table Rows
$search7 = "                                    <td><?= htmlspecialchars(\$emp['company'] ?? '') ?></td>
                                    <?php if (\$is_admin): ?>";
$replace7 = "                                    <td><?= htmlspecialchars(\$emp['company'] ?? '') ?></td>
                                    <td><?= htmlspecialchars(!empty(\$emp['date_of_joining']) ? date('d M Y', strtotime(\$emp['date_of_joining'])) : 'N/A') ?></td>
                                    <?php if (\$is_admin): ?>";
$content = str_replace($search7, $replace7, $content);

// 8. Empty state
$search8 = "<td colspan=\"<?= \$is_admin ? '7' : '6' ?>\" class=\"text-center py-4 text-muted\">No records found in the database.</td>";
$replace8 = "<td colspan=\"<?= \$is_admin ? '8' : '7' ?>\" class=\"text-center py-4 text-muted\">No records found in the database.</td>";
$content = str_replace($search8, $replace8, $content);

file_put_contents($file_path, $content);
echo "Done replacing content!";
?>
