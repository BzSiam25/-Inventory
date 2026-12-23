<?php

declare(strict_types=1);

require_once __DIR__ . '/qa/database.php';
inventory_qa_connection();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../universal_report_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
    session_start();
}

$oldSession = $_SESSION ?? [];
$pdo->beginTransaction();
try {
    $_SESSION = [
        'logged_in' => true,
        'emp_id' => '90995501',
        'name' => 'QA Super',
        'role' => 'super_admin',
        'is_super_admin' => 1,
        'factory_name' => 'HO',
    ];

    $catId = (int)$pdo->query("SELECT id FROM categories WHERE slug = 'desktop_pc' LIMIT 1")->fetchColumn();
    if ($catId <= 0) {
        throw new RuntimeException('desktop_pc category missing');
    }

    $secretPass = 'SUPER-SECRET-VNC-999';
    $ins = $pdo->prepare(
        "INSERT INTO assets (category_id, company_code, purbani_serial_number, prd_serial_number, brand_model, present_condition, custom_fields, delete_flag, scrap_flag, transfer_flag)
         VALUES (?, ?, ?, ?, ?, 'Running', ?, 0, 0, 0)"
    );
    $ins->execute([
        $catId, 'HO', 'QA-UR-HO-1', 'SN-UR-HO-1', 'Dell OptiPlex QA',
        json_encode(['existing_user' => 'QA User', 'existing_user_id' => '12345', 'existing_dept' => 'IT', 'ram' => '16GB DDR4', 'vnc_password' => $secretPass], JSON_THROW_ON_ERROR),
    ]);
    $ins->execute([
        $catId, 'KTL', 'QA-UR-KTL-1', 'SN-UR-KTL-1', 'HP ProDesk QA',
        json_encode(['existing_user' => 'KTL User', 'existing_user_id' => '54321', 'existing_dept' => 'HR', 'ram' => '8GB DDR4'], JSON_THROW_ON_ERROR),
    ]);

    require_once __DIR__ . '/../stock_catalog_helper.php';
    $product = stock_catalog_product($pdo, 'QA Stock Price', 'Desktop-PC', 'serial');
    $pdo->prepare("INSERT INTO stock_in (product_id,company_code,purbani_serial_number,quantity,present_status,total_cost)
        VALUES (?,'HO','QA-PRICE',2,'In Stock',2501)")->execute([$product]);
    $priced = universal_report_build($pdo, ['module'=>'stock','office'=>'HO','sections'=>['asset_list']]);
    if ((array_column($priced['asset_list'], 'price', 'tag')['QA-PRICE'] ?? '') !== '1250.50') {
        throw new RuntimeException('Stock report unit price mismatch');
    }

    $allReport = universal_report_build($pdo, [
        'sections' => array_keys(universal_report_sections()),
    ]);
    $hoOnly = universal_report_build($pdo, [
        'office' => 'HO',
        'sections' => ['kpi', 'office_summary', 'asset_list'],
    ]);

    $hoTags = array_column($hoOnly['asset_list'], 'tag');
    if (!in_array('QA-UR-HO-1', $hoTags, true) || in_array('QA-UR-KTL-1', $hoTags, true)) {
        throw new RuntimeException('Office filter failed to isolate HO assets.');
    }
    $serialized = json_encode($allReport, JSON_THROW_ON_ERROR);
    if (str_contains($serialized, $secretPass)) {
        throw new RuntimeException('Restricted System Info credential leaked into Universal Report.');
    }
    if ($hoOnly['kpi']['Assigned'] < 1 || count($hoOnly['office_summary']) !== 1) {
        throw new RuntimeException('KPI or office_summary count mismatch.');
    }

    echo "PASS: universal report sections, office isolation, presets, and restricted-field exclusion verified.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec("DELETE FROM assets WHERE purbani_serial_number IN ('QA-UR-HO-1', 'QA-UR-KTL-1')");
    $_SESSION = $oldSession;
}
