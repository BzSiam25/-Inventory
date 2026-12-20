<?php
require_once __DIR__.'/employee_lookup_helper.php';

function inventory_assert_moderator_target($pdo, string $employee, string $company, string $role, string $userId, array $permissions): ?array {
    if (is_super_admin()) return null;
    if (!is_company_admin() || employee_company_code($company)!==employee_company_code(get_user_company()) || $role!=='moderator') {
        throw new RuntimeException('You can manage moderators in your own company only.');
    }
    foreach ($permissions as $module) if (!inventory_can_module($pdo,$module)) {
        throw new RuntimeException('You cannot grant a module that is not available to your account.');
    }
    if ($pdo->isSuperAdminEmployee($employee))throw new RuntimeException('Super Admin identities cannot be assigned a company account.');
    if ($employee===(string)($_SESSION['emp_id']??'')) throw new RuntimeException('You cannot change your own administrator account here.');
    // Check both submitted identifiers; changing an employee ID must not overwrite an administrator.
    $q=$pdo->prepare('SELECT id,emp_id,role,factory_name FROM admin WHERE super_identity=0 AND (emp_id=? OR id=?) FOR UPDATE');
    $q->execute([$employee,$userId?:0]);
    $foundId=false;
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $target) {
        if ($target['role']!=='moderator' || employee_company_code($target['factory_name'])!==employee_company_code(get_user_company())) {
            throw new RuntimeException('Only moderators in your company can be changed.');
        }
        if ($userId && (string)$target['id']===$userId) {
            $foundId=true;
            if ((string)$target['emp_id']!==$employee) throw new RuntimeException('The employee ID of an existing account cannot be changed.');
        }
    }
    if ($userId && !$foundId) throw new RuntimeException('Moderator not found in your company.');
    return find_company_employee($pdo,get_user_company(),$employee);
}

function inventory_assert_moderator_removal(array $user): void {
    if (is_super_admin()) return;
    if (!is_company_admin() || $user['role']!=='moderator' || !check_company_access($user['factory_name']) || (string)$user['emp_id']===(string)($_SESSION['emp_id']??'')) {
        throw new RuntimeException('Only moderators in your own company can be removed.');
    }
}
