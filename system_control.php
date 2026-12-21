<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/system_pause_helper.php';

if (!is_super_admin()) {
    http_response_code(403);
    exit('Access denied. Super Admin privileges are required.');
}

header('Cache-Control: private, no-store');
$_SESSION['system_control_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['system_control_csrf'];
$actorEmpId = (string)($_SESSION['emp_id'] ?? '0');
$actorName = trim((string)($_SESSION['name'] ?? $_SESSION['user_name'] ?? 'Super Admin'));

$error = '';
$flash = $_SESSION['system_control_flash'] ?? '';
unset($_SESSION['system_control_flash']);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired. Refresh the page and try again.');
        }
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'pause') {
            $publicMsg = (string)($_POST['public_message'] ?? '');
            $internalReason = (string)($_POST['internal_reason'] ?? '');
            $expectedResume = (string)($_POST['expected_resume_at'] ?? '');
            system_pause_set_state($pdo, true, $actorEmpId, $actorName, $publicMsg, $internalReason, $expectedResume);
            $_SESSION['system_control_flash'] = 'System has been paused. All non-Super Admin users are now blocked.';
            header('Location: system_control.php');
            exit;
        } elseif ($action === 'resume') {
            $note = (string)($_POST['resolution_note'] ?? '');
            system_pause_set_state($pdo, false, $actorEmpId, $actorName, '', $note, null);
            $_SESSION['system_control_flash'] = 'System has been resumed. Normal access is restored for all users.';
            header('Location: system_control.php');
            exit;
        } else {
            throw new InvalidArgumentException('Unknown system control action.');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$state = system_pause_get_state($pdo);
$logs = system_pause_recent_logs($pdo, 25);
$isPaused = !empty($state['is_paused']);
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$expectedInputVal = '';
if (!empty($state['expected_resume_at'])) {
    $ts = strtotime((string)$state['expected_resume_at']);
    if ($ts !== false) {
        $expectedInputVal = date('Y-m-d\TH:i', $ts);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>System Pause — IT Asset Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="css/system_control.css?v=2" rel="stylesheet">
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
<?php include 'sidebar.php'; ?>
<main class="col-md-9 col-lg-10 sc-page">
    <header class="sc-heading">
        <span class="sc-title-icon <?= $isPaused ? 'is-paused' : '' ?>" aria-hidden="true"><i class="fas fa-pause-circle"></i></span>
        <div class="sc-heading-text">
            <p class="sc-eyebrow">ADMINISTRATION · <span>Super Admin</span></p>
            <h1>System Pause</h1>
            <p>Pause the application for Company Admins, Moderators, and guests during emergency maintenance. Super Admins keep full access.</p>
        </div>
        <span class="sc-status-pill <?= $isPaused ? 'is-paused' : 'is-active' ?>">
            <span class="sc-dot" aria-hidden="true"></span>
            <?= $isPaused ? 'Paused' : 'Active' ?>
        </span>
    </header>

    <?php if ($flash !== ''): ?>
    <div class="alert alert-success sc-alert" role="status"><i class="fas fa-circle-check me-1"></i><?= $h($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
    <div class="alert alert-danger sc-alert" role="alert"><i class="fas fa-circle-exclamation me-1"></i><?= $h($error) ?></div>
    <?php endif; ?>

    <div class="sc-grid">
        <section class="sc-card">
            <div class="sc-card-head">
                <h2>Current Status <span class="sc-badge <?= $isPaused ? 'sc-badge-paused' : 'sc-badge-active' ?>"><?= $isPaused ? 'Maintenance Mode' : 'Running' ?></span></h2>
            </div>
            <?php if ($isPaused): ?>
            <p class="sc-notice sc-notice-paused"><i class="fas fa-triangle-exclamation me-1"></i>System is currently <strong>paused</strong>. Only Super Admins can access pages or sign in via <code>super_admin_login.php</code>.</p>
            <dl class="sc-meta">
                <div><dt>Paused by</dt><dd><?= $h(($state['paused_by_name'] ?: 'Super Admin') . ($state['paused_by'] ? ' · ID ' . $state['paused_by'] : '')) ?></dd></div>
                <div><dt>Paused at (Dhaka)</dt><dd class="sc-mono"><?= $h($state['paused_at'] ?: '—') ?></dd></div>
                <div><dt>Internal reason</dt><dd><?= $h($state['internal_reason'] ?: '—') ?></dd></div>
                <div><dt>Estimated resume</dt><dd class="sc-mono"><?= $h($state['expected_resume_at'] ?: 'Manual resume') ?></dd></div>
                <div class="sc-meta-wide"><dt>Public message</dt><dd><?= $h($state['public_message']) ?></dd></div>
            </dl>
            <form method="post" class="sc-form sc-resume-box" onsubmit="return confirm('Resume the system now? All users will immediately regain access.');">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="action" value="resume">
                <div class="sc-field">
                    <label for="scResolutionNote" class="form-label">Resolution note <span>(optional)</span></label>
                    <input type="text" id="scResolutionNote" class="form-control" name="resolution_note" maxlength="500" placeholder="e.g. Fixed issue and verified">
                </div>
                <div class="sc-actions">
                    <button type="submit" class="btn btn-sm sc-btn-resume"><i class="fas fa-play me-1"></i>Resume System</button>
                </div>
            </form>
            <?php else: ?>
            <p class="sc-notice sc-notice-active"><i class="fas fa-circle-check me-1"></i>System is <strong>active</strong> and serving all offices normally.</p>
            <?php if (!empty($state['resumed_at'])): ?>
            <dl class="sc-meta">
                <div><dt>Last resumed by</dt><dd><?= $h(($state['resumed_by_name'] ?: 'Super Admin') . ($state['resumed_by'] ? ' · ID ' . $state['resumed_by'] : '')) ?></dd></div>
                <div><dt>Last resumed at (Dhaka)</dt><dd class="sc-mono"><?= $h($state['resumed_at']) ?></dd></div>
            </dl>
            <?php else: ?>
            <p class="sc-muted-hint">Use the panel on the right whenever you need to immediately pause user access during a critical bug fix or deployment.</p>
            <?php endif; ?>
            <?php endif; ?>
        </section>

        <section class="sc-card">
            <div class="sc-card-head">
                <h2><?= $isPaused ? 'Update Pause Notice' : 'Emergency Pause' ?></h2>
            </div>
            <form method="post" class="sc-form" onsubmit="return confirm('<?= $isPaused ? 'Update the maintenance notice?' : 'Pause the entire system now? All Company Admins, Moderators, and guests will see a 503 Maintenance page until you resume.' ?>');">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="action" value="pause">
                <div class="sc-field">
                    <label for="scReason" class="form-label">Internal reason <strong class="text-danger">*</strong> <span>(audit log only)</span></label>
                    <input type="text" id="scReason" class="form-control" name="internal_reason" maxlength="500" required value="<?= $h($isPaused ? $state['internal_reason'] : '') ?>" placeholder="e.g. Investigating critical bug in Asset Upgrades">
                </div>
                <div class="sc-field">
                    <label for="scPublicMessage" class="form-label">Public message shown to users</label>
                    <textarea id="scPublicMessage" class="form-control" name="public_message" rows="2" maxlength="500"><?= $h($state['public_message'] ?: system_pause_default_message()) ?></textarea>
                </div>
                <div class="sc-field">
                    <label for="scResumeAt" class="form-label">Estimated resume (Dhaka) <span>(optional · informational only)</span></label>
                    <input type="datetime-local" id="scResumeAt" class="form-control" name="expected_resume_at" value="<?= $h($expectedInputVal) ?>">
                </div>
                <div class="sc-actions">
                    <button type="submit" class="btn btn-sm sc-btn-pause"><i class="fas fa-pause me-1"></i><?= $isPaused ? 'Update Notice' : 'Pause System' ?></button>
                </div>
            </form>
        </section>
    </div>

    <section class="sc-card">
        <div class="sc-card-head">
            <h2>Pause &amp; Resume History <span class="sc-count"><?= count($logs) ?></span></h2>
        </div>
        <div class="sc-scroll">
            <table class="sc-table">
                <thead>
                    <tr>
                        <th>Time (Dhaka)</th>
                        <th>Action</th>
                        <th>Super Admin</th>
                        <th>Internal Reason / Note</th>
                        <th>Public Message</th>
                        <th>Est. Resume</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="sc-mono text-nowrap"><?= $h($log['created_at']) ?></td>
                        <td>
                            <span class="sc-role <?= $log['action'] === 'pause' ? 'sc-role-pause' : 'sc-role-resume' ?>">
                                <?= $log['action'] === 'pause' ? 'Paused' : 'Resumed' ?>
                            </span>
                        </td>
                        <td><strong><?= $h($log['actor_name'] ?: 'Super Admin') ?></strong> <span class="sc-mono">· <?= $h($log['actor_emp_id']) ?></span></td>
                        <td><?= $h($log['internal_reason'] ?: '—') ?></td>
                        <td><?= $h($log['public_message'] ?: '—') ?></td>
                        <td class="sc-mono text-nowrap"><?= $h($log['expected_resume_at'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$logs): ?>
            <p class="sc-empty">No system pause or resume events recorded yet.</p>
            <?php endif; ?>
        </div>
    </section>
</main>
</div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
