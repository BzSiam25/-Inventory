<?php
if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';

function asset_category_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$token = strtoupper(bin2hex(random_bytes(5)));
$employeeId = (string) random_int(92000000, 92999999);
$employeeName = 'Search Fixture ' . $token;
$category = 'rename_test_' . strtolower($token);
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO employee_info (emp_id, name, company) VALUES (?, ?, 'HO')")
        ->execute([$employeeId, $employeeName]);
    $assets = $pdo->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, brand_model,
        serial_no, present_condition, custom_fields, scrap_flag) VALUES (?, ?, ?, ?, 1, 'Running', ?, ?)");
    $categories = $pdo->query("SELECT id, slug FROM categories WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($categories as $index => $row) {
        $table = get_table_for_category($pdo, $row['slug']);
        $tag = "HO-QA-$token-$index";
        $otherTag = "KTL-QA-$token-$index";
        $assets->execute([$row['id'], 'HO', $tag, 'Fixture 100% Genuine', json_encode(['purchase_for' => $employeeName]), 0]);
        $assets->execute([$row['id'], 'KTL', $otherTag, 'Fixture', json_encode(['user_id' => $employeeId, 'existing_user_name' => $employeeName]), 0]);
        $assets->execute([$row['id'], 'HO', "$tag-S", 'Fixture', json_encode(['purchase_for' => $employeeName]), 1]);
        foreach ([[$employeeId, 'HO', $tag], [$token, 'HO', $tag], [$employeeId, 'KTL', $otherTag],
            [substr($employeeId, -4), 'KTL', $otherTag], [substr($tag, 3), 'HO', $tag],
            ['100%', 'HO', $tag], ['', 'HO', $tag]] as [$query, $office, $expected]) {
            [$items, $count, $pages] = asset_category_view_records(
                $pdo, $table, $office, $query, 1, 20
            );
            asset_category_check($count === 1 && $pages === 1 && array_column($items, 'purbani_serial_number') === [$expected],
                "Unexpected employee or Asset Tag results in $table / $office.");
        }

        $serial = "HW-$token-$index";
        $assetId = (string) $pdo->query("SELECT id FROM assets WHERE purbani_serial_number = " . $pdo->quote($tag))->fetchColumn();
        $pdo->prepare('UPDATE assets SET prd_serial_number = ? WHERE id = ?')->execute([$serial, $assetId]);
        $secondTag = "$tag-2";
        $assets->execute([$row['id'], 'HO', $secondTag, 'Second fixture', json_encode(['purchase_for' => $employeeName]), 0]);
        foreach ([$tag => [$tag, $secondTag], $serial => [$tag], $token => [$tag, $secondTag],
            substr($employeeId, -4) => [$tag, $secondTag], 'Genuine' => [],
            // Names stored in custom fields must match regardless of letter case and dots.
            strtolower("search. fixture $token") => [$tag, $secondTag]] as $query => $expected) {
            [$items] = asset_category_view_records($pdo, $table, 'HO', (string) $query, 1, 20, '', '', null, true);
            asset_category_check(array_column($items, 'purbani_serial_number') === $expected,
                "Unexpected search suggestions in $table for $query.");
        }
        [$suggested] = asset_category_view_records($pdo, $table, 'HO', $token, 1, 20, '', '', null, true);
        asset_category_check(asset_category_suggestion_users($pdo, 'HO', $suggested) === [$employeeName, $employeeName],
            "Suggestions did not name the assigned employee in $table.");
        [$selected, $count] = asset_category_view_records($pdo, $table, 'HO', $tag, 1, 20, '', '', $assetId);
        asset_category_check($count === 1 && array_column($selected, 'purbani_serial_number') === [$tag],
            "Selection did not isolate the asset in $table.");
        [, $outOfScope] = asset_category_view_records($pdo, $table, 'KTL', $tag, 1, 20, '', '', $assetId);
        asset_category_check($outOfScope === 0, "Selection escaped the company in $table.");
    }
} finally {
    $pdo->rollBack();
}

try {
    asset_save_column_label($pdo, $category, 'HO', 'specification', 'Device details');
    asset_save_column_label($pdo, $category, 'HO', 'specification', 'Device <details>');
    asset_category_check(asset_column_labels($pdo, $category, 'HO') === ['specification' => 'Device <details>'], 'Column label did not persist.');
    asset_category_check(asset_column_labels($pdo, $category, 'KTL') === [], 'Column label escaped the selected office.');
    asset_category_check(asset_column_label_html(asset_column_labels($pdo, $category, 'HO'), 'specification', 'Specification') === 'Device &lt;details&gt;',
        'The display label was not escaped.');
} finally {
    $pdo->prepare('DELETE FROM asset_column_labels WHERE category_slug = ? AND company_code = ?')->execute([$category, 'HO']);
}
echo 'PASS: four-field suggestions with employee names, case-insensitive name search, exact selection, office scope and saved column labels across ' . count($categories) . " categories.\n";
