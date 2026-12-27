<?php

require_once __DIR__ . '/asset_upgrade_helper.php';
require_once __DIR__ . '/stock_in_qr_helper.php';

function asset_qr_versions_installed(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $stmt->execute(['asset_qr_versions']);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $error) {
        return false;
    }
}

function asset_qr_install_schema(PDO $pdo): void
{
    $sql = file_get_contents(__DIR__ . '/database/migrations/asset_qr_versions.sql');
    if ($sql === false) throw new RuntimeException('Asset QR version migration is unavailable.');
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
}

function asset_qr_snapshot(array $asset): array
{
    $config = asset_upgrade_current_configuration($asset, asset_upgrade_fields($asset));
    return [
        'asset_id' => (int)$asset['id'],
        'company_code' => (string)($asset['company_code'] ?? ''),
        'category' => (string)($asset['category_name'] ?? $asset['category_slug'] ?? ''),
        'asset_tag' => (string)($asset['purbani_serial_number'] ?? ''),
        'product_serial' => (string)($asset['prd_serial_number'] ?? ''),
        'item_name' => (string)($asset['item_name'] ?? ''),
        'brand_model' => (string)($asset['brand_model'] ?? ''),
        'specifications' => $config['specs'],
        'configuration' => $config['configuration'],
    ];
}

function asset_qr_record_upgrade(PDO $pdo, array $beforeAsset, int $upgradeId, string $employee, string $createdAt): void
{
    if (!asset_qr_versions_installed($pdo)) {
        throw new RuntimeException('Device QR history is not installed. Run tools/maintenance/setup_asset_upgrades.php, then confirm the upgrade again.');
    }
    $assetId = (int)$beforeAsset['id'];
    $exists = $pdo->prepare("SELECT id FROM asset_qr_versions WHERE asset_id = ? AND event_type = 'upgrade' AND event_id = ? LIMIT 1");
    $exists->execute([$assetId, $upgradeId]);
    if ($exists->fetchColumn()) return;

    $latest = $pdo->prepare('SELECT COALESCE(MAX(version_no), 0) FROM asset_qr_versions WHERE asset_id = ? FOR UPDATE');
    $latest->execute([$assetId]);
    $version = (int)$latest->fetchColumn();

    if ($version === 0) {
        $sourceStockInId = null;
        try {
            $legacy = stock_in_qr_latest_for_assets($pdo, [$beforeAsset], (string)$beforeAsset['company_code']);
            $sourceStockInId = $legacy[$assetId]['id'] ?? null;
        } catch (Throwable $ignored) {
            // Installations without eligible legacy Stock In QR records still receive a baseline snapshot.
        }
        $baseline = $pdo->prepare("INSERT INTO asset_qr_versions
            (asset_id, company_code, version_no, event_type, event_id, source_stock_in_id, snapshot_json, created_at, created_by)
            VALUES (?, ?, 1, 'initial', NULL, ?, ?, ?, ?)");
        $baseline->execute([$assetId, $beforeAsset['company_code'], $sourceStockInId,
            json_encode(asset_qr_snapshot($beforeAsset), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE),
            $createdAt, $employee]);
        $version = 1;
    }

    $currentQuery = $pdo->prepare('SELECT a.*, c.name AS category_name, c.slug AS category_slug
        FROM assets a LEFT JOIN categories c ON c.id = a.category_id WHERE a.id = ? LIMIT 1');
    $currentQuery->execute([$assetId]);
    $afterAsset = $currentQuery->fetch(PDO::FETCH_ASSOC);
    if (!$afterAsset) throw new RuntimeException('The upgraded device could not be reloaded for its QR snapshot.');

    $insert = $pdo->prepare("INSERT INTO asset_qr_versions
        (asset_id, company_code, version_no, event_type, event_id, source_stock_in_id, snapshot_json, created_at, created_by)
        VALUES (?, ?, ?, 'upgrade', ?, NULL, ?, ?, ?)");
    $insert->execute([$assetId, $afterAsset['company_code'], $version + 1, $upgradeId,
        json_encode(asset_qr_snapshot($afterAsset), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE),
        $createdAt, $employee]);
}

function asset_qr_history(PDO $pdo, int $assetId): array
{
    if ($assetId <= 0 || !asset_qr_versions_installed($pdo)) return [];
    $query = $pdo->prepare('SELECT * FROM asset_qr_versions WHERE asset_id = ? ORDER BY version_no ASC, id ASC');
    $query->execute([$assetId]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['snapshot'] = json_decode((string)$row['snapshot_json'], true) ?: [];
        $row['id'] = (int)$row['id'];
        $row['version_no'] = (int)$row['version_no'];
        $row['source_stock_in_id'] = $row['source_stock_in_id'] !== null ? (int)$row['source_stock_in_id'] : null;
    }
    unset($row);
    return $rows;
}

function asset_qr_latest_for_assets(PDO $pdo, array $assets, string $company): array
{
    $legacy = stock_in_qr_latest_for_assets($pdo, $assets, $company);
    if (!asset_qr_versions_installed($pdo)) {
        foreach ($legacy as &$entry) $entry['kind'] = 'stock_in';
        unset($entry);
        return $legacy;
    }
    $ids = array_values(array_filter(array_map(static fn(array $asset): int => (int)($asset['id'] ?? 0), $assets)));
    if (!$ids) return $legacy;
    $query = $pdo->prepare('SELECT v.* FROM asset_qr_versions v JOIN (
        SELECT asset_id, MAX(version_no) AS version_no FROM asset_qr_versions WHERE asset_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
        GROUP BY asset_id
    ) latest ON latest.asset_id = v.asset_id AND latest.version_no = v.version_no');
    $query->execute($ids);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $assetId = (int)$row['asset_id'];
        if ($row['event_type'] === 'initial' && !empty($row['source_stock_in_id'])) {
            $legacy[$assetId] = ['kind' => 'stock_in', 'id' => (int)$row['source_stock_in_id'], 'version_no' => (int)$row['version_no']];
        } else {
            $legacy[$assetId] = ['kind' => 'asset', 'id' => (int)$row['id'], 'version_no' => (int)$row['version_no']];
        }
    }
    foreach ($legacy as &$entry) $entry['kind'] ??= 'stock_in';
    unset($entry);
    return $legacy;
}

function asset_qr_absolute_url(int $versionId): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $path = rtrim(dirname($script), '/\\') . '/asset_qr.php';
    if (!preg_match('/\A(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]{1,5})?\z/i', $host)
        || !preg_match('~\A(?:/[a-z0-9_.%-]+)*/asset_qr\.php\z~i', $path)) {
        throw new RuntimeException('Open the QR label from the Inventory website to generate it.');
    }
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    return $scheme . '://' . $host . $path . '?version_id=' . $versionId;
}
