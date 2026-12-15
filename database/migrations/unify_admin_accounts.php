<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../../super_admin_account_helper.php';

$schema = $argv[1] ?? '';
$backup = $argv[2] ?? '';
if (!preg_match('/^inventory_(?:db|qa(?:_[a-z0-9]+)*)$/D', $schema)
    || !is_file($backup) || filesize($backup) === 0) {
    fwrite(STDERR, "Usage: php unify_admin_accounts.php DATABASE VERIFIED_DATABASE_BACKUP\n");
    exit(1);
}

$config = require __DIR__ . '/../../config/database.php';
$db = new PDO("mysql:host={$config['host']};port={$config['port']};dbname=$schema;charset=utf8mb4",
    $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ((int)$db->query("SELECT GET_LOCK(CONCAT(DATABASE(), ':unify_admin_accounts'), 10)")->fetchColumn() !== 1) {
    throw new RuntimeException('Could not acquire the account migration lock.');
}

$tables = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
if (in_array('admin_accounts_previous', $tables, true) || in_array('admin_company_accounts_previous', $tables, true)) {
    throw new RuntimeException('A completed table swap has retained legacy tables. Verify the new admin table before retiring them.');
}
if (!in_array('users', $tables, true)) {
    $db->query('SELECT role, super_identity, module_permissions FROM admin LIMIT 0');
    echo "Account tables are already unified.\n";
    echo 'Super Admin details filled for ' . inventory_backfill_super_admin_details($db) . " account(s).\n";
    exit;
}
if ($db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
    WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN ('admin','users')")->fetchColumn()
    || $db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
    WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('admin','users')")->fetchColumn()) {
    throw new RuntimeException('Review custom account table relationships before migrating.');
}

$columns = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
$permissions = in_array('module_permissions', $columns, true) ? 'module_permissions' : 'NULL';
$db->query('SELECT role, factory_name, designation, department FROM users LIMIT 0');
$db->exec("CREATE TABLE admin_accounts_next (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    emp_id VARCHAR(50) DEFAULT NULL,
    name VARCHAR(255) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    role ENUM('super_admin','admin','moderator') NOT NULL DEFAULT 'moderator',
    factory_name VARCHAR(50) DEFAULT NULL,
    designation VARCHAR(100) DEFAULT NULL,
    department VARCHAR(100) DEFAULT NULL,
    module_permissions LONGTEXT DEFAULT NULL,
    super_identity TINYINT AS (role = 'super_admin') STORED,
    UNIQUE KEY admin_account_identity (emp_id, super_identity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$swapped = false;
$verify = static function (string $target, string $previousSuper, string $previousCompany, int $offset) use ($db, $permissions): void {
    $checks = [
        $previousSuper => [0, "$target.role='super_admin'", []],
        $previousCompany => [$offset, "$target.role=$previousCompany.role", ['factory_name','designation','department']],
    ];
    foreach ($checks as $source => [$base, $roleMatch, $details]) {
        $matches = [$roleMatch];
        foreach (array_merge(['emp_id','name','password','created_at','updated_at'], $details) as $field) {
            $matches[] = "BINARY $target.$field <=> BINARY $source.$field";
        }
        if ($source === $previousCompany) {
            $matches[] = $permissions === 'NULL' ? "$target.module_permissions IS NULL"
                : "BINARY $target.module_permissions <=> BINARY $source.module_permissions";
        }
        $saved = $db->query("SELECT COUNT(*) FROM $source JOIN $target
            ON $target.id=$source.id+$base WHERE " . implode(' AND ', $matches))->fetchColumn();
        if ((int)$saved !== (int)$db->query("SELECT COUNT(*) FROM $source")->fetchColumn()) {
            throw new RuntimeException("Account verification failed for $source. Original tables were retained.");
        }
    }
};
try {
    $db->exec('LOCK TABLES admin WRITE, users WRITE, admin_accounts_next WRITE');
    try {
        $offset = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM admin')->fetchColumn();
        $super = $db->exec("INSERT INTO admin_accounts_next (id,emp_id,name,password,created_at,updated_at,role)
            SELECT id,emp_id,name,password,created_at,updated_at,'super_admin' FROM admin");
        $company = $db->exec("INSERT INTO admin_accounts_next
            (id,emp_id,name,password,created_at,updated_at,role,factory_name,designation,department,module_permissions)
            SELECT id+$offset,CAST(emp_id AS CHAR),name,password,created_at,updated_at,role,factory_name,designation,department,$permissions
            FROM users");
        $verify('admin_accounts_next', 'admin', 'users', $offset);
    } finally {
        $db->exec('UNLOCK TABLES');
    }
    // Run during maintenance. MariaDB cannot rename these tables while LOCK TABLES is active.
    $db->exec('RENAME TABLE admin TO admin_accounts_previous, users TO admin_company_accounts_previous, admin_accounts_next TO admin');
    $swapped = true;
    $verify('admin', 'admin_accounts_previous', 'admin_company_accounts_previous', $offset);
    $profiles = inventory_backfill_super_admin_details($db);
    $db->exec('DROP TABLE admin_accounts_previous, admin_company_accounts_previous');
    echo "Verified migration preserved $super Super Admin and $company company account rows. Legacy users table removed.\n";
    echo "Super Admin details filled for $profiles account(s).\n";
} finally {
    if (!$swapped) $db->exec('DROP TABLE admin_accounts_next');
}
