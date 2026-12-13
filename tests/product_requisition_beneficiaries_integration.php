<?php
if (PHP_SAPI !== 'cli') exit;

require __DIR__ . '/qa/database.php';
$pdo = inventory_qa_connection();
require __DIR__ . '/../requisition_receiving_helper.php';
ensure_requisition_receiving_schema($pdo);
$pdo->beginTransaction();
try {
    $req = 'QA-PEOPLE-' . bin2hex(random_bytes(5));
    $pdo->prepare("INSERT INTO product_requisition (requisition_id, company_name) VALUES (?, 'HO')")->execute([$req]);
    $pdo->prepare("INSERT INTO requisition_items (requisition_id, item_name, requested_qty) VALUES (?, 'Laptop', 2)")->execute([$req]);
    $people = [
        ['emp_id' => '001', 'name' => 'First, Person', 'status' => 'Existing', 'join_date' => '2020-01-01',
            'designation' => 'Officer', 'dept' => 'IT', 'section' => 'Support'],
        ['emp_id' => '002', 'name' => 'Second Person', 'status' => 'New', 'join_date' => null,
            'designation' => 'Manager', 'dept' => 'Finance', 'section' => 'Accounts'],
    ];
    save_product_beneficiaries($pdo, $req, $people);
    $receiving = get_product_requisition_receiving_data($pdo, $req);
    if (array_column($receiving['beneficiaries'], 'beneficiary_emp_id') !== ['001', '002']
        || $receiving['requisition']['beneficiary_name'] !== 'First, Person, Second Person'
        || (int)$receiving['items'][0]['requested_qty'] !== 2) {
        throw new RuntimeException('Receiving did not preserve ordered beneficiaries and item quantity.');
    }
    $search = $pdo->prepare('SELECT b.beneficiary_name FROM product_requisition pr JOIN '
        . requisition_beneficiary_list_sql('pr') . ' b ON b.beneficiary_emp_id = ? WHERE pr.requisition_id = ?');
    $search->execute(['002', $req]);
    if ($search->fetchColumn() !== 'Second Person') throw new RuntimeException('Search missed the second beneficiary.');

    $people[1]['name'] = 'Updated Person';
    save_product_beneficiaries($pdo, $req, [$people[1]]);
    if (array_column(product_beneficiaries_for($pdo, $req), 'beneficiary_name') !== ['Updated Person']) {
        throw new RuntimeException('Editing did not replace the saved beneficiaries.');
    }
    echo "PASS: product beneficiary creation, exact employee search, receiving and editing.\n";
} finally {
    $pdo->rollBack();
}
