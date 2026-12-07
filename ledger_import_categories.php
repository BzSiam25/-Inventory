<?php

function ledger_builtin_categories(): array
{
    return [
        'server' => ['Server', 'SVR', 'fas fa-server', ['IP Server']],
        'laptop' => ['Laptop', 'LP', 'fas fa-laptop'],
        'rf-laptop' => ['RF Laptop', 'RFLP', 'fas fa-laptop'],
        'desktop_pc' => ['Desktop-PC', 'DC', 'fas fa-desktop', ['Desktop']],
        'printer' => ['Printer', 'PNTR', 'fas fa-print'],
        'scanner' => ['Scanner', 'SCN', 'fas fa-qrcode'],
        'router_and_ap' => ['Router and AP', 'RT', 'fas fa-wifi', ['Router', 'Router & AP', 'Router AP']],
        'switch' => ['Switch', 'SW', 'fas fa-network-wired', ['Network Switch']],
        'photocopier' => ['Photocopier', 'PHTR', 'fas fa-copy'],
        'dvr_nvr' => ['DVR-NVR', 'DVR', 'fas fa-video', ['DVR', 'NVR']],
        'cctv' => ['CCTV Camera', 'CCTV', 'fas fa-camera'],
        'projector' => ['Projector', 'PRJ', 'fas fa-film'],
        'pabx' => ['PABX', 'PABX', 'fas fa-phone', ['IP Telephone', 'Telephone', 'Phone']],
        'attendance_device' => ['Attendance Device', 'ATT', 'fas fa-fingerprint', ['Attendance']],
        'accessories_and_others' => ['Accessories and Others', 'OTH', 'fas fa-tools',
            ['Accessories', 'Accessories & Others', 'Product & Accessories', 'Product & Accessories Assign']],
        'smart-tv' => ['Smart TV', 'TV', 'fas fa-tags'],
        'starlink-device' => ['Starlink Device', 'STRD', 'fas fa-tags'],
        'firewall' => ['Firewall', 'FW', 'fas fa-tags'],
        'sensor' => ['Sensor', 'Sr', 'fas fa-tags'],
    ];
}

function ledger_category_slug(string $name): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
}

function ledger_register_category(PDO $pdo, string $slug, string $name, string $prefix): void
{
    $builtins = ledger_builtin_categories();
    if (isset($builtins[$slug])) {
        [$name, $prefix, $icon] = $builtins[$slug];
    } else {
        $name = trim($name);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
            || strlen($slug) > 31 || mb_strlen($name) > 31
            || ledger_category_slug($name) !== $slug
            || !preg_match('/^[a-z0-9]{1,12}$/iD', $prefix)) {
            throw new InvalidArgumentException('Enter a valid asset tag prefix for this category.');
        }
        $compact = str_replace('-', '', $slug);
        foreach ($builtins as $key => $definition) {
            [$label, $code] = $definition;
            $keys = array_merge([$key, $label], $definition[3] ?? []);
            foreach ($keys as $keyOrAlias) {
                if (str_replace('-', '', ledger_category_slug($keyOrAlias)) === $compact
                    || strcasecmp($code, $prefix) === 0) {
                    throw new InvalidArgumentException('This name or prefix belongs to a built-in category.');
                }
            }
        }
        $icon = 'fas fa-tags';
    }

    $table = str_replace('-', '_', $slug);
    $physical = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) IN (?, ?)');
    $physical->execute([$slug, $table]);
    if ($physical->fetchColumn() || in_array($table, ['scrap', 'scrab', 'recycle_bin', 'system_info'], true)) {
        throw new InvalidArgumentException('This sheet name is reserved.');
    }

    // Existing category metadata takes priority, including on retries. The unique
    // slug also prevents simultaneous uploads from creating the same category twice.
    $find = $pdo->prepare('SELECT slug, short_name FROM categories WHERE REPLACE(slug, \'-\', \'_\') = ? OR LOWER(REPLACE(REPLACE(name, \' \', \'_\'), \'-\', \'_\')) = ?');
    $find->execute([$table, $table]);
    $matches = $find->fetchAll(PDO::FETCH_ASSOC);
    if ($matches) {
        if (count($matches) === 1 && strcasecmp((string) $matches[0]['short_name'], $prefix) === 0) {
            return;
        }
        throw new InvalidArgumentException('This category has changed. Reload Upload and preview the ledger again.');
    }
    $usedPrefix = $pdo->prepare('SELECT 1 FROM categories WHERE short_name = ? LIMIT 1');
    $usedPrefix->execute([$prefix]);
    if ($usedPrefix->fetchColumn()) {
        throw new InvalidArgumentException('This asset tag prefix is already used by another category.');
    }
    $insert = $pdo->prepare("INSERT INTO categories (name, slug, icon_class, status, short_name)
        VALUES (?, ?, ?, 'active', ?) ON DUPLICATE KEY UPDATE slug = slug");
    $insert->execute([$name, $slug, $icon, $prefix]);
    $find->execute([$table, $table]);
    $matches = $find->fetchAll(PDO::FETCH_ASSOC);
    if (count($matches) !== 1 || strcasecmp((string) $matches[0]['short_name'], $prefix) !== 0) {
        throw new InvalidArgumentException('This category has changed. Reload Upload and preview the ledger again.');
    }
}
