<?php

/**
 * System Pause / Emergency Maintenance Mode Helper
 *
 * Allows Super Admins to pause the application for all non-Super Admin users
 * while keeping Super Admin access (and super_admin_login.php / logout.php) open.
 */

function system_pause_cache_path(): string
{
    return __DIR__ . '/config/system_pause.local.json';
}

function system_pause_default_message(): string
{
    return 'The system is temporarily paused for maintenance. Please check back shortly.';
}

function system_pause_install_schema(PDO $pdo): void
{
    $sql = file_get_contents(__DIR__ . '/database/migrations/system_pause.sql');
    foreach (explode(';', (string)$sql) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }
}

function system_pause_tables_exist(PDO $pdo): bool
{
    try {
        $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('system_pause_state', 'system_pause_logs')")
            ->fetchAll(PDO::FETCH_COLUMN);
        return count($tables) === 2;
    } catch (Throwable $e) {
        return false;
    }
}

function system_pause_write_cache(array $state): void
{
    $path = system_pause_cache_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        return;
    }
    $payload = json_encode([
        'is_paused' => !empty($state['is_paused']),
        'public_message' => (string)($state['public_message'] ?? system_pause_default_message()),
        'internal_reason' => (string)($state['internal_reason'] ?? ''),
        'expected_resume_at' => $state['expected_resume_at'] ?? null,
        'paused_by' => $state['paused_by'] ?? null,
        'paused_by_name' => $state['paused_by_name'] ?? null,
        'paused_at' => $state['paused_at'] ?? null,
        'updated_at' => $state['updated_at'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($payload === false) {
        return;
    }
    @file_put_contents($path, $payload, LOCK_EX);
}

function system_pause_read_cache(): ?array
{
    $path = system_pause_cache_path();
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function system_pause_get_state(?PDO $pdo): array
{
    $default = [
        'is_paused' => false,
        'public_message' => system_pause_default_message(),
        'internal_reason' => '',
        'expected_resume_at' => null,
        'paused_by' => null,
        'paused_by_name' => null,
        'paused_at' => null,
        'resumed_by' => null,
        'resumed_by_name' => null,
        'resumed_at' => null,
        'updated_at' => null,
    ];

    if ($pdo instanceof PDO) {
        try {
            $row = $pdo->query('SELECT * FROM system_pause_state WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $state = [
                    'is_paused' => (int)$row['is_paused'] === 1,
                    'public_message' => trim((string)($row['public_message'] ?? '')) ?: system_pause_default_message(),
                    'internal_reason' => (string)($row['internal_reason'] ?? ''),
                    'expected_resume_at' => $row['expected_resume_at'] ?: null,
                    'paused_by' => $row['paused_by'] ?: null,
                    'paused_by_name' => $row['paused_by_name'] ?: null,
                    'paused_at' => $row['paused_at'] ?: null,
                    'resumed_by' => $row['resumed_by'] ?: null,
                    'resumed_by_name' => $row['resumed_by_name'] ?: null,
                    'resumed_at' => $row['resumed_at'] ?: null,
                    'updated_at' => $row['updated_at'] ?: null,
                ];
                return $state;
            }
            return $default;
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1146) {
                // Table not migrated yet: fail open cleanly.
                return $default;
            }
        } catch (Throwable $e) {
            // Fall through to cache fallback if DB query failed unexpectedly.
        }
    }

    $cached = system_pause_read_cache();
    if ($cached !== null) {
        return array_merge($default, [
            'is_paused' => !empty($cached['is_paused']),
            'public_message' => trim((string)($cached['public_message'] ?? '')) ?: system_pause_default_message(),
            'internal_reason' => (string)($cached['internal_reason'] ?? ''),
            'expected_resume_at' => $cached['expected_resume_at'] ?: null,
            'paused_by' => $cached['paused_by'] ?: null,
            'paused_by_name' => $cached['paused_by_name'] ?: null,
            'paused_at' => $cached['paused_at'] ?: null,
            'updated_at' => $cached['updated_at'] ?: null,
        ]);
    }

    return $default;
}

function system_pause_set_state(
    PDO $pdo,
    bool $pause,
    string $actorEmpId,
    string $actorName,
    string $publicMessage = '',
    string $internalReason = '',
    ?string $expectedResumeAt = null
): array {
    system_pause_install_schema($pdo);

    $tz = new DateTimeZone('Asia/Dhaka');
    $now = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
    $publicMessage = trim($publicMessage);
    if ($publicMessage === '') {
        $publicMessage = system_pause_default_message();
    }
    if (mb_strlen($publicMessage) > 500) {
        throw new InvalidArgumentException('Public message must be 500 characters or fewer.');
    }

    $internalReason = trim($internalReason);
    if ($pause && $internalReason === '') {
        throw new InvalidArgumentException('Please enter an internal reason for pausing the system.');
    }
    if (mb_strlen($internalReason) > 500) {
        throw new InvalidArgumentException('Internal reason must be 500 characters or fewer.');
    }

    $resumeSql = null;
    if ($pause && $expectedResumeAt !== null && trim($expectedResumeAt) !== '') {
        $raw = trim($expectedResumeAt);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, $tz)
            ?: DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $tz)
            ?: DateTimeImmutable::createFromFormat('!Y-m-d H:i', $raw, $tz);
        if (!$parsed) {
            throw new InvalidArgumentException('Enter a valid estimated resume date and time.');
        }
        $resumeSql = $parsed->format('Y-m-d H:i:s');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $existing = $pdo->query('SELECT * FROM system_pause_state WHERE id = 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if ($pause) {
            if ($existing) {
                $stmt = $pdo->prepare(
                    'UPDATE system_pause_state
                     SET is_paused = 1, public_message = ?, internal_reason = ?, expected_resume_at = ?,
                         paused_by = ?, paused_by_name = ?, paused_at = ?, updated_at = ?
                     WHERE id = 1'
                );
                $stmt->execute([$publicMessage, $internalReason, $resumeSql, $actorEmpId, $actorName, $now, $now]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO system_pause_state
                     (id, is_paused, public_message, internal_reason, expected_resume_at, paused_by, paused_by_name, paused_at, updated_at)
                     VALUES (1, 1, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$publicMessage, $internalReason, $resumeSql, $actorEmpId, $actorName, $now, $now]);
            }
        } else {
            if ($existing) {
                $stmt = $pdo->prepare(
                    'UPDATE system_pause_state
                     SET is_paused = 0, expected_resume_at = NULL, resumed_by = ?, resumed_by_name = ?, resumed_at = ?, updated_at = ?
                     WHERE id = 1'
                );
                $stmt->execute([$actorEmpId, $actorName, $now, $now]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO system_pause_state
                     (id, is_paused, public_message, internal_reason, resumed_by, resumed_by_name, resumed_at, updated_at)
                     VALUES (1, 0, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$publicMessage, $internalReason, $actorEmpId, $actorName, $now, $now]);
            }
        }

        $logStmt = $pdo->prepare(
            'INSERT INTO system_pause_logs
             (action, actor_emp_id, actor_name, public_message, internal_reason, expected_resume_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $logStmt->execute([
            $pause ? 'pause' : 'resume',
            $actorEmpId,
            $actorName,
            $pause ? $publicMessage : '',
            $internalReason,
            $resumeSql,
            $now,
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $fresh = system_pause_get_state($pdo);
    system_pause_write_cache($fresh);
    return $fresh;
}

function system_pause_recent_logs(PDO $pdo, int $limit = 25): array
{
    $limit = max(1, min(100, $limit));
    try {
        return $pdo->query("SELECT * FROM system_pause_logs ORDER BY created_at DESC, id DESC LIMIT $limit")
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1146) {
            return [];
        }
        throw $e;
    }
}

function system_pause_is_whitelisted_script(string $scriptName): bool
{
    $base = strtolower(basename($scriptName));
    return in_array($base, ['super_admin_login.php', 'logout.php'], true);
}

function system_pause_is_json_request(): bool
{
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $base = strtolower(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    if (str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest') {
        return true;
    }
    if (!empty($_GET['api']) || !empty($_GET['suggest']) || ($_GET['live'] ?? '') === '1') {
        return true;
    }
    if (isset($_GET['action']) && in_array((string)$_GET['action'], ['live', 'usage', 'employee_lookup', 'device_lookup', 'device_details'], true)) {
        return true;
    }
    return str_starts_with($base, 'ajax_') || str_starts_with($base, 'fetch_') || str_starts_with($base, 'get_');
}

function system_pause_should_block(?PDO $pdo, ?string $scriptName = null, ?bool $isSuperAdminOverride = null): ?array
{
    $script = $scriptName ?? (string)($_SERVER['SCRIPT_NAME'] ?? '');
    if (system_pause_is_whitelisted_script($script)) {
        return null;
    }

    $isSuper = $isSuperAdminOverride ?? (function_exists('is_super_admin') && is_super_admin());
    if ($isSuper) {
        return null;
    }

    $state = system_pause_get_state($pdo);
    return !empty($state['is_paused']) ? $state : null;
}

function inventory_enforce_system_pause(?PDO $pdo): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }

    $blockedState = system_pause_should_block($pdo);
    if ($blockedState === null) {
        return;
    }

    http_response_code(503);
    header('Retry-After: 300');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');

    if (system_pause_is_json_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'paused' => true,
            'error' => $blockedState['public_message'] ?: system_pause_default_message(),
            'expected_resume_at' => $blockedState['expected_resume_at'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    $pauseState = $blockedState;
    require __DIR__ . '/partials/system_paused_page.php';
    exit;
}
