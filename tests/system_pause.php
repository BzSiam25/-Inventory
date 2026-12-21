<?php

declare(strict_types=1);

require_once __DIR__ . '/qa/database.php';
inventory_qa_connection();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../system_pause_helper.php';

system_pause_install_schema($pdo);

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('ASSERTION FAILED: ' . $message);
    }
};

$cachePath = system_pause_cache_path();
$previousCache = is_file($cachePath) ? file_get_contents($cachePath) : null;

try {
    // 1. Default state is active (not paused)
    $pdo->exec('DELETE FROM system_pause_state');
    $pdo->exec('DELETE FROM system_pause_logs');
    $initial = system_pause_get_state($pdo);
    $check($initial['is_paused'] === false, 'System should default to active (not paused).');
    $check(system_pause_should_block($pdo, 'dashboard.php', false) === null, 'Active system must not block normal users.');

    // 2. Pause system as Super Admin
    $paused = system_pause_set_state(
        $pdo,
        true,
        'QA_SUPER',
        'QA Super Admin',
        'Emergency bug fix in progress.',
        'Critical stock issue',
        '2026-12-21T14:00'
    );
    $check($paused['is_paused'] === true, 'System must be marked paused.');
    $check($paused['public_message'] === 'Emergency bug fix in progress.', 'Public message must be saved.');
    $check($paused['internal_reason'] === 'Critical stock issue', 'Internal reason must be saved.');
    $check($paused['expected_resume_at'] === '2026-12-21 14:00:00', 'Expected resume time must be saved.');

    // 3. Access rules while paused
    $check(system_pause_should_block($pdo, 'dashboard.php', false) !== null, 'Normal user must be blocked on dashboard.php.');
    $check(system_pause_should_block($pdo, 'login.php', false) !== null, 'Normal login.php must be blocked while paused.');
    $check(system_pause_should_block($pdo, 'dashboard.php', true) === null, 'Super Admin must bypass pause on dashboard.php.');
    $check(system_pause_should_block($pdo, 'super_admin_login.php', false) === null, 'super_admin_login.php must stay open while paused.');
    $check(system_pause_should_block($pdo, 'logout.php', false) === null, 'logout.php must stay open while paused.');

    // 4. Maintenance page renders cleanly
    $pauseState = $paused;
    ob_start();
    require __DIR__ . '/../partials/system_paused_page.php';
    $html = (string)ob_get_clean();
    $check(str_contains($html, 'System Temporarily Paused') && str_contains($html, 'Emergency bug fix in progress.') && str_contains($html, 'super_admin_login.php'),
        'Maintenance page HTML missing expected elements.');

    // 5. Resume system
    $resumed = system_pause_set_state($pdo, false, 'QA_SUPER', 'QA Super Admin', '', 'Bug fixed and verified', null);
    $check($resumed['is_paused'] === false, 'System must be active after resume.');
    $check(system_pause_should_block($pdo, 'dashboard.php', false) === null, 'Normal user must be unblocked after resume.');

    // 6. Audit logs recorded both events
    $logs = system_pause_recent_logs($pdo, 10);
    $check(count($logs) === 2, 'Expected 2 audit log entries (pause + resume).');
    $check($logs[0]['action'] === 'resume' && $logs[1]['action'] === 'pause', 'Audit log actions order mismatch.');

    echo "PASS: system pause state, Super Admin bypass, super_admin_login whitelist, maintenance render, resume and audit logs.\n";
} finally {
    $pdo->exec('DELETE FROM system_pause_state');
    $pdo->exec('DELETE FROM system_pause_logs');
    if ($previousCache === null) {
        @unlink($cachePath);
    } else {
        @file_put_contents($cachePath, $previousCache, LOCK_EX);
    }
}
