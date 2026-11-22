<?php
/**
 * Password Reset module.
 *   Super Admin   : any Super Admin, Company Admin or Moderator.
 *   Company Admin : own account + Moderators of their own company.
 *   Moderator     : own account only.
 * Resetting your own password needs your current password; resetting someone else's
 * needs the signed-in account's own password. Every reset is written to user_logs.
 */

/** Accounts the signed-in user may reset, keyed "admin:<id>" / "users:<id>". */
function password_reset_accounts(PDO $pdo): array {
    $self = (string)($_SESSION['emp_id'] ?? '');
    $accounts = [];
    if (is_super_admin()) {
        foreach ($pdo->query('SELECT id, emp_id, name FROM admin ORDER BY name, emp_id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $accounts['admin:' . $r['id']] = ['key' => 'admin:' . $r['id'], 'table' => 'admin', 'id' => (int)$r['id'], 'emp_id' => (string)$r['emp_id'], 'name' => (string)$r['name'], 'role' => 'super_admin', 'role_label' => 'Super Admin', 'company' => 'All companies', 'self' => (string)$r['emp_id'] === $self];
        }
        $rows = $pdo->query("SELECT id, emp_id, name, role, factory_name FROM users WHERE role IN ('admin','moderator') ORDER BY factory_name, role, name")->fetchAll(PDO::FETCH_ASSOC);
    } elseif (is_company_admin()) {
        $q = $pdo->prepare("SELECT id, emp_id, name, role, factory_name FROM users WHERE factory_name = ? AND (role = 'moderator' OR (role = 'admin' AND emp_id = ?)) ORDER BY role, name");
        $q->execute([get_user_company(), $self]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $q = $pdo->prepare("SELECT id, emp_id, name, role, factory_name FROM users WHERE factory_name = ? AND emp_id = ? AND role = 'moderator'");
        $q->execute([get_user_company(), $self]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    }
    foreach ($rows as $r) {
        if (!is_super_admin() && !check_company_access($r['factory_name'])) continue;
        $accounts['users:' . $r['id']] = ['key' => 'users:' . $r['id'], 'table' => 'users', 'id' => (int)$r['id'], 'emp_id' => (string)$r['emp_id'], 'name' => (string)$r['name'], 'role' => $r['role'], 'role_label' => $r['role'] === 'admin' ? 'Company Admin' : 'Moderator', 'company' => (string)$r['factory_name'], 'self' => (string)$r['emp_id'] === $self && !is_super_admin()];
    }
    return $accounts;
}

/** The signed-in account's own row (for verifying its password). */
function password_reset_actor(PDO $pdo): ?array {
    $emp = (string)($_SESSION['emp_id'] ?? '');
    if ($emp === '') return null;
    if (is_super_admin()) {
        $q = $pdo->prepare('SELECT id, emp_id, name, password FROM admin WHERE emp_id = ? LIMIT 1');
        $q->execute([$emp]);
    } else {
        $q = $pdo->prepare('SELECT id, emp_id, name, password, role, factory_name FROM users WHERE emp_id = ? AND factory_name = ? LIMIT 1');
        $q->execute([$emp, get_user_company()]);
    }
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
    $cur = $pdo->prepare("SELECT password FROM `{$target['table']}` WHERE id = ?");
    $cur->execute([$target['id']]);
    if (inventory_password_verify($newPassword, $cur->fetchColumn() ?: null)) throw new RuntimeException('Choose a password different from the current one.');
    $upd = $pdo->prepare("UPDATE `{$target['table']}` SET password = ? WHERE id = ?");
    $upd->execute([inventory_password_hash($newPassword), $target['id']]);
    if ($upd->rowCount() !== 1) throw new RuntimeException('The account could not be updated. Refresh and try again.');
    try {
        $actorRole = is_super_admin() ? 'Super Admin' : (is_company_admin() ? 'Company Admin' : 'Moderator');
        $desc = $target['self'] || ($target['table'] === 'admin' && (string)$target['emp_id'] === (string)($_SESSION['emp_id'] ?? ''))
            ? 'Changed own password from Password Reset'
            : "Reset password for {$target['name']} (ID: {$target['emp_id']}, {$target['role_label']}" . ($target['table'] === 'users' ? ", {$target['company']}" : '') . ')';
        $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Password Reset', ?, ?, ?)")
            ->execute([(string)($_SESSION['emp_id'] ?? ''), $actor['name'] ?? '', $actorRole, $target['table'] === 'users' ? $target['company'] : 'HO', $desc, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250)]);
    } catch (Throwable $e) {}
    return $target;
}
