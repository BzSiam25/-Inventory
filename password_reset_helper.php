<?php
/**
 * Password Reset module.
 *   Super Admin   : any Super Admin, Company Admin or Moderator.
 *   Company Admin : own account + Moderators of their own company.
 *   Moderator     : own account only.
 * Resetting your own password needs your current password; resetting someone else's
 * needs the signed-in account's own password. Every reset is written to user_logs.
 */


/** Accounts the signed-in user may reset. */
function password_reset_accounts(PDO $pdo): array {
    $self = (string)($_SESSION['emp_id'] ?? '');
    $role = (string)($_SESSION['role'] ?? '');
    $sql = "SELECT id, emp_id, name, role, factory_name FROM admin WHERE emp_id IS NOT NULL AND emp_id <> ''";
    $params = [];
    if (!is_super_admin()) {
        $sql .= " AND factory_name = ? AND (role = ? AND emp_id = ?";
        $params = [get_user_company(), $role, $self];
        $sql .= is_company_admin() ? " OR role = 'moderator')" : ")";
    }
    $q = $pdo->prepare($sql . ' ORDER BY factory_name, role, name, emp_id');
    $q->execute($params);
    $accounts = [];
    $labels = ['super_admin' => 'Super Admin', 'admin' => 'Company Admin', 'moderator' => 'Moderator'];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = 'admin:' . $row['id'];
        $accounts[$key] = [
            'key' => $key,
            'id' => (int)$row['id'],
            'emp_id' => (string)$row['emp_id'],
            'name' => $row['name'],
            'role' => $row['role'],
            'role_label' => $labels[$row['role']],
            'company' => $row['role'] === 'super_admin' ? 'All companies' : $row['factory_name'],
            'self' => (string)$row['emp_id'] === $self && $row['role'] === $role,
        ];
    }
    return $accounts;
}

function password_reset_actor(PDO $pdo): ?array {
    $q = $pdo->prepare('SELECT id, emp_id, name, password FROM admin WHERE emp_id = ? AND role = ?');
    $q->execute([(string)($_SESSION['emp_id'] ?? ''), (string)($_SESSION['role'] ?? '')]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Reset one account's password. Returns the target account. Throws on any rule violation. */
function password_reset_apply(PDO $pdo, string $key, string $newPassword, string $confirm, string $verifyPassword): array {
    $accounts = password_reset_accounts($pdo);
    if (!isset($accounts[$key])) throw new RuntimeException('You cannot reset the password of this account.');
    $target = $accounts[$key];
    $actor = password_reset_actor($pdo);
    if (!$actor) throw new RuntimeException('Your session is no longer valid. Sign in again.');
    if (!inventory_password_verify($verifyPassword, $actor['password'] ?? null)) {
        throw new RuntimeException($target['self'] ? 'Your current password is incorrect.' : 'Your own password is incorrect, so the reset was not authorised.');
    }
    if ($newPassword !== $confirm) throw new RuntimeException('New password and confirmation do not match.');
    inventory_password_assert_policy($newPassword);
    $cur = $pdo->prepare("SELECT password FROM admin WHERE id = ? AND role = ?");
    $cur->execute([$target['id'], $target['role']]);
    $current = $cur->fetchColumn();
    if ($current === false) throw new RuntimeException('The account has changed. Refresh and try again.');
    if (inventory_password_verify($newPassword, $current)) throw new RuntimeException('Choose a password different from the current one.');
    $upd = $pdo->prepare("UPDATE admin SET password = ? WHERE id = ? AND role = ? AND password = ?");
    $upd->execute([inventory_password_hash($newPassword), $target['id'], $target['role'], $current]);
    if ($upd->rowCount() !== 1) throw new RuntimeException('The account could not be updated. Refresh and try again.');
    try {
        $actorRole = is_super_admin() ? 'Super Admin' : (is_company_admin() ? 'Company Admin' : 'Moderator');
        $desc = $target['self']
            ? 'Changed own password from Password Reset'
            : "Reset password for {$target['name']} (ID: {$target['emp_id']}, {$target['role_label']}" . ($target['role'] !== 'super_admin' ? ", {$target['company']}" : '') . ')';
        $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Password Reset', ?, ?, ?)")
            ->execute([(string)($_SESSION['emp_id'] ?? ''), $actor['name'] ?? '', $actorRole, $target['role'] !== 'super_admin' ? $target['company'] : 'HO', $desc, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250)]);
    } catch (Throwable $e) {}
    return $target;
}
