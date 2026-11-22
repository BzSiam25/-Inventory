<?php
/**
 * Account passwords (admin, users) are stored as password_hash() values.
 * Legacy plaintext values still verify once and are upgraded to a hash on that success,
 * so existing accounts keep working without a forced reset.
 */
if (!function_exists('inventory_password_hash')) {
    function inventory_password_hash(string $plain): string {
        return password_hash($plain, PASSWORD_DEFAULT);
    }

    function inventory_password_is_hashed(?string $stored): bool {
        if ($stored === null || $stored === '') return false;
        $algo = password_get_info($stored)['algo'] ?? null;
        return $algo !== null && $algo !== 0;
    }

    function inventory_password_verify(string $plain, ?string $stored): bool {
        if ($plain === '' || $stored === null || $stored === '') return false;
        if (inventory_password_is_hashed($stored)) return password_verify($plain, $stored);
        return hash_equals($stored, $plain);
    }

    /** Re-hash after a successful check when the value is legacy plaintext or uses old parameters. */
    function inventory_password_upgrade(PDO $pdo, string $table, $id, string $plain, ?string $stored): void {
        if (!in_array($table, ['admin', 'users'], true) || $id === null || $id === '') return;
        if (inventory_password_is_hashed($stored) && !password_needs_rehash((string)$stored, PASSWORD_DEFAULT)) return;
        try {
            $pdo->prepare("UPDATE `$table` SET password = ? WHERE id = ?")->execute([inventory_password_hash($plain), $id]);
        } catch (Throwable $e) {
            error_log('Password upgrade skipped: ' . $e->getMessage());
        }
    }

    /**
     * Returns the first row from $sql (which must select id and password) whose password matches.
     * $read lets login pages use their reconnecting reader; it must return all rows.
     */
    function inventory_password_match(PDO $pdo, string $table, string $sql, array $params, string $plain, ?callable $read = null): ?array {
        if ($plain === '') return null;
        if ($read) {
            $rows = $read($sql, $params);
        } else {
            $q = $pdo->prepare($sql);
            $q->execute($params);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        }
        foreach ($rows ?: [] as $row) {
            if (inventory_password_verify($plain, $row['password'] ?? null)) {
                inventory_password_upgrade($pdo, $table, $row['id'] ?? null, $plain, $row['password'] ?? null);
                return $row;
            }
        }
        return null;
    }
}

/**
 * Account password policy (Super Admin, Company Admin, Moderator).
 * Must match js/password_strength.js, which shows the same rules with a progress bar.
 */
if (!function_exists('inventory_password_rules')) {
    function inventory_password_rules(): array {
        return [
            'length'  => ['label' => 'At least 8 characters',            'test' => fn(string $p) => strlen($p) >= 8],
            'upper'   => ['label' => 'An uppercase letter (A-Z)',         'test' => fn(string $p) => (bool)preg_match('/[A-Z]/', $p)],
            'lower'   => ['label' => 'A lowercase letter (a-z)',          'test' => fn(string $p) => (bool)preg_match('/[a-z]/', $p)],
            'number'  => ['label' => 'A number (0-9)',                    'test' => fn(string $p) => (bool)preg_match('/[0-9]/', $p)],
            'special' => ['label' => 'A special character (e.g. @ # $ !)', 'test' => fn(string $p) => (bool)preg_match('/[^A-Za-z0-9\s]/', $p)],
        ];
    }

    /** Unmet rule labels; empty array means the password is acceptable. */
    function inventory_password_policy_errors(string $password): array {
        $missing = [];
        foreach (inventory_password_rules() as $rule) if (!($rule['test'])($password)) $missing[] = $rule['label'];
        if ($password !== trim($password)) $missing[] = 'No spaces at the start or end';
        return $missing;
    }

    /** Throws with a readable message when the password does not meet the policy. */
    function inventory_password_assert_policy(string $password): void {
        $missing = inventory_password_policy_errors($password);
        if ($missing) throw new InvalidArgumentException('Password needs: ' . implode(', ', $missing) . '.');
    }
}
