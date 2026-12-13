<?php

function product_beneficiary_rows(?string $json): array
{
    return json_decode($json ?? '[]', true, 512, JSON_THROW_ON_ERROR);
}

function product_beneficiaries_for(PDO $pdo, string $requisition): array
{
    $query = $pdo->prepare('SELECT beneficiaries_json FROM product_requisition WHERE requisition_id = ?');
    $query->execute([$requisition]);
    $json = $query->fetchColumn();
    return $json === false ? [] : product_beneficiary_rows($json);
}

function product_beneficiaries_by_requisition(PDO $pdo): array
{
    $byRequisition = [];
    $query = $pdo->query('SELECT requisition_id, beneficiaries_json FROM product_requisition WHERE beneficiaries_json IS NOT NULL');
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $byRequisition[$row['requisition_id']] = product_beneficiary_rows($row['beneficiaries_json']);
    }
    return $byRequisition;
}

function save_product_beneficiaries(PDO $pdo, string $requisition, array $people): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Beneficiary changes require a transaction.');
    $parent = $pdo->prepare('SELECT beneficiaries_json FROM product_requisition WHERE requisition_id = ? FOR UPDATE');
    $parent->execute([$requisition]);
    $json = $parent->fetchColumn();
    if ($json === false) throw new RuntimeException('Product requisition unavailable.');

    $employeeRef = $pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id = ?');
    $updates = [];
    foreach ($people as $person) {
        $id = (string)$person['emp_id'];
        if (isset($updates[$id])) throw new InvalidArgumentException('Duplicate beneficiary.');
        $data = [
            'employee_status' => $person['status'], 'employee_join_date' => $person['join_date'],
            'beneficiary_emp_id' => $id, 'beneficiary_name' => $person['name'],
            'beneficiary_designation' => $person['designation'], 'beneficiary_dept' => $person['dept'],
            'beneficiary_section' => $person['section'],
        ];
        if (preg_match('/^[0-9]{1,9}$/D', $id)) {
            $employeeRef->execute([$id]);
            $ref = $employeeRef->fetchColumn();
            if ($ref !== false) $data['employee_ref'] = (int)$ref;
        }
        $updates[$id] = $data;
    }

    $saved = [];
    foreach (product_beneficiary_rows($json) as $old) {
        $id = $old['beneficiary_emp_id'];
        if (!isset($updates[$id])) continue;
        $saved[] = array_replace($old, $updates[$id]);
        unset($updates[$id]);
    }
    $write = $pdo->prepare('UPDATE product_requisition SET beneficiaries_json = ? WHERE requisition_id = ?');
    $write->execute([json_encode(array_merge($saved, array_values($updates)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $requisition]);
}

function requisition_beneficiary_list_sql(string $alias): string
{
    return "JSON_TABLE(COALESCE($alias.beneficiaries_json, '[]'), '$[*]' COLUMNS (
        position FOR ORDINALITY,
        beneficiary_emp_id VARCHAR(50) PATH '$.beneficiary_emp_id',
        beneficiary_name VARCHAR(150) PATH '$.beneficiary_name',
        beneficiary_designation VARCHAR(100) PATH '$.beneficiary_designation',
        beneficiary_dept VARCHAR(100) PATH '$.beneficiary_dept',
        beneficiary_section VARCHAR(100) PATH '$.beneficiary_section'
    ))";
}
