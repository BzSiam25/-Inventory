<?php
$pauseState = $pauseState ?? [];
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$message = trim((string)($pauseState['public_message'] ?? '')) ?: 'The system is temporarily paused for maintenance. Please check back shortly.';
$expectedResume = trim((string)($pauseState['expected_resume_at'] ?? ''));
$pausedAt = trim((string)($pauseState['paused_at'] ?? ''));
$formattedResume = '';
if ($expectedResume !== '') {
    $ts = strtotime($expectedResume);
    $formattedResume = $ts !== false ? date('d M Y, h:i A', $ts) . ' (Dhaka)' : $expectedResume;
}
$formattedPausedAt = '';
if ($pausedAt !== '') {
    $ts = strtotime($pausedAt);
    $formattedPausedAt = $ts !== false ? date('d M Y, h:i A', $ts) . ' (Dhaka)' : $pausedAt;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>System Temporarily Paused | Purbani IT Inventory</title>
    <link rel="icon" href="img/logo_purbani.png">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background: radial-gradient(circle at top, #eef4fc 0%, #dde8f6 100%);
            color: #173454;
            font: 14px/1.6 Inter, "Segoe UI", system-ui, -apple-system, sans-serif;
        }
        .pause-card {
            width: min(520px, 100%);
            background: #fff;
            border: 1px solid #cbd9ec;
            border-top: 4px solid #c93b2b;
            border-radius: 14px;
            padding: 32px 28px 26px;
            box-shadow: 0 18px 48px rgba(20, 48, 84, 0.12);
            text-align: center;
        }
        .pause-icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 16px;
            border-radius: 14px;
            background: #fdeeed;
            color: #c93b2b;
            display: grid;
            place-items: center;
            font-size: 26px;
            font-weight: 700;
        }
        .pause-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            background: #fdeeed;
            border: 1px solid #f5c3be;
            color: #a92d1f;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        h1 {
            margin: 0 0 10px;
            font-size: 22px;
            font-weight: 750;
            letter-spacing: -.02em;
            color: #142f4d;
        }
        .pause-message {
            margin: 0 0 18px;
            color: #3d5674;
            font-size: 14px;
        }
        .pause-meta {
            display: grid;
            gap: 8px;
            margin: 0 0 20px;
            padding: 12px 14px;
            border-radius: 9px;
            background: #f5f8fd;
            border: 1px solid #dce6f4;
            text-align: left;
            font-size: 12px;
            color: #486280;
        }
        .pause-meta strong { color: #173454; }
        .pause-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            margin-top: 6px;
        }
        .pause-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #c3d4ea;
            background: #fff;
            color: #21497d;
        }
        .pause-btn:hover { background: #eef4fd; }
        .pause-btn-primary {
            background: #1c4a9e;
            border-color: #1c4a9e;
            color: #fff;
        }
        .pause-btn-primary:hover { background: #163b7e; }
        .pause-footer {
            margin-top: 20px;
            padding-top: 14px;
            border-top: 1px solid #e6eef8;
            font-size: 12px;
            color: #6b819b;
        }
        .pause-footer a {
            color: #2459ba;
            font-weight: 600;
            text-decoration: none;
        }
        .pause-footer a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<main class="pause-card" role="main">
    <div class="pause-icon" aria-hidden="true">❚❚</div>
    <span class="pause-badge">Maintenance Mode · 503</span>
    <h1>System Temporarily Paused</h1>
    <p class="pause-message"><?= $h($message) ?></p>
    <?php if ($formattedPausedAt !== '' || $formattedResume !== ''): ?>
    <div class="pause-meta">
        <?php if ($formattedPausedAt !== ''): ?>
        <div>Paused since: <strong><?= $h($formattedPausedAt) ?></strong></div>
        <?php endif; ?>
        <?php if ($formattedResume !== ''): ?>
        <div>Estimated resume: <strong><?= $h($formattedResume) ?></strong></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="pause-actions">
        <button type="button" class="pause-btn pause-btn-primary" onclick="location.reload()">Try Again</button>
    </div>
    <footer class="pause-footer">
        Purbani Group IT Asset Management · <a href="super_admin_login.php">Super Admin Sign In</a>
    </footer>
</main>
</body>
</html>
