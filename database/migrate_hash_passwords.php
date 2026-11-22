<?php
/**
 * One-time: convert plaintext account passwords (admin, users) to password_hash() values.
 * Safe to re-run; already-hashed rows are skipped. Signing in also upgrades a row on its own.
 *
 *   php database/migrate_hash_passwords.php            # apply
 *   php database/migrate_hash_passwords.php --dry-run  # count only
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';

$dry = in_array('--dry-run', $argv, true);
foreach (['admin', 'users'] as $table) {
    $len = $pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND COLUMN_NAME = 'password'")->fetchColumn();
    if ($len !== false && (int)$len < 255) {
        echo "$table.password is VARCHAR($len); widening to 255\n";
        if (!$dry) $pdo->exec("ALTER TABLE `$table` MODIFY `password` VARCHAR(255) NOT NULL");
    }
    $rows = $pdo->query("SELECT id, password FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    $todo = array_filter($rows, fn($r) => !inventory_password_is_hashed($r['password']));
    echo sprintf("%s: %d accounts, %d plaintext\n", $table, count($rows), count($todo));
    if ($dry || !$todo) continue;
    $pdo->beginTransaction();
    $upd = $pdo->prepare("UPDATE `$table` SET password = ? WHERE id = ? AND password = ?");
    foreach ($todo as $r) $upd->execute([inventory_password_hash((string)$r['password']), $r['id'], $r['password']]);
    $pdo->commit();
    echo "$table: hashed " . count($todo) . "\n";
}
echo $dry ? "Dry run only; nothing changed.\n" : "Done.\n";
