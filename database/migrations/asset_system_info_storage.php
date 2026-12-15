<?php

/** Run against a backed-up database with old application writers paused. */
function migrate_asset_system_info(PDO $db, bool $retireLegacy = false): array {
    $exists = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND TABLE_TYPE = \'BASE TABLE\'');
    $sources = [];
    foreach (['asset_system_info', 'system_info'] as $table) {
        $exists->execute([$table]);
        if ($exists->fetchColumn()) $sources[] = $table;
    }
    $column = $db->query("SELECT EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'system_info_details'")->fetchColumn();
    if ($column === false) {
        $db->exec('ALTER TABLE assets ADD COLUMN system_info_details JSON INVISIBLE');
    } elseif (stripos($column, 'INVISIBLE') === false) {
        throw new RuntimeException('The assets System Info column must be invisible to wildcard selects.');
    }

    $db->beginTransaction();
    try {
        $changes = [];
        $sourceRows = [];
        if (in_array('asset_system_info', $sources, true)) {
            $sourceRows['asset_system_info'] = system_info_source_rows($db, 'asset_system_info', true);
            foreach ($sourceRows['asset_system_info'] as $row) {
                $details = json_decode($row['details'], false, 512, JSON_THROW_ON_ERROR);
                if (!$details instanceof stdClass) throw new RuntimeException('Expected a System Info JSON object.');
                $changes[$row['asset_id']] = (array)$details;
            }
        }
        if (in_array('system_info', $sources, true)) {
            $legacy = $sourceRows['system_info'] = system_info_source_rows($db, 'system_info', true);
            $labels = $legacy ? $db->query("SELECT LOWER(column_name), label FROM custom_columns
                WHERE category_slug IN ('system_info', 'system-info') ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR) : [];
            $find = $db->prepare('SELECT id FROM assets WHERE TRIM(company_code) COLLATE utf8mb4_unicode_ci = ?
                AND purbani_serial_number COLLATE utf8mb4_unicode_ci = ? LIMIT 2 FOR UPDATE');
            foreach ($legacy as $row) {
                $tag = trim((string)$row['purbani_serial_number']);
                if (in_array(strtolower($tag), ['', 'n/a', 'na', 'none', 'null', '-', '0'], true)) {
                    throw new RuntimeException('Legacy System Info row ' . $row['id'] . ' has no usable asset tag.');
                }
                $find->execute([trim((string)$row['company']), $tag]);
                $ids = $find->fetchAll(PDO::FETCH_COLUMN);
                if (count($ids) !== 1 || isset($changes[$ids[0]]['legacy'])) {
                    throw new RuntimeException('Legacy System Info row ' . $row['id'] . ' could not be linked uniquely.');
                }
                $changes[$ids[0]]['legacy'] = (object)$row;
                if ($labels) $changes[$ids[0]]['legacy_labels'] = (object)$labels;
            }
        }
        $read = $db->prepare('SELECT system_info_details FROM assets WHERE id = ? FOR UPDATE');
        $write = $db->prepare('UPDATE assets SET system_info_details = ?, updated_at = updated_at WHERE id = ?');
        foreach ($changes as $id => $incoming) {
            $read->execute([$id]);
            $previous = $read->fetchColumn();
            if ($previous === false) throw new RuntimeException('System Info references a missing asset.');
            if ($previous !== null) {
                $stored = json_decode($previous, false, 512, JSON_THROW_ON_ERROR);
                if (!$stored instanceof stdClass) throw new RuntimeException('Expected an asset System Info JSON object.');
                $incoming = merge_migrated_system_info($incoming, (array)$stored, (int)$id);
            }
            $write->execute([json_encode((object)$incoming, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            $read->execute([$id]);
            if (canonical_system_info(json_decode($read->fetchColumn(), false, 512, JSON_THROW_ON_ERROR))
                !== canonical_system_info((object)$incoming)) {
                throw new RuntimeException('System Info verification failed for asset ' . $id . '.');
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }

    if ($retireLegacy && $sources) {
        $db->exec('LOCK TABLES ' . implode(' WRITE, ', $sources) . ' WRITE');
        try {
            foreach ($sources as $table) {
                if (system_info_source_rows($db, $table, false) !== $sourceRows[$table]) {
                    throw new RuntimeException('Legacy System Info changed during migration. Retry with old writers paused.');
                }
            }
            $db->exec('DROP TABLE ' . implode(', ', $sources));
        } finally {
            $db->exec('UNLOCK TABLES');
        }
    }
    return ['assets_migrated' => count($changes), 'tables_retired' => $retireLegacy ? $sources : []];
}

function system_info_source_rows(PDO $db, string $table, bool $lock): array {
    $query = $table === 'asset_system_info'
        ? 'SELECT asset_id, details FROM asset_system_info ORDER BY asset_id'
        : 'SELECT * FROM system_info ORDER BY id';
    return $db->query($query . ($lock ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_ASSOC);
}

function merge_migrated_system_info(array $incoming, array $stored, int $id): array {
    foreach ($stored as $key => $value) {
        if (array_key_exists($key, $incoming) && canonical_system_info($incoming[$key]) !== canonical_system_info($value)) {
            throw new RuntimeException('System Info values conflict for asset ' . $id . '.');
        }
        $incoming[$key] = $value;
    }
    return $incoming;
}

function canonical_system_info(mixed $value): mixed {
    if ($value instanceof stdClass) {
        $fields = (array)$value;
        ksort($fields);
        return ['object', array_map('canonical_system_info', $fields)];
    }
    if (is_array($value)) return ['array', array_map('canonical_system_info', $value)];
    return $value;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $schema = $argv[1] ?? '';
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $schema) || !in_array($argv[2] ?? '', ['--copy', '--retire-legacy'], true)) {
        fwrite(STDERR, "Usage: php asset_system_info_storage.php DATABASE --copy|--retire-legacy\n");
        exit(1);
    }
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = (int)(getenv('DB_PORT') ?: 3306);
    try {
        $db = new PDO("mysql:host=$host;port=$port;dbname=$schema;charset=utf8mb4",
            getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        echo json_encode(migrate_asset_system_info($db, $argv[2] === '--retire-legacy'), JSON_THROW_ON_ERROR) . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'System Info migration failed: ' . ($error instanceof PDOException ? $error->getCode() : $error->getMessage()) . PHP_EOL);
        exit(1);
    }
}
