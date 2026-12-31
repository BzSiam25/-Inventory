<?php

require_once __DIR__ . '/qa/database.php';
require_once dirname(__DIR__) . '/profile_self_edit_helper.php';

function profile_self_edit_check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$pdo = inventory_qa_connection();
$pdo->beginTransaction();
try {
    $fixtures = [];
    foreach (['super_admin', 'admin', 'moderator'] as $role) {
        do {
            $empId = (string) random_int(800000000, 899999999);
            $exists = $pdo->prepare('SELECT 1 FROM employee_info WHERE emp_id = ?');
            $exists->execute([$empId]);
        } while ($exists->fetchColumn() !== false);

        $name = 'QA Profile ' . $role;
        $pdo->prepare('INSERT INTO employee_info (emp_id,name,email,company,designation,department,section,date_of_joining) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$empId, $name, 'before-' . $empId . '@example.test', 'HO', 'Before Role', 'Before Department', 'Before Section', '2020-01-01']);
        $pdo->prepare('INSERT INTO admin (emp_id,name,password,role,factory_name,designation,department) VALUES (?,?,?,?,?,?,?)')
            ->execute([$empId, $name, 'qa-test-only', $role, 'HO', 'Before Role', 'Before Department']);
        $fixtures[$role] = ['emp_id' => $empId, 'name' => $name];
    }

    foreach ($fixtures as $role => $fixture) {
        $name = 'Updated ' . $role;
        $result = inventory_update_own_profile($pdo, $fixture['emp_id'], $role, [
            'name' => $name,
            'email' => 'updated-' . $fixture['emp_id'] . '@example.test',
            'designation' => 'Updated Officer',
            'department' => 'Updated Department',
            'section' => 'Updated Section',
        ]);
        profile_self_edit_check($result['employee_record_updated'] === true, $role . ' employee record was not updated.');

        $account = $pdo->prepare('SELECT name,role,factory_name,designation,department FROM admin WHERE emp_id=? AND role=?');
        $account->execute([$fixture['emp_id'], $role]);
        $account = $account->fetch(PDO::FETCH_ASSOC);
        $employee = $pdo->prepare('SELECT name,email,designation,department,section,date_of_joining FROM employee_info WHERE emp_id=?');
        $employee->execute([$fixture['emp_id']]);
        $employee = $employee->fetch(PDO::FETCH_ASSOC);
        profile_self_edit_check($account['name'] === $name && $employee['name'] === $name, $role . ' name did not stay in sync.');
        profile_self_edit_check($account['designation'] === 'Updated Officer' && $account['department'] === 'Updated Department', $role . ' account employment fields were not saved.');
        profile_self_edit_check($employee['email'] === 'updated-' . $fixture['emp_id'] . '@example.test' && $employee['section'] === 'Updated Section', $role . ' employee contact fields were not saved.');
        profile_self_edit_check($account['role'] === $role && $account['factory_name'] === 'HO' && $employee['date_of_joining'] === '2020-01-01', $role . ' protected account fields changed.');
    }

    $moderatorId = $fixtures['moderator']['emp_id'];
    $rejected = false;
    try {
        inventory_update_own_profile($pdo, $moderatorId, 'viewer', ['name' => 'Blocked', 'email' => '', 'designation' => '', 'department' => '', 'section' => '']);
    } catch (RuntimeException $error) {
        $rejected = true;
    }
    profile_self_edit_check($rejected, 'Unsupported role was allowed to edit a profile.');

    $rejected = false;
    try {
        inventory_update_own_profile($pdo, $moderatorId, 'admin', ['name' => 'Blocked', 'email' => '', 'designation' => '', 'department' => '', 'section' => '']);
    } catch (RuntimeException $error) {
        $rejected = true;
    }
    profile_self_edit_check($rejected, 'A mismatched role/account pair was allowed to edit a profile.');

    $rejected = false;
    try {
        inventory_update_own_profile($pdo, $moderatorId, 'moderator', ['name' => 'Invalid Email', 'email' => 'not-an-email', 'designation' => '', 'department' => '', 'section' => '']);
    } catch (InvalidArgumentException $error) {
        $rejected = true;
    }
    profile_self_edit_check($rejected, 'Invalid email was accepted.');

    echo "PASS: Super Admin, Company Admin and Moderator can update only their own profile; role, company and joining date remain protected; invalid inputs and role mismatches are rejected.\n";
} finally {
    $pdo->rollBack();
}
