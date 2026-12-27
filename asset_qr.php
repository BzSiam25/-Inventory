<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}
require __DIR__ . '/config.php';
require_once __DIR__ . '/asset_qr_helper.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$versionId = filter_input(INPUT_GET, 'version_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$versionId || !asset_qr_versions_installed($pdo)) {
    http_response_code(404);
    exit('Device QR version was not found.');
}
$query = $pdo->prepare('SELECT v.*, a.company_code AS current_company
    FROM asset_qr_versions v JOIN assets a ON a.id = v.asset_id WHERE v.id = ? AND a.delete_flag = 0 LIMIT 1');
$query->execute([$versionId]);
$version = $query->fetch(PDO::FETCH_ASSOC);
if (!$version) {
    http_response_code(404);
    exit('Device QR version was not found.');
}
if (!check_company_access((string)$version['current_company'])) {
    http_response_code(403);
    exit('You do not have access to this device.');
}
$snapshot = json_decode((string)$version['snapshot_json'], true);
if (!is_array($snapshot)) {
    http_response_code(500);
    exit('Device QR snapshot is invalid.');
}
try {
    $svg = stock_in_qr_svg(asset_qr_absolute_url((int)$version['id']));
} catch (Throwable $error) {
    error_log('Asset QR label: ' . $error->getMessage());
    http_response_code(500);
    exit('Unable to generate the device QR label.');
}
if (($_GET['format'] ?? '') === 'preview') {
    header('Content-Type: image/svg+xml; charset=utf-8');
    echo $svg;
    exit;
}
$historyQuery = $pdo->prepare('SELECT id, version_no FROM asset_qr_versions WHERE asset_id = ? ORDER BY version_no DESC LIMIT 1');
$historyQuery->execute([(int)$version['asset_id']]);
$latest = $historyQuery->fetch(PDO::FETCH_ASSOC) ?: null;
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Device QR · <?= $escape($snapshot['asset_tag'] ?? 'Asset') ?></title>
    <style>
        :root{font-family:Arial,sans-serif;color:#17324f;background:#f3f6fa}*{box-sizing:border-box}body{margin:0;padding:24px}.label{max-width:560px;margin:0 auto;background:#fff;border:1px solid #dbe3ec;border-radius:14px;padding:24px;box-shadow:0 8px 24px #152b4512}.brand{font-size:12px;letter-spacing:.12em;color:#2458a8;font-weight:700}.head{display:flex;gap:20px;align-items:center;border-bottom:1px solid #e6ebf1;padding:16px 0}.head img{width:160px;height:160px}.head h1{font-size:22px;margin:0 0 8px}.muted{color:#68788b;font-size:13px}.specs{margin-top:16px;border-collapse:collapse;width:100%}.specs th,.specs td{text-align:left;padding:9px 4px;border-bottom:1px solid #edf0f4;font-size:14px}.specs th{width:40%;color:#53667d}.actions{margin-top:18px;display:flex;gap:10px;flex-wrap:wrap}.actions a{padding:9px 12px;text-decoration:none;border-radius:8px;background:#2458a8;color:white;font-size:14px}.actions a.secondary{background:#edf3fb;color:#2458a8}@media print{body{background:#fff;padding:0}.label{box-shadow:none;border:0}.actions{display:none}}
    </style>
</head>
<body>
<main class="label">
    <div class="brand">PURBANI · IT ASSET MANAGEMENT</div>
    <div class="head">
        <img src="data:image/svg+xml;base64,<?= base64_encode($svg) ?>" alt="Device QR code">
        <div>
            <h1><?= $escape($snapshot['item_name'] ?? $snapshot['category'] ?? 'Device') ?></h1>
            <div><strong><?= $escape($snapshot['asset_tag'] ?? '') ?></strong></div>
            <?php if (!empty($snapshot['product_serial'])): ?><div class="muted">Product serial: <?= $escape($snapshot['product_serial']) ?></div><?php endif; ?>
            <div class="muted">QR version <?= (int)$version['version_no'] ?> · <?= $version['event_type'] === 'upgrade' ? 'Updated after upgrade' : 'Original device QR' ?></div>
        </div>
    </div>
    <table class="specs">
        <tbody>
        <?php foreach (($snapshot['configuration'] ?? []) as $spec): if (trim((string)($spec['value'] ?? '')) === '') continue; ?>
            <tr><th><?= $escape($spec['label'] ?? '') ?></th><td><?= $escape($spec['value'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="muted">Generated <?= $escape($version['created_at']) ?> · Company <?= $escape($version['current_company']) ?></p>
    <nav class="actions">
        <?php if ($latest && (int)$latest['id'] !== (int)$version['id']): ?><a href="asset_qr.php?version_id=<?= (int)$latest['id'] ?>">Open latest QR v<?= (int)$latest['version_no'] ?></a><?php endif; ?>
        <a class="secondary" href="product_journey.php?search=<?= urlencode((string)($snapshot['asset_tag'] ?? '')) ?>">Device Journey &amp; QR history</a>
        <a class="secondary" href="#" onclick="window.print();return false">Print label</a>
    </nav>
</main>
</body>
</html>
