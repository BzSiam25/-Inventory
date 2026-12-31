<?php

/** Update only the signed-in account's editable profile fields. */
function inventory_update_own_profile(PDO $pdo, string $empId, string $role, array $input): array
{
    if (!in_array($role, ['super_admin', 'admin', 'moderator'], true)) {
        throw new RuntimeException('Profile editing is not available for this account.');
    }

    $name = trim((string) ($input['name'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $designation = trim((string) ($input['designation'] ?? ''));
    $department = trim((string) ($input['department'] ?? ''));
    $section = trim((string) ($input['section'] ?? ''));
    $length = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);

    if ($name === '') throw new InvalidArgumentException('Full name is required.');
    if ($length($name) > 255) throw new InvalidArgumentException('Full name must be 255 characters or fewer.');
    if ($length($email) > 255 || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        throw new InvalidArgumentException('Enter a valid email address no longer than 255 characters.');
    }
    if ($length($designation) > 100) throw new InvalidArgumentException('Designation must be 100 characters or fewer.');
    if ($length($department) > 100) throw new InvalidArgumentException('Department must be 100 characters or fewer.');
    if ($length($section) > 255) throw new InvalidArgumentException('Section must be 255 characters or fewer.');

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();

    try {
        $account = $pdo->prepare('SELECT id FROM admin WHERE emp_id = ? AND role = ? LIMIT 1 FOR UPDATE');
        $account->execute([$empId, $role]);
        $accountId = $account->fetchColumn();
        if ($accountId === false) throw new RuntimeException('Signed-in account was not found.');

        $employee = $pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id = ? LIMIT 1 FOR UPDATE');
        $employee->execute([$empId]);
        $hasEmployeeRecord = $employee->fetchColumn() !== false;

        $updateAccount = $pdo->prepare('UPDATE admin SET name = ?, designation = ?, department = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND emp_id = ? AND role = ?');
        $updateAccount->execute([
            $name,
            $designation !== '' ? $designation : null,
            $department !== '' ? $department : null,
            (int) $accountId,
            $empId,
            $role,
        ]);

        if ($hasEmployeeRecord) {
            $updateEmployee = $pdo->prepare('UPDATE employee_info SET name = ?, email = ?, designation = ?, department = ?, section = ? WHERE emp_id = ?');
            $updateEmployee->execute([
                $name,
                $email !== '' ? $email : null,
                $designation !== '' ? $designation : null,
                $department !== '' ? $department : null,
                $section !== '' ? $section : null,
                $empId,
            ]);
        }

        if ($ownsTransaction) $pdo->commit();
        return ['name' => $name, 'employee_record_updated' => $hasEmployeeRecord];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
