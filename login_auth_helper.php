<?php
/**
 * Sign-in for the two separate login pages:
 *   super_admin_login.php -> Super Admin role
 *   login.php             -> Company Admin / Moderator roles, bound to the chosen company
 * Each successful sign-in starts a fresh session so no earlier role carries over.
 */
require_once __DIR__ . '/login_database_helper.php';

function inventory_login_reader(PDO &$pdo, callable $reconnect): callable {
    return function (string $sql, array $params) use (&$pdo, $reconnect) {
        return login_database_read_all($pdo, $sql, $params, $reconnect);
    };
}

function inventory_login_audit(PDO $pdo, string $empId, string $name, string $role, string $company, string $description): void {
    try {
        $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Login', ?, ?, ?)")
            ->execute([$empId, $name, $role, $company, $description, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250)]);
    } catch (Exception $e) {}
}

/** Super Admin sign-in. Returns true on success (session set). */
function inventory_login_super_admin(PDO $pdo, string $empId, string $password, callable $read): bool {
    $row = inventory_password_match($pdo, 'admin', "SELECT * FROM admin WHERE emp_id = ? AND role = 'super_admin'", [$empId], $password, $read);
    if (!$row) return false;
    session_regenerate_id(true);
    $_SESSION = [
        'auth_source' => 'admin', 'logged_in' => 1, 'emp_id' => $empId, 'user_id' => 'admin',
        'is_admin' => 1, 'is_super_admin' => 1, 'role' => 'super_admin',
        'branch' => 'HO', 'factory_name' => 'HO', 'name' => $row['name'] ?? 'Admin User',
    ];
    inventory_login_audit($pdo, $empId, $row['name'] ?? 'Admin User', 'Super Admin', 'HO', 'Super Admin signed in to system');
    return true;
}

/** Company Admin ('admin') or Moderator ('moderator') sign-in for one company; the account must have the chosen role. */
function inventory_login_company_user(PDO $pdo, string $empId, string $password, string $company, string $role, callable $read): bool {
    if ($company === '' || !in_array($role, ['admin', 'moderator'], true)) return false;
    $row = inventory_password_match($pdo, 'admin', "SELECT * FROM admin WHERE emp_id = ? AND factory_name = ? AND role = ?", [$empId, $company, $role], $password, $read);
    if (!$row) return false;
    $role = $row['role'] === 'admin' ? 'admin' : 'moderator';
    session_regenerate_id(true);
    $_SESSION = [
        'auth_source' => 'company', 'logged_in' => 1, 'emp_id' => $empId, 'user_id' => $empId,
        'is_admin' => $role === 'admin' ? 1 : 0, 'is_super_admin' => 0, 'role' => $role,
        'branch' => $company, 'factory_name' => $company, 'name' => $row['name'] ?? 'Company User',
    ];
    $title = $role === 'admin' ? 'Company Admin' : 'Company Moderator';
    inventory_login_audit($pdo, $empId, $row['name'] ?? 'Company User', $title, $company, ($role === 'admin' ? 'Company Admin' : 'Moderator') . " signed in to {$company}");
    return true;
}
