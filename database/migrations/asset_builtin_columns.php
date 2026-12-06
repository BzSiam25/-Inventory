<?php

// Add Column uses its own registry. Only these existing asset fields are migrated.
const INVENTORY_ASSET_BUILTIN_COLUMNS = [
    'h_w_replace_history', 'processor', 'ram', 'nv', 'ssd', 'hdd', 'display_size',
    'existing_user', 'existing_user_id', 'existing_user_designation', 'existing_section',
    'existing_dept', 'existing_company', 'purchased_for_user', 'purchased_for_user_id',
    'purchased_for_user_designation', 'purchased_for_dept', 'purchased_for_user_company',
    'orig_ndex',
];

function inventory_asset_builtin_schema(PDO $pdo): array
{
    return array_column($pdo->query('SHOW FULL COLUMNS FROM assets')->fetchAll(PDO::FETCH_ASSOC), null, 'Field');
}

function inventory_asset_builtin_json_value(string $json, string $column): string
{
    $value = "JSON_EXTRACT($json, '$.$column')";
    return "CASE WHEN JSON_TYPE($value) = 'NULL' THEN NULL ELSE JSON_UNQUOTE($value) END";
}

function inventory_asset_builtin_registry_query(string $asset): string
{
    $category = "CASE WHEN UPPER($asset.unique_code) = 'RFLP' THEN 'rf_laptop'
        ELSE REPLACE(LOWER(c.slug), '-', '_') END";
    return "FROM categories c JOIN custom_columns cc
        ON CONVERT(REPLACE(LOWER(cc.category_slug), '-', '_') USING utf8mb4) COLLATE utf8mb4_unicode_ci
            = CONVERT(($category) USING utf8mb4) COLLATE utf8mb4_unicode_ci
        WHERE c.id = $asset.category_id
          AND (cc.company_code IS NULL OR cc.company_code = ''
              OR CONVERT(cc.company_code USING utf8mb4) COLLATE utf8mb4_unicode_ci
                 = CONVERT($asset.company_code USING utf8mb4) COLLATE utf8mb4_unicode_ci)
          AND (cc.entry_section IS NULL OR cc.entry_section <> 'system_info')";
}

function inventory_migrate_asset_builtin_columns(PDO $pdo): array
{
    if ($pdo->inTransaction()) {
        throw new LogicException('Run the asset column migration outside a transaction.');
    }
    if ((int)$pdo->query("SELECT GET_LOCK(CONCAT('inventory_assets_', MD5(DATABASE())), 15)")->fetchColumn() !== 1) {
        throw new RuntimeException('Another session is running the asset column migration.');
    }
    $sqlMode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    try {
        $strictMode = implode(',', array_unique(array_filter([...explode(',', $sqlMode), 'STRICT_ALL_TABLES'])));
        $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($strictMode));
        $schema = inventory_asset_builtin_schema($pdo);
        $missing = array_diff(INVENTORY_ASSET_BUILTIN_COLUMNS, array_keys($schema));
        if ($missing) {
            $clauses = array_map(static fn(string $column): string => "ADD COLUMN $column LONGTEXT NULL", $missing);
            $pdo->exec('ALTER TABLE assets ' . implode(', ', $clauses));
        }

        // Existing generated columns already synchronize themselves.
        $writable = array_values(array_filter(
            INVENTORY_ASSET_BUILTIN_COLUMNS,
            static fn(string $column): bool => !preg_match('/(?:STORED|VIRTUAL|PERSISTENT) GENERATED/i', $schema[$column]['Extra'] ?? '')
        ));
        if (!$writable) {
            return ['columns_added' => count($missing), 'assets_backfilled' => 0];
        }

        require_once __DIR__ . '/../../custom_columns_helper.php';
        ensure_custom_columns_table($pdo);
        $triggerRegistry = inventory_asset_builtin_registry_query('NEW');
        $triggers = $pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'assets'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['INSERT', 'UPDATE'] as $event) {
            $trigger = 'inventory_asset_builtin_' . strtolower($event);
            if (in_array($trigger, $triggers, true)) {
                continue;
            }
            $body = [];
            foreach ($writable as $column) {
                $target = "NEW.$column";
                $value = inventory_asset_builtin_json_value('NEW.custom_fields', $column);
                if ($event === 'INSERT') {
                    $statement = "IF $target IS NULL THEN SET $target = $value;
                        ELSEIF JSON_EXTRACT(NEW.custom_fields, '$.$column') IS NULL THEN
                            SET NEW.custom_fields = JSON_SET(COALESCE(NEW.custom_fields, '{}'), '$.$column', $target);
                        END IF;";
                } else {
                    $before = inventory_asset_builtin_json_value('OLD.custom_fields', $column);
                    $statement = "IF NOT (BINARY $target <=> BINARY OLD.$column) THEN
                            IF NOT (BINARY $target <=> BINARY ($value)) THEN
                                SET NEW.custom_fields = JSON_SET(COALESCE(NEW.custom_fields, '{}'), '$.$column', $target);
                            END IF;
                        ELSEIF NOT (BINARY ($before) <=> BINARY ($value)) THEN
                            SET $target = $value;
                        END IF;";
                }
                $body[] = "IF FIND_IN_SET('$column', registered_fields) = 0 THEN $statement END IF;";
            }
            $keys = "'" . implode("', '", $writable) . "'";
            $statements = "SELECT COALESCE(GROUP_CONCAT(DISTINCT cc.column_name), '') INTO registered_fields
                $triggerRegistry AND cc.column_name IN ($keys); " . implode(' ', $body);
            if ($event === 'UPDATE') {
                $statements = 'IF COALESCE(@inventory_asset_builtin_backfill, 0) = 0 THEN ' . $statements . ' END IF;';
            }
            $pdo->exec("CREATE TRIGGER $trigger BEFORE $event ON assets FOR EACH ROW
                BEGIN DECLARE registered_fields TEXT; $statements END");
        }

        $assignments = ['updated_at = updated_at'];
        $pending = [];
        $backfillRegistry = inventory_asset_builtin_registry_query('assets');
        foreach ($writable as $column) {
            $value = inventory_asset_builtin_json_value('custom_fields', $column);
            $needsValue = "$column IS NULL AND ($value) IS NOT NULL
                AND NOT EXISTS (SELECT 1 $backfillRegistry AND cc.column_name = '$column')";
            $assignments[] = "$column = CASE WHEN $needsValue THEN $value ELSE $column END";
            $pending[] = "($needsValue)";
        }
        // Backfill should never rewrite the original JSON, even with an existing typed column.
        $pdo->exec('SET @inventory_asset_builtin_backfill = 1');
        try {
            $backfilled = $pdo->exec('UPDATE assets SET ' . implode(', ', $assignments)
                . ' WHERE custom_fields IS NOT NULL AND (' . implode(' OR ', $pending) . ')');
        } finally {
            $pdo->exec('SET @inventory_asset_builtin_backfill = NULL');
        }
        return ['columns_added' => count($missing), 'assets_backfilled' => $backfilled];
    } finally {
        try {
            $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($sqlMode));
        } finally {
            $pdo->query("SELECT RELEASE_LOCK(CONCAT('inventory_assets_', MD5(DATABASE())))")->closeCursor();
        }
    }
}
