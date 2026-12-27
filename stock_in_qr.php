<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}
require __DIR__ . '/config.php';
require_once __DIR__ . '/stock_in_qr_helper.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$stock = $id ? stock_in_qr_lookup($pdo, $id) : null;
if (!$stock) {
    http_response_code(404);
    exit('Requisition stock unit was not found.');
}
$company = trim((string)$stock['company_code']) ?: $stock['consignee_company'];
if (!check_company_access($company)) {
    http_response_code(403);
    exit('You do not have access to this stock unit.');
}

$unit = stock_in_qr_unit($stock);
if (!$unit) {
    http_response_code(409);
    exit('A QR label is available after an individual requisition stock unit is approved with both serial numbers.');
}

$payload = stock_in_qr_text($unit);
// Leave headroom below the QR byte limit. Long specifications stay complete on the protected label page.
$scanOpensLabel = strlen($payload) > 1800;
if ($scanOpensLabel) {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if (!preg_match('/\A(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]{1,5})?\z/i', $host)
        || !preg_match('~\A(?:/[a-z0-9_.%-]+)*/stock_in_qr\.php\z~i', $script)
        || strlen($host . $script) > 512) {
        http_response_code(400);
        exit('Open this label through the Inventory website to generate its QR code.');
    }
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $payload = $scheme . '://' . $host . $script . '?id=' . $id;
}

try {
    $svg = stock_in_qr_svg($payload);
} catch (Throwable $error) {
    error_log('Stock In QR label: ' . $error->getMessage());
    http_response_code(500);
    exit('Unable to generate the QR label.');
}
if (in_array(($_GET['format'] ?? ''), ['svg', 'preview'], true)) {
    header('Content-Type: image/svg+xml');
    if (($_GET['format'] ?? '') === 'svg') {
        header('Content-Disposition: attachment; filename="stock-in-' . $id . '-qr.svg"');
    }
    echo $svg;
    exit;
}
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock In QR Label | Inventory</title>
    <link rel="stylesheet" href="css/stock_in_qr.css">
</head>
<body>
<main>
    <nav aria-label="Label actions">
        <a href="stock_in_details.php?id=<?= $id ?>">Stock In voucher</a>
        <a href="?id=<?= $id ?>&amp;format=svg">Download QR</a>
        <button type="button" id="printQrLabel">Print label</button>
    </nav>
    <article>
        <header>
            <h1><?= $escape($stock['product_name'] ?: 'Stock In QR label') ?></h1>
            <p><?= $escape($stock['requisition_id']) ?> · Stock In #<?= $id ?></p>
        </header>
        <div class="qr-label">
            <img src="data:image/svg+xml;base64,<?= base64_encode($svg) ?>" width="224" height="224" alt="QR code for <?= $escape($unit['product_serial']) ?>">
            <dl>
                <div><dt>Product Serial</dt><dd><?= $escape($unit['product_serial']) ?></dd></div>
                <div><dt>PRD Serial Number</dt><dd><?= $escape($unit['prd_serial']) ?></dd></div>
                <div><dt>Specification</dt><dd><?= $escape($unit['specification'] !== '' ? $unit['specification'] : 'Not recorded') ?></dd></div>
            </dl>
        </div>
        <?php if ($scanOpensLabel): ?>
        <p class="qr-scan-note">Sign in to Inventory before scanning to view the full specification.</p>
        <?php endif; ?>
    </article>
</main>
<script>document.getElementById('printQrLabel').addEventListener('click', () => window.print());</script>
</body>
</html>
