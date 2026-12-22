<?php
require_once __DIR__ . '/stock_catalog_helper.php';
if(defined('INVENTORY_CONFIG_LOADED'))return;
define('INVENTORY_CONFIG_LOADED',true);
require_once __DIR__.'/password_helper.php';
require_once __DIR__.'/category_icon_helper.php';
require_once __DIR__.'/stock_purchase_provenance.php';
require_once __DIR__.'/requisition_number_helper.php';
require_once __DIR__.'/asset_category_search.php';
require_once __DIR__.'/asset_column_labels.php';
require_once __DIR__.'/asset_ledger_fields.php';
require_once __DIR__.'/asset_condition_routing.php';
// config.php
require_once __DIR__ . '/config/app.php';

// Environment variables or ignored deployment-only overrides; never ship live keys.
$private_security_file=__DIR__.'/config/security.local.php';
$private_security=is_file($private_security_file)?require $private_security_file:[];
foreach(['ADMIN_SECRET_KEY','ADMIN_BACKUP_SECRET_KEY'] as $key){
    if(!defined($key))define($key,getenv($key)!==false?getenv($key):($private_security[$key]??''));
}
if (!defined('ASSET_APPROVAL_PAYLOAD_KEY')) {
    $assetApprovalEnvironmentKey = getenv('ASSET_APPROVAL_PAYLOAD_KEY');
    $assetApprovalKeyFile = __DIR__ . '/config/asset_approval.local.php';
    define('ASSET_APPROVAL_PAYLOAD_KEY', $assetApprovalEnvironmentKey !== false ? $assetApprovalEnvironmentKey
        : (is_file($assetApprovalKeyFile) ? require $assetApprovalKeyFile : ($private_security['ASSET_APPROVAL_PAYLOAD_KEY'] ?? '')));
    unset($assetApprovalEnvironmentKey, $assetApprovalKeyFile);
}
unset($private_security,$private_security_file);

/**
 * Format a date/datetime value for display as Y-M-d (e.g. 2026-Aug-08).
 * Returns '' for empty / '0000-00-00' values.
 */
if (!function_exists('fmt_date')) {
    function fmt_date($value) {
        if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '';
        $ts = strtotime($value);
        if ($ts === false) return '';
        return date('Y-M-d', $ts);
    }
}

if (!function_exists('fmt_date_time')) {
    function fmt_date_time($value) {
        if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '';
        $ts = strtotime($value);
        if ($ts === false) return '';
        return date('Y-M-d h:i A', $ts);
    }
}

if (!function_exists('get_employee_designation_by_id')) {
    function get_employee_designation_by_id($pdo, $emp_id) {
        static $cache = [];
        $emp_id = trim((string)$emp_id);
        if ($emp_id === '' || strtolower($emp_id) === 'n/a' || strtolower($emp_id) === 'none' || strtolower($emp_id) === 'null') {
            return '';
        }
        if (array_key_exists($emp_id, $cache)) {
            return $cache[$emp_id];
        }
        $cache[$emp_id] = '';
        try {
            if ($pdo instanceof PDO) {
                $stmt = $pdo->prepare("SELECT designation FROM employee_info WHERE emp_id = ? LIMIT 1");
                $stmt->execute([$emp_id]);
                $val = $stmt->fetchColumn();
                if ($val !== false && $val !== null) {
                    $cache[$emp_id] = trim((string)$val);
                }
            }
        } catch (\Throwable $e) {}
        return $cache[$emp_id];
    }
}

// === CENTRALIZED DATABASE VIRTUALIZATION LAYER (PHASE 4) ===

if (!class_exists('MockStatement')) {
class MockStatement {
    private $data;
    private $index = 0;

    public function __construct($data) {
        $this->data = $data;
    }
    public function fetchAll($mode = null, ...$args) {
        if ($mode === PDO::FETCH_COLUMN || $mode === 7) {
            return $this->data;
        }
        $out = [];
        foreach ($this->data as $c) {
            $out[] = [
                'Field' => $c,
                0 => $c,
                'Type' => 'varchar(255)',
                'Null' => 'YES',
                'Key' => '',
                'Default' => null,
                'Extra' => ''
            ];
        }
        return $out;
    }
    public function fetch($mode = PDO::FETCH_DEFAULT, $cursorOrient = PDO::FETCH_ORI_NEXT, $cursorOffset = 0) {
        if ($this->index >= count($this->data)) {
            return false;
        }
        $col = $this->data[$this->index++];
        return [
            'Field' => $col,
            0 => $col,
            'Type' => 'varchar(255)',
            'Null' => 'YES',
            'Key' => '',
            'Default' => null,
            'Extra' => ''
        ];
    }
    public function fetchColumn($col = 0) {
        if ($this->index >= count($this->data)) {
            return false;
        }
        return $this->data[$this->index++];
    }
    public function rowCount() {
        return count($this->data);
    }
    public function execute($params = null) {
        return true;
    }
}
}

if (!class_exists('InventorySchemaException')) {
    class InventorySchemaException extends RuntimeException {}
}

require_once __DIR__.'/company_scope.php';

if (!class_exists('CentralizedPDOWrapper')) {
class CentralizedPDOWrapper extends PDO {
    private $category_tables = [];

    public function __construct($dsn, $username, $password, $options = []) {
        parent::__construct($dsn, $username, $password, $options);
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Validate the current centralized schema before any page can write to
        // a different/legacy database with the same name. LIMIT 0 reads no data.
        try {
            parent::query("SELECT c.id, c.slug, c.short_name, a.id, a.category_id,
                co.company_code, u.role, u.module_permissions, u.super_identity
                FROM categories c, assets a, companies co, admin u LIMIT 0");
        } catch (PDOException $e) {
            if (in_array($e->errorInfo[0] ?? '', ['42S02', '42S22'], true)) {
                throw new InventorySchemaException(
                    'The selected database is missing the current inventory tables or columns. '
                    . 'Check config/database.php and select the existing current database. '
                    . 'Do not overwrite it with an older SQL dump.', 0, $e
                );
            }
            throw $e;
        }
        $this->category_tables = $this->getCategoryTablesList();
    }

    public function isSuperAdminEmployee(string $employee): bool {
        $q=parent::prepare('SELECT 1 FROM admin WHERE super_identity=1 AND emp_id=? LIMIT 1');$q->execute([$employee]);return (bool)$q->fetchColumn();
    }

    /** Return only the verified procurement identifiers for an office-owned upgrade source. */
    public function assetUpgradeOriginIdentifiers(string $office, string $source, int $id): array
    {
        if (!check_company_access($office)) {
            return [];
        }
        $originOffice = '';
        if ($source === 'old') {
            $read = $this->prepare('SELECT custom_fields FROM assets WHERE id = ? AND company_code = ?
                AND delete_flag = 0 AND scrap_flag = 0 AND transfer_flag = 0');
            $read->execute([$id, $office]);
            $fields = json_decode((string)$read->fetchColumn(), true) ?: [];
            if (($fields['return_stock']['state'] ?? '') !== 'available') {
                return [];
            }
            $stockId = (int)($fields['stock_in_id'] ?? $fields['source_stock_in_id'] ?? 0);
            $originOffice = (string)($fields['registration_stock_office'] ?? '');
        } elseif ($source === 'new') {
            $read = $this->prepare('SELECT id FROM stock_in WHERE id = ? AND company_code = ?');
            $read->execute([$id, $office]);
            $stockId = (int)$read->fetchColumn();
        } else {
            return [];
        }
        if (!$stockId) {
            return [];
        }
        $read = parent::prepare("SELECT s.id AS original_stock_in_id, r.requisition_id, i.id AS requisition_item_id
            FROM stock_in s
            LEFT JOIN requisition_items i ON i.id = s.requisition_item_id
            JOIN product_requisition r ON r.requisition_id = COALESCE(i.requisition_id, NULLIF(s.requisition_id, ''))
            WHERE s.id = ? AND (? = '' OR s.company_code = ?)
              AND (COALESCE(s.requisition_id, '') = '' OR s.requisition_id = r.requisition_id)");
        $read->execute([$stockId, $originOffice, $originOffice]);
        return $read->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function officeTransferTagExists(string $tag, int $exceptId): bool {
        $q=parent::prepare('SELECT 1 FROM assets WHERE purbani_serial_number=? AND id<>? LIMIT 1');
        $q->execute([$tag,$exceptId]);return (bool)$q->fetchColumn();
    }

    /** Next sequential serial number for a product category/code in the destination office (unscoped). */
    public function officeTransferNextSerial(string $company, int $categoryId, string $code, int $exceptId): int {
        $prefix = $company . '-' . $code . '-';
        $like = $prefix . '%';
        $q = parent::prepare("
            SELECT GREATEST(
                COALESCE((
                    SELECT MAX(CASE
                        WHEN serial_no IS NOT NULL AND serial_no > 0 THEN serial_no
                        WHEN purbani_serial_number LIKE ? AND SUBSTRING_INDEX(purbani_serial_number, '-', -1) REGEXP '^[0-9]+$'
                            THEN CAST(SUBSTRING_INDEX(purbani_serial_number, '-', -1) AS UNSIGNED)
                        ELSE 0
                    END)
                    FROM assets
                    WHERE id <> ? AND company_code = ? AND (category_id = ? OR UPPER(unique_code) = UPPER(?))
                ), 0),
                COALESCE((
                    SELECT MAX(CASE
                        WHEN SUBSTRING_INDEX(purbani_serial_number, '-', -1) REGEXP '^[0-9]+$'
                            THEN CAST(SUBSTRING_INDEX(purbani_serial_number, '-', -1) AS UNSIGNED)
                        ELSE 0
                    END)
                    FROM assets
                    WHERE id <> ? AND purbani_serial_number LIKE ?
                ), 0),
                COALESCE((
                    SELECT MAX(CASE
                        WHEN SUBSTRING_INDEX(purbani_serial_number, '-', -1) REGEXP '^[0-9]+$'
                            THEN CAST(SUBSTRING_INDEX(purbani_serial_number, '-', -1) AS UNSIGNED)
                        ELSE 0
                    END)
                    FROM stock_in
                    WHERE purbani_serial_number LIKE ?
                ), 0)
            )
        ");
        $q->execute([$like, $exceptId, $company, $categoryId, $code, $exceptId, $like, $like]);
        return max(1, ((int)$q->fetchColumn()) + 1);
    }

    private function getCategoryTablesList() {
        static $tables = null;
        if ($tables === null) {
            try {
                $stmt = parent::query("SELECT slug, name FROM categories");
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $tables = [];
                foreach ($rows as $r) {
                    $slug_clean = strtolower(trim($r['slug'] ?? ''));
                    $name_clean = strtolower(trim($r['name'] ?? ''));
                    if ($slug_clean !== '') {
                        $tables[] = $slug_clean;
                        $norm_s = str_replace('-', '_', $slug_clean);
                        $tables[] = $norm_s;
                        $space_s = str_replace(['-', '_'], ' ', $slug_clean);
                        $tables[] = $space_s;
                    }
                    if ($name_clean !== '') {
                        $tables[] = $name_clean;
                        $norm_n = str_replace(['-', ' '], '_', $name_clean);
                        $tables[] = $norm_n;
                        $tables[] = str_replace(['_', ' '], '-', $name_clean);
                    }
                }
            } catch (Exception $e) {
                $tables = [];
            }
            $defaults = [
                'server', 'laptop', 'rf_laptop', 'rf-laptop', 'desktop_pc', 'desktop-pc', 'desktop pc', 'printer', 'scanner',
                'router_and_ap', 'router-and-ap', 'router and ap', 'switch', 'photocopier', 'dvr_nvr', 
                'dvr-nvr', 'dvr nvr', 'cctv', 'cctv camera', 'projector', 'pabx', 'attendance_device', 
                'attendance-device', 'attendance device', 'accessories_and_others', 'accessories-and-others', 'accessories and others',
                'smart_tv', 'smart-tv', 'smart tv', 'cooling_fan', 'cooling-fan', 'cooling fan', 'robotic_cat', 
                'robotic-cat', 'robotic cat', 'starlink_device', 'starlink-device', 'starlink device', 'cat_dog', 'cat-dog', 'cat dog', 
                'firewall', 'sensor'
            ];
            foreach ($defaults as $d) {
                if (!in_array($d, $tables)) {
                    $tables[] = $d;
                }
            }
            $tables = array_values(array_diff(array_unique(array_filter($tables)), ['asset_system_info', 'system_info']));
            // Sort by length descending so longer composite names match first
            usort($tables, function($a, $b) {
                return strlen($b) - strlen($a);
            });
        }
        return $tables;
    }

    public function prepare($sql, $options = []) {
        $clean_sql = preg_replace('/\s+/', ' ', trim($sql));
        if (preg_match('/^(?:SHOW\s+(?:FULL\s+)?COLUMNS\s+FROM|SHOW\s+FIELDS\s+FROM|DESCRIBE|DESC|EXPLAIN)\s+[`"\'\s]*([^;`"\'\(\)]+|[`"][^`"]+[`"])/i', $clean_sql, $matches)) {
            $table_raw = strtolower(trim(str_replace(['`', '"', "'"], '', $matches[1])));
            $table = str_replace(['-', ' '], '_', $table_raw);
            $category_tables = $this->getCategoryTablesList();
            if (in_array($table_raw, $category_tables) || in_array($table, $category_tables)) {
                $rewriter = new SQLRewriter($this, $category_tables);
                $columns = $rewriter->getTableColumns($table);
                return new MockStatement($columns);
            }
        }

        $rewriter = new SQLRewriter($this, $this->getCategoryTablesList());
        $res = $rewriter->rewrite($sql);
        if ($res['rewritten']) {
            $stmt = parent::prepare(InventoryCompanyScope::sql($this, $res['sql']), $options);
            $stmt = new InventoryCompanyStatement($stmt,$this,$res['sql'],fn($query)=>parent::prepare($query));
            return new CentralizedPDOStatementWrapper($stmt, $res['mapping'], $this);
        }
        return new InventoryCompanyStatement(parent::prepare(InventoryCompanyScope::sql($this, $sql), $options),$this,$sql,fn($query)=>parent::prepare($query));
    }

    public function query($sql, $fetchMode = null, ...$fetchModeArgs) {
        $clean_sql = preg_replace('/\s+/', ' ', trim($sql));
        if (preg_match('/^(?:SHOW\s+(?:FULL\s+)?COLUMNS\s+FROM|SHOW\s+FIELDS\s+FROM|DESCRIBE|DESC|EXPLAIN)\s+[`"\'\s]*([^;`"\'\(\)]+|[`"][^`"]+[`"])/i', $clean_sql, $matches)) {
            $table_raw = strtolower(trim(str_replace(['`', '"', "'"], '', $matches[1])));
            $table = str_replace(['-', ' '], '_', $table_raw);
            $category_tables = $this->getCategoryTablesList();
            if (in_array($table_raw, $category_tables) || in_array($table, $category_tables)) {
                $rewriter = new SQLRewriter($this, $category_tables);
                $columns = $rewriter->getTableColumns($table);
                return new MockStatement($columns);
            }
        }

        $rewriter = new SQLRewriter($this, $this->getCategoryTablesList());
        $res = $rewriter->rewrite($sql);
        InventoryCompanyScope::guard($this,$res['sql'],[],fn($query)=>parent::prepare($query));
        if ($fetchMode !== null) {
            return parent::query(InventoryCompanyScope::sql($this, $res['sql']), $fetchMode, ...$fetchModeArgs);
        }
        return parent::query(InventoryCompanyScope::sql($this, $res['sql']));
    }

    public function exec($sql) {
        $clean_sql = preg_replace('/\s+/', ' ', trim($sql));
        if (preg_match('/^ALTER\s+TABLE\s+[`"\'\s]*([^;`"\'\(\)\s]+|[`"][^`"]+[`"])/i', $clean_sql, $matches)) {
            $table_raw = strtolower(trim(str_replace(['`', '"', "'"], '', $matches[1])));
            $table = str_replace(['-', ' '], '_', $table_raw);
            $category_tables = $this->getCategoryTablesList();
            if (in_array($table_raw, $category_tables) || in_array($table, $category_tables)) {
                return 1;
            }
        }

        $rewriter = new SQLRewriter($this, $this->getCategoryTablesList());
        $res = $rewriter->rewrite($sql);
        InventoryCompanyScope::guard($this,$res['sql'],[],fn($query)=>parent::prepare($query));
        return parent::exec(InventoryCompanyScope::sql($this, $res['sql']));
    }
}
}

if (!class_exists('CentralizedPDOStatementWrapper')) {
class CentralizedPDOStatementWrapper {
    private $stmt;
    private $mapping;
    private $pdo;
    private $bound_params = [];
    private $last_row_count = null;
    private $last_error_info = null;
    private ?int $savedAssetId = null;
    private bool $assetEntryReuseRestricted = false;
    private ?int $expectedAssetEntryId = null;

    public function restrictAssetEntryReuse(?int $assetId): void {
        $this->assetEntryReuseRestricted = true;
        $this->expectedAssetEntryId = $assetId;
    }

    public function savedAssetId(): ?int {
        return $this->savedAssetId;
    }

    public function assetEntryFields(?array $params = null): array {
        if ($this->mapping['type'] !== 'INSERT' || empty($this->mapping['category_id'])) {
            throw new RuntimeException('This asset category is unavailable.');
        }
        $fields = [];
        $columns = $this->mapping['standard_params'] + $this->mapping['custom_params'];
        foreach ($params ?? $this->bound_params as $parameter => $value) {
            $placeholder = is_int($parameter) ? ($this->mapping['pos_map'][$parameter] ?? '') : ':' . ltrim($parameter, ':');
            if (isset($columns[$placeholder])) $fields[$columns[$placeholder]] = $value;
        }
        return [(int)$this->mapping['category_id'], $fields];
    }

    public function setAssetEntryError(string $message): void {
        $this->last_error_info = [null, null, $message];
    }

    public function __construct($stmt, $mapping, $pdo = null) {
        $this->stmt = $stmt;
        $this->mapping = $mapping;
        $this->pdo = $pdo;
    }

    public function bindValue($param, $value, $type = PDO::PARAM_STR) {
        $this->bound_params[$param] = $value;
        return $this->stmt->bindValue($param, $value, $type);
    }

    public function bindParam($param, &$var, $type = PDO::PARAM_STR, $maxLength = null, $driverOptions = null) {
        $this->bound_params[$param] = &$var;
        return $this->stmt->bindParam($param, $var, $type, $maxLength, $driverOptions);
    }

    public function execute($params = null) {
        $this->savedAssetId = null;
        if ($this->mapping['type'] === 'INSERT' || $this->mapping['type'] === 'UPDATE') {
            $original_params = $params !== null ? $params : $this->bound_params;
            
            $is_positional = false;
            if (!empty($original_params)) {
                $keys = array_keys($original_params);
                $is_positional = is_int($keys[0]);
            }
            
            $normalized_params = [];
            if ($is_positional) {
                $pos_idx = 0;
                foreach ($original_params as $val) {
                    if (isset($this->mapping['pos_map'][$pos_idx])) {
                        $p_name = $this->mapping['pos_map'][$pos_idx];
                        $normalized_params[$p_name] = $val;
                    }
                    $pos_idx++;
                }
            } else {
                foreach ($original_params as $key => $val) {
                    $norm_key = (is_string($key) && $key !== '' && $key[0] === ':') ? $key : ":$key";
                    $normalized_params[$norm_key] = $val;
                }
            }

            $assets_params = [];
            $custom_data = [];

            if ($this->mapping['type'] === 'INSERT') {
                $assets_params[':category_id'] = $this->mapping['category_id'];
            }

            foreach ($normalized_params as $key => $val) {
                if (isset($this->mapping['standard_params'][$key])) {
                    $assets_params[$key] = $val;
                } elseif (isset($this->mapping['custom_params'][$key])) {
                    $col_name = $this->mapping['custom_params'][$key];
                    $custom_data[$col_name] = $val;
                    if ($this->mapping['type'] === 'UPDATE') {
                        $assets_params[$key] = $val;
                    }
                } else {
                    $assets_params[$key] = $val;
                }
            }

            if ($this->mapping['type'] === 'INSERT') {
                $assets_params[':custom_fields'] = !empty($custom_data) ? json_encode($custom_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            }

            $conditionParameter = array_search('present_condition', $this->mapping['standard_params'], true);
            $destination = $conditionParameter !== false ? asset_condition_destination($assets_params[$conditionParameter] ?? null) : null;
            if ($destination === null) return $this->executeAssetWrite($assets_params, $custom_data);

            return asset_condition_transaction($this->pdo, function () use ($assets_params, $custom_data) {
                $ids = [];
                if ($this->mapping['type'] === 'UPDATE') {
                    $where = $this->mapping['asset_update_where'];
                    preg_match_all('/(?<!:):[a-zA-Z_]\w*/', $where, $matches);
                    $lookup = $this->pdo->prepare("SELECT id FROM assets WHERE $where FOR UPDATE");
                    $lookup->execute(array_intersect_key($assets_params, array_flip($matches[0])));
                    $ids = $lookup->fetchAll(PDO::FETCH_COLUMN);
                }
                if (!$this->executeAssetWrite($assets_params, $custom_data, true)) return false;
                if ($this->savedAssetId !== null) $ids[] = $this->savedAssetId;
                $selectedStockId = $this->mapping['type'] === 'INSERT' ? (int)($_POST['stock_in_id'] ?? 0) : 0;
                foreach ($ids as $id) route_asset_condition($this->pdo, (int)$id, $selectedStockId);
                return true;
            });
        }
        $exec_res = $this->stmt->execute($params);
        $this->last_row_count = $this->stmt->rowCount();
        $this->last_error_info = $this->stmt->errorInfo();
        return $exec_res;
    }

    private function executeAssetWrite(array $assets_params, array $custom_data, bool $routingCondition = false): bool {
        // Duplicate prevention & In-Stock asset assignment handling
        if ($this->mapping['type'] === 'INSERT') {
            $is_stock_in_proc = (isset($_POST['submit_stock_in']) || (isset($_SERVER['PHP_SELF']) && basename($_SERVER['PHP_SELF']) === 'stock_in.php'));
            $cat_id = $this->mapping['category_id'] ?? null;
            $existing_asset = null;

            if ($this->pdo && $cat_id && !$is_stock_in_proc) {
                // Check 1: Hidden stock_in_ref_serial (Purbani serial of stocked item)
                $ref_serial = trim($_POST['stock_in_ref_serial'] ?? '');
                if (!empty($ref_serial)) {
                    $st = $this->pdo->prepare("SELECT * FROM assets WHERE purbani_serial_number = ? AND category_id = ? AND delete_flag = 0 LIMIT 1");
                    $st->execute([$ref_serial, $cat_id]);
                    $existing_asset = $st->fetch(PDO::FETCH_ASSOC);
                    if (!$existing_asset) {
                        $st = $this->pdo->prepare("SELECT * FROM assets WHERE purbani_serial_number = ? AND delete_flag = 0 LIMIT 1");
                        $st->execute([$ref_serial]);
                        $existing_asset = $st->fetch(PDO::FETCH_ASSOC);
                    }
                }

                // Check 2: Match by stock_in_id if not found yet
                if (!$existing_asset && !empty($_POST['stock_in_id'])) {
                    $st_id = (int)$_POST['stock_in_id'];
                    $st = $this->pdo->prepare("SELECT purbani_serial_number, prd_serial_number FROM stock_in WHERE id = ?");
                    $st->execute([$st_id]);
                    $st_row = $st->fetch(PDO::FETCH_ASSOC);
                    if ($st_row) {
                        if (!empty($st_row['purbani_serial_number'])) {
                            $st2 = $this->pdo->prepare("SELECT * FROM assets WHERE purbani_serial_number = ? AND delete_flag = 0 LIMIT 1");
                            $st2->execute([$st_row['purbani_serial_number']]);
                            $existing_asset = $st2->fetch(PDO::FETCH_ASSOC);
                        }
                        if (!$existing_asset && !empty($st_row['prd_serial_number']) && !in_array(strtolower(trim($st_row['prd_serial_number'])), ['n/a', 'na', 'none', 'null', '0', '-'])) {
                            $st2 = $this->pdo->prepare("SELECT * FROM assets WHERE prd_serial_number = ? AND category_id = ? AND present_condition = 'In Stock' AND delete_flag = 0 LIMIT 1");
                            $st2->execute([trim($st_row['prd_serial_number']), $cat_id]);
                            $existing_asset = $st2->fetch(PDO::FETCH_ASSOC);
                        }
                    }
                }

                // Check 3: Match by manufacturer serial number (prd_serial_number) for 'In Stock' asset
                $mfg_sn = trim($assets_params[':prd_serial_number'] ?? $_POST['prd_serial_number'] ?? '');
                if (!$existing_asset && !empty($mfg_sn) && !in_array(strtolower($mfg_sn), ['n/a', 'na', 'none', 'null', '0', '-', 'nil', 'unknown'])) {
                    $co_code = trim($assets_params[':company_code'] ?? $_POST['company_code'] ?? '');
                    if (!empty($co_code)) {
                        $st = $this->pdo->prepare("SELECT * FROM assets WHERE prd_serial_number = ? AND category_id = ? AND company_code = ? AND present_condition = 'In Stock' AND delete_flag = 0 LIMIT 1");
                        $st->execute([$mfg_sn, $cat_id, $co_code]);
                        $existing_asset = $st->fetch(PDO::FETCH_ASSOC);
                    }
                    if (!$existing_asset) {
                        $st = $this->pdo->prepare("SELECT * FROM assets WHERE prd_serial_number = ? AND category_id = ? AND present_condition = 'In Stock' AND delete_flag = 0 LIMIT 1");
                        $st->execute([$mfg_sn, $cat_id]);
                        $existing_asset = $st->fetch(PDO::FETCH_ASSOC);
                    }
                }

                // Check 4: Double submit protection: if an asset already exists with the newly generated or submitted purbani_serial_number
                if (!$existing_asset) {
                    $purb_sn = trim($assets_params[':purbani_serial_number'] ?? '');
                    if (!empty($purb_sn)) {
                        $st = $this->pdo->prepare("SELECT * FROM assets WHERE purbani_serial_number = ? AND category_id = ? AND delete_flag = 0 LIMIT 1");
                        $st->execute([$purb_sn, $cat_id]);
                        $existing_asset = $st->fetch(PDO::FETCH_ASSOC);
                    }
                }

                // Check 5: Double submit protection by recent manufacturer serial number (within 30 seconds)
                if (!$existing_asset && !empty($mfg_sn) && !in_array(strtolower($mfg_sn), ['n/a', 'na', 'none', 'null', '0', '-', 'nil', 'unknown'])) {
                    $st = $this->pdo->prepare("SELECT * FROM assets WHERE prd_serial_number = ? AND category_id = ? AND delete_flag = 0 AND created_at >= NOW() - INTERVAL 30 SECOND LIMIT 1");
                    $st->execute([$mfg_sn, $cat_id]);
                    $existing_asset = $st->fetch(PDO::FETCH_ASSOC);
                }
            }

            if ($this->assetEntryReuseRestricted
                && ($existing_asset ? (int)$existing_asset['id'] : null) !== $this->expectedAssetEntryId) {
                throw new DomainException('The existing asset has changed. Review the stock source before approving.');
            }
            if ($existing_asset) {
                $return_state=json_decode($existing_asset['custom_fields']??'{}',true)['return_stock']['state']??'';
                if(!$routingCondition && in_array($return_state,['available','repair'],true))throw new RuntimeException('Use Employee Returns in Internal Device Transfer to reassign this returned device.');
                $is_assigned = !$routingCondition && (
                    !empty($custom_data['existing_user']) ||
                    !empty($custom_data['existing_user_id']) ||
                    !empty($custom_data['assigned_department']) ||
                    !empty($custom_data['existing_dept']) ||
                    !empty($custom_data['purchased_for_user']) ||
                    !empty($custom_data['user_id']) ||
                    !empty($_POST['existing_user']) ||
                    !empty($_POST['existing_user_id']) ||
                    !empty($_POST['assigned_department']) ||
                    !empty($_POST['existing_dept'])
                );

                $submitted_condition = trim($assets_params[':present_condition'] ?? $_POST['present_condition'] ?? '');
                if ($is_assigned) {
                    if (empty($submitted_condition) || strtolower($submitted_condition) === 'in stock') {
                        $final_condition = 'Assigned';
                    } else {
                        $final_condition = $submitted_condition;
                    }
                } else {
                    $final_condition = !empty($submitted_condition) ? $submitted_condition : $existing_asset['present_condition'];
                }

                $merged_custom = [];
                if (!empty($existing_asset['custom_fields'])) {
                    $decoded = json_decode($existing_asset['custom_fields'], true);
                    if (is_array($decoded)) {
                        $merged_custom = $decoded;
                    }
                }
                foreach ($custom_data as $ck => $cv) {
                    $merged_custom[$ck] = $cv;
                }

                $update_fields = [
                    "`present_condition` = :present_condition",
                    "`custom_fields` = :custom_fields",
                    "`date_and_time` = NOW()",
                    "`updated_at` = NOW()"
                ];
                $update_params = [
                    ':id' => $existing_asset['id'],
                    ':present_condition' => $final_condition,
                    ':custom_fields' => !empty($merged_custom) ? json_encode($merged_custom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null
                ];

                $standard_update_keys = ['item_name', 'brand_model', 'purchase_from', 'purchase_date', 'warranty_period', 'comments', 'location', 'emp_id'];
                foreach ($standard_update_keys as $suk) {
                    $param_key = ":$suk";
                    if (isset($assets_params[$param_key]) && $assets_params[$param_key] !== '' && $assets_params[$param_key] !== null && $assets_params[$param_key] !== '0000-00-00') {
                        $update_fields[] = "`$suk` = $param_key";
                        $update_params[$param_key] = $assets_params[$param_key];
                    }
                }

                if (empty($existing_asset['purbani_serial_number']) && !empty($assets_params[':purbani_serial_number'])) {
                    $update_fields[] = "`purbani_serial_number` = :purbani_serial_number";
                    $update_params[':purbani_serial_number'] = $assets_params[':purbani_serial_number'];
                }
                if (empty($existing_asset['serial_no']) && !empty($assets_params[':serial_no'])) {
                    $update_fields[] = "`serial_no` = :serial_no";
                    $update_params[':serial_no'] = $assets_params[':serial_no'];
                }

                $sql_update = "UPDATE assets SET " . implode(', ', $update_fields) . " WHERE id = :id";
                $up_stmt = $this->pdo->prepare($sql_update);
                $success = $up_stmt->execute($update_params);
                $this->last_row_count = $up_stmt->rowCount() > 0 ? $up_stmt->rowCount() : 1;
                $this->last_error_info = $up_stmt->errorInfo();

                if ($is_assigned) {
                    try {
                        $assigned_user_val = $custom_data['existing_user'] ?? $custom_data['purchased_for_user'] ?? ($_POST['existing_user'] ?? '');
                        $assigned_uid_val = $custom_data['existing_user_id'] ?? $custom_data['purchased_for_user_id'] ?? ($_POST['existing_user_id'] ?? '');
                        $assigned_dept_val = $custom_data['existing_dept'] ?? $custom_data['assigned_department'] ?? $custom_data['purchased_for_dept'] ?? ($_POST['existing_dept'] ?? ($_POST['assigned_department'] ?? ''));

                        $st_id = !empty($_POST['stock_in_id']) ? (int)$_POST['stock_in_id'] : 0;
                        if ($st_id > 0) {
                            $up_st = $this->pdo->prepare("UPDATE stock_in SET present_status = 'Assigned', purchase_for_user = ?, purchased_for_user_id = ?, purchased_user_dept = ? WHERE id = ?");
                            $up_st->execute([$assigned_user_val, $assigned_uid_val, $assigned_dept_val, $st_id]);
                        } else {
                            $match_serial = !empty($_POST['stock_in_ref_serial']) ? $_POST['stock_in_ref_serial'] : $existing_asset['purbani_serial_number'];
                            if (!empty($match_serial)) {
                                $up_st = $this->pdo->prepare("UPDATE stock_in SET present_status = 'Assigned', purchase_for_user = ?, purchased_for_user_id = ?, purchased_user_dept = ? WHERE purbani_serial_number = ?");
                                $up_st->execute([$assigned_user_val, $assigned_uid_val, $assigned_dept_val, $match_serial]);
                            }
                        }
                    } catch (Exception $e) {}
                }

                if ($success) {
                    $this->savedAssetId = (int)$existing_asset['id'];
                }
                return $success;
            }
        }

        $exec_res = $this->stmt->execute($assets_params);
        if ($exec_res && $this->mapping['type'] === 'INSERT') {
            $this->savedAssetId = (int)$this->pdo->lastInsertId();
        }
        $this->last_row_count = $this->stmt->rowCount();
        $this->last_error_info = $this->stmt->errorInfo();
        return $exec_res;
    }

    public function fetch($mode = PDO::FETCH_DEFAULT, $cursorOrient = PDO::FETCH_ORI_NEXT, $cursorOffset = 0) {
        $row = $this->stmt->fetch($mode, $cursorOrient, $cursorOffset);
        if (is_array($row)) {
            foreach ($row as $k => $v) {
                if ($v === 'null') {
                    $row[$k] = null;
                }
            }
        }
        return $row;
    }

    public function fetchAll($mode = PDO::FETCH_DEFAULT, ...$args) {
        $rows = ($mode !== PDO::FETCH_DEFAULT) ? $this->stmt->fetchAll($mode, ...$args) : $this->stmt->fetchAll();
        if (is_array($rows)) {
            foreach ($rows as &$r) {
                if (is_array($r)) {
                    foreach ($r as $k => $v) {
                        if ($v === 'null') {
                            $r[$k] = null;
                        }
                    }
                }
            }
        }
        return $rows;
    }

    public function fetchColumn($column = 0) {
        return $this->stmt->fetchColumn($column);
    }

    public function rowCount() {
        if ($this->last_row_count !== null) {
            return $this->last_row_count;
        }
        return $this->stmt->rowCount();
    }

    public function errorInfo() {
        if ($this->last_error_info !== null) {
            return $this->last_error_info;
        }
        return $this->stmt->errorInfo();
    }

    public function columnCount() {
        return $this->stmt->columnCount();
    }

    public function setFetchMode($mode, ...$args) {
        return $this->stmt->setFetchMode($mode, ...$args);
    }

    public function __call($method, $args) {
        return call_user_func_array([$this->stmt, $method], $args);
    }
}
}

if (!class_exists('SQLRewriter')) {
class SQLRewriter {
    private $pdo;
    private $category_tables;
    private static $columns_cache = [];

    public function __construct($pdo, $category_tables) {
        $this->pdo = $pdo;
        $this->category_tables = $category_tables;
    }

    public function getTableColumns($table) {
        $legacy_columns = [
            'server' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number',
                'item_name', 'brand_model', 'used_for', 'processor', 'ram', 'ssd', 'hdd', 'existing_user',
                'existing_user_id', 'existing_user_designation', 'existing_dept', 'purchase_from_vendor',
                'purchase_date', 'warranty_period', 'purchased_for_user', 'purchased_for_user_id',
                'purchased_for_dept', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time', 'existing_section', 'existing_company', 'purchased_for_user_section',
                'purchased_for_user_company', 'return_status', 'item_condition'
            ],
            'laptop' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number',
                'item_name', 'brand_model', 'processor', 'ram', 'nv', 'ssd', 'hdd', 'display_size',
                'existing_user', 'existing_user_id', 'existing_user_designation', 'existing_dept',
                'existing_company', 'purchased_for_user', 'purchased_for_user_id', 'purchased_for_user_designation', 'purchased_for_dept',
                'purchase_date', 'replacement_warranty', 'service_warranty', 'purchase_from_vendor',
                'present_condition', 'installed_location', 'servicing_date', 'comments', 'emp_id', 'h_w_replace_history',
                'purchase_condition',
                'delete_flag', 'transfer_flag', 'scrap_flag', 'location', 'date_and_time',
                'existing_section', 'purchased_for_user_section', 'purchased_for_user_company',
                'return_status', 'item_condition', 'old_user'
            ],
            'rf_laptop' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number',
                'item_name', 'brand_model', 'processor', 'ram', 'nv', 'ssd', 'hdd', 'display_size',
                'existing_user', 'existing_user_id', 'existing_user_designation', 'existing_dept',
                'existing_company', 'purchased_for_user', 'purchased_for_user_id', 'purchased_for_user_designation', 'purchased_for_dept',
                'purchase_date', 'replacement_warranty', 'service_warranty', 'purchase_from_vendor',
                'present_condition', 'installed_location', 'servicing_date', 'comments', 'emp_id', 'h_w_replace_history',
                'purchase_condition',
                'delete_flag', 'transfer_flag', 'scrap_flag', 'location', 'date_and_time',
                'existing_section', 'purchased_for_user_section', 'purchased_for_user_company',
                'return_status', 'item_condition', 'old_user'
            ],
            'rf-laptop' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number',
                'item_name', 'brand_model', 'processor', 'ram', 'nv', 'ssd', 'hdd', 'display_size',
                'existing_user', 'existing_user_id', 'existing_user_designation', 'existing_dept',
                'existing_company', 'purchased_for_user', 'purchased_for_user_id', 'purchased_for_user_designation', 'purchased_for_dept',
                'purchase_date', 'replacement_warranty', 'service_warranty', 'purchase_from_vendor',
                'present_condition', 'installed_location', 'servicing_date', 'comments', 'emp_id', 'h_w_replace_history',
                'purchase_condition',
                'delete_flag', 'transfer_flag', 'scrap_flag', 'location', 'date_and_time',
                'existing_section', 'purchased_for_user_section', 'purchased_for_user_company',
                'return_status', 'item_condition', 'old_user'
            ],
            'desktop_pc' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number',
                'item_name', 'brand_model', 'motherboard', 'processor', 'ram', 'ssd', 'hdd',
                'existing_user_name', 'existing_user_id', 'existing_user_designation', 'existing_dept',
                'purchase_from_vendor', 'purchase_date', 'warranty_period', 'purchased_for_user',
                'purchased_for_user_designation', 'purchased_for_dept', 'purchased_for_user_id',
                'present_condition', 'h_w_replace_history', 'installed_location', 'comments', 'emp_id',
                'delete_flag', 'transfer_flag', 'scrap_flag', 'location', 'date_and_time',
                'existing_section', 'existing_company', 'purchased_for_user_section',
                'purchased_for_user_company', 'return_status', 'item_condition'
            ],
            'printer' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'existing_user', 'user_designation',
                'existing_dept', 'type', 'color_bw', 'toner_cartiage', 'purchase_from', 'purchase_date',
                'warranty_period', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time', 'assignment_type', 'assigned_department', 'existing_user_id'
            ],
            'scanner' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'purchase_for', 'existing_dept', 'user_designation',
                'installed_location', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'present_condition', 'comments', 'created_at', 'updated_at',
                'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location', 'date_and_time'
            ],
            'router_and_ap' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name', 'mode',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time'
            ],
            'switch' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time'
            ],
            'photocopier' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments',
                'created_at', 'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag',
                'location', 'date_and_time'
            ],
            'dvr_nvr' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time'
            ],
            'cctv' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time'
            ],
            'projector' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments',
                'created_at', 'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag',
                'location', 'date_and_time'
            ],
            'pabx' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments',
                'created_at', 'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag',
                'location', 'date_and_time'
            ],
            'attendance_device' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'purchase_from', 'purchase_date',
                'warranty_period', 'purchase_for', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time'
            ],
            'accessories_and_others' => [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'item_name',
                'brand_model', 'specification', 'prd_serial_number', 'quantity', 'purchase_from',
                'purchase_date', 'warranty_period', 'assign_date', 'purchased_for_user', 'user_id',
                'user_designation', 'user_dept', 'present_condition', 'installed_location', 'comments', 'created_at',
                'updated_at', 'emp_id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'location',
                'date_and_time'
            ]
        ];

        if (isset(self::$columns_cache[$table])) {
            return self::$columns_cache[$table];
        }

        if (isset($legacy_columns[$table])) {
            $cols = $legacy_columns[$table];
        } else {
            $cols = [
                'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number', 
                'item_name', 'brand_model', 'purchase_from', 'purchase_date', 'warranty_period', 
                'present_condition', 'comments', 'emp_id', 'delete_flag', 'transfer_flag', 
                'scrap_flag', 'location', 'date_and_time', 'custom_fields', 'created_at', 'updated_at'
            ];
            // category_template.php uses these fields for view/search/edit even
            // before a new category has saved a nonempty custom_fields value.
            $cols = array_merge($cols, ['specification', 'purchase_for', 'installed_location']);
        }

        $cols = array_values(array_unique(array_merge($cols, array_keys(asset_ledger_data_fields($table)))));
        try {
            $cat_id = $this->getCategoryId($table);
            if ($cat_id) {
                // Check custom_columns table for registered custom fields for this category
                try {
                    $slug_dash = str_replace('_', '-', $table);
                    $registrySql = "SELECT DISTINCT column_name FROM custom_columns WHERE (category_slug = ? OR category_slug = ?)";
                    try {
                        $stmt_cc = $this->pdo->prepare($registrySql . " AND (entry_section IS NULL OR entry_section <> 'system_info')");
                        $stmt_cc->execute([$table, $slug_dash]);
                    } catch (PDOException $error) {
                        if (($error->errorInfo[1] ?? 0) !== 1054) throw $error;
                        $stmt_cc = $this->pdo->prepare($registrySql);
                        $stmt_cc->execute([$table, $slug_dash]);
                    }
                    $reg_cols = $stmt_cc->fetchAll(PDO::FETCH_COLUMN);
                    if (!empty($reg_cols)) {
                        $cols = array_values(array_unique(array_merge($cols, $reg_cols)));
                    }
                } catch (Exception $ce) {}

                $stmt = $this->pdo->prepare("SELECT custom_fields FROM assets WHERE category_id = ? AND custom_fields IS NOT NULL AND custom_fields != '' AND custom_fields != '{}'");
                $stmt->execute([$cat_id]);
                $dynamic_keys = [];
                while ($cf_json = $stmt->fetchColumn()) {
                    $decoded = json_decode($cf_json, true);
                    if (is_array($decoded)) {
                        foreach (array_keys($decoded) as $k) {
                            if ($k !== '' && $k !== null) {
                                $dynamic_keys[$k] = true;
                            }
                        }
                    }
                }
                if (!empty($dynamic_keys)) {
                    $cols = array_values(array_unique(array_merge($cols, array_keys($dynamic_keys))));
                }
            }
        } catch (Exception $e) {}

        self::$columns_cache[$table] = $cols;
        return $cols;
    }

    private function getCategoryId($slug) {
        static $cat_ids = [];
        $slug_clean = strtolower(trim(str_replace(['`', '"', "'"], '', $slug)));
        $slug_under = str_replace(['-', ' '], '_', $slug_clean);
        $slug_dash  = str_replace(['_', ' '], '-', $slug_clean);
        $slug_space = str_replace(['_', '-'], ' ', $slug_clean);
        
        if (isset($cat_ids[$slug_under])) {
            return $cat_ids[$slug_under];
        }
        try {
            $stmt = $this->pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? OR slug = ? OR LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = ? OR LOWER(name) = ? LIMIT 1");
            $stmt->execute([$slug_clean, $slug_dash, $slug_under, $slug_under, $slug_space]);
            $id = (int)$stmt->fetchColumn();
            $cat_ids[$slug_under] = $id;
            return $id;
        } catch (Exception $e) {
            return 0;
        }
    }

    private function getCategorySubquery($table, bool $includeEmployeeFields = false) {
        $standard = [
            'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number', 
            'item_name', 'brand_model', 'purchase_from', 'purchase_date', 'warranty_period', 
            'present_condition', 'comments', 'emp_id', 'delete_flag', 'transfer_flag', 
            'scrap_flag', 'location', 'date_and_time'
        ];
        $mapped = [
            'purchase_from_vendor' => 'purchase_from',
            'item_condition' => 'present_condition',
            'replacement_warranty' => 'warranty_period',
            'service_warranty' => 'warranty_period',
        ];
        
        $cols = $this->getTableColumns($table);
        if ($includeEmployeeFields) {
            $cols = array_unique(array_merge($cols, asset_employee_search_columns()));
        }
        if (empty($cols)) {
            $clean_t = str_replace(['-', ' '], '_', strtolower(trim(str_replace(['`', '"', "'"], '', $table))));
            return "`$clean_t`";
        }
        
        $select_parts = ["a.`id`", "a.`category_id`"];
        foreach ($cols as $col) {
            if ($col === 'id' || $col === 'category_id') continue;
            if (in_array($col, $standard)) {
                $select_parts[] = "a.`$col`";
            } elseif ($col === 'service_warranty') {
                $value = "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.service_warranty')), 'null')";
                $select_parts[] = isset(asset_ledger_fields($table)[$col])
                    ? "$value AS `service_warranty`"
                    : "COALESCE($value, NULLIF(a.`warranty_period`,''), '') AS `service_warranty`";
            } elseif ($col === 'replacement_warranty') {
                $select_parts[] = "COALESCE(NULLIF(a.`warranty_period`,''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.replacement_warranty')), 'null'), '') AS `replacement_warranty`";
            } elseif (isset($mapped[$col])) {
                $select_parts[] = "a.`{$mapped[$col]}` AS `$col`";
            } else {
                $select_parts[] = "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.$col')), 'null') AS `$col`";
            }
        }
        
        $select_str = implode(', ', $select_parts);
        $cat_id = $this->getCategoryId($table);
        $clean_t = str_replace(['-', ' '], '_', strtolower(trim(str_replace(['`', '"', "'"], '', $table))));
        if ($cat_id > 0) {
            $cat_cond = "a.category_id = $cat_id";
        } else {
            $cat_cond = "a.category_id = (SELECT id FROM categories WHERE slug = '$clean_t' OR slug = REPLACE('$clean_t', '_', '-') OR LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = '$clean_t' LIMIT 1)";
        }
        return "(SELECT $select_str FROM assets a WHERE $cat_cond)";
    }

    public function rewrite($sql) {
        $clean_sql = preg_replace('/\s+/', ' ', trim($sql));
        
        // 1. Rewrite INSERT
        if (preg_match('/^INSERT\s+INTO\s+[`"\'\s]*([^`"\'\(\)\s]+|[`"][^`"]+[`"])[`"\'\s]*\s*\((.+?)\)\s*VALUES\s*\((.+)\)\s*$/is', $clean_sql, $matches)) {
            $table_raw = strtolower(trim(str_replace(['`', '"', "'"], '', $matches[1])));
            $table = str_replace(['-', ' '], '_', $table_raw);
            if (in_array($table_raw, $this->category_tables) || in_array($table, $this->category_tables)) {
                $columns = array_map(function($c) { return trim($c, " \t\n\r\0\x0B`'\""); }, explode(',', $matches[2]));
                $raw_placeholders = array_map('trim', preg_split('/,(?![^\(\)]*\))/', $matches[3]));
                
                $cat_id = $this->getCategoryId($table);
                
                $standard = [
                    'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number', 
                    'item_name', 'brand_model', 'purchase_from', 'purchase_date', 'warranty_period', 
                    'present_condition', 'comments', 'emp_id', 'delete_flag', 'transfer_flag', 
                    'scrap_flag', 'location', 'date_and_time'
                ];
                $mapped = [
                    'purchase_from_vendor' => 'purchase_from',
                    'item_condition' => 'present_condition',
                    'replacement_warranty' => 'warranty_period',
                ];

                $is_prepared = false;
                foreach ($raw_placeholders as $ph) {
                    if ($ph === '?' || (isset($ph[0]) && $ph[0] === ':')) {
                        $is_prepared = true;
                        break;
                    }
                }

                $assets_cols = ['`category_id`'];
                $assets_placeholders = [$is_prepared ? ':category_id' : (int)$cat_id];
                $param_mapping = [
                    'type' => 'INSERT',
                    'category_id' => $cat_id,
                    'standard_params' => [],
                    'custom_params' => [],
                    'pos_map' => []
                ];

                $seen_target_cols = ['category_id' => true];
                $pos_counter = 0;
                $raw_custom_pairs = [];

                for ($i = 0; $i < count($columns); $i++) {
                    $col = $columns[$i];
                    $raw_ph = $raw_placeholders[$i] ?? ($is_prepared ? '?' : 'NULL');

                    if ($raw_ph === '?') {
                        $placeholder = ":p_" . $i . "_" . preg_replace('/[^a-zA-Z0-9_]/', '', $col);
                        $param_mapping['pos_map'][$pos_counter] = $placeholder;
                        $pos_counter++;
                    } elseif (strpos($raw_ph, ':') === 0) {
                        $placeholder = $raw_ph;
                        $param_mapping['pos_map'][$pos_counter] = $placeholder;
                        $pos_counter++;
                    } else {
                        $placeholder = $raw_ph;
                    }

                    $target_col = null;
                    if (in_array($col, $standard)) {
                        $target_col = $col;
                    } elseif (isset($mapped[$col])) {
                        $target_col = $mapped[$col];
                    }

                    if ($target_col !== null && !isset($seen_target_cols[$target_col])) {
                        $seen_target_cols[$target_col] = true;
                        $assets_cols[] = "`$target_col`";
                        $assets_placeholders[] = $placeholder;
                        if (strpos($placeholder, ':') === 0) {
                            $param_mapping['standard_params'][$placeholder] = $target_col;
                        }
                    } else {
                        if (strpos($placeholder, ':') === 0) {
                            $param_mapping['custom_params'][$placeholder] = $col;
                        } elseif (!$is_prepared) {
                            $raw_custom_pairs[$col] = trim($raw_ph, "'\"");
                        }
                    }
                }

                $assets_cols[] = '`custom_fields`';
                if ($is_prepared) {
                    $assets_placeholders[] = ':custom_fields';
                } else {
                    $custom_json = !empty($raw_custom_pairs) ? "'" . addslashes(json_encode($raw_custom_pairs, JSON_UNESCAPED_UNICODE)) . "'" : "NULL";
                    $assets_placeholders[] = $custom_json;
                }

                $rewritten_sql = "INSERT INTO `assets` (" . implode(', ', $assets_cols) . ") VALUES (" . implode(', ', $assets_placeholders) . ")";
                return [
                    'rewritten' => true,
                    'sql' => $rewritten_sql,
                    'mapping' => $param_mapping
                ];
            }
        }

        // 2. Rewrite UPDATE
        if (preg_match('/^UPDATE\s+[`"\'\s]*([^`"\'\s]+|[`"][^`"]+[`"])[`"\'\s]*\s+SET\s+(.+?)\s+WHERE\s+(.+)$/i', $clean_sql, $matches)) {
            $table_raw = strtolower(trim(str_replace(['`', '"', "'"], '', $matches[1])));
            $table = str_replace(['-', ' '], '_', $table_raw);
            if (in_array($table_raw, $this->category_tables) || in_array($table, $this->category_tables)) {
                $raw_assignments = explode(',', $matches[2]);
                $where = $matches[3];
                
                $standard = [
                    'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number', 
                    'item_name', 'brand_model', 'purchase_from', 'purchase_date', 'warranty_period', 
                    'present_condition', 'comments', 'emp_id', 'delete_flag', 'transfer_flag', 
                    'scrap_flag', 'location', 'date_and_time'
                ];
                $mapped = [
                    'purchase_from_vendor' => 'purchase_from',
                    'item_condition' => 'present_condition',
                    'replacement_warranty' => 'warranty_period',
                    'service_warranty' => 'warranty_period',
                ];

                $standard_assignments = [];
                $json_sets = [];
                $param_mapping = [
                    'type' => 'UPDATE',
                    'standard_params' => [],
                    'custom_params' => [],
                    'pos_map' => []
                ];

                $pos_counter = 0;
                foreach ($raw_assignments as $assignment) {
                    if (preg_match('/^\s*[`"\'\s]*([a-zA-Z0-9_]+)[`"\'\s]*\s*=\s*(.+)\s*$/', $assignment, $as_match)) {
                        $col = trim($as_match[1]);
                        $val = trim($as_match[2]);

                        if ($val === '?') {
                            $val = ":up_" . $pos_counter . "_" . $col;
                            $param_mapping['pos_map'][$pos_counter] = $val;
                            $pos_counter++;
                        } elseif (is_string($val) && strpos($val, ':') === 0) {
                            $param_mapping['pos_map'][$pos_counter] = $val;
                            $pos_counter++;
                        }

                        if (in_array($col, $standard)) {
                            $standard_assignments[] = "`$col` = $val";
                            if (is_string($val) && strpos($val, ':') === 0) {
                                $param_mapping['standard_params'][$val] = $col;
                            }
                        } elseif (isset($mapped[$col])) {
                            $mapped_col = $mapped[$col];
                            $standard_assignments[] = "`$mapped_col` = $val";
                            if (is_string($val) && strpos($val, ':') === 0) {
                                $param_mapping['standard_params'][$val] = $mapped_col;
                            }
                        } else {
                            $json_sets[] = "'$.$col'";
                            $json_sets[] = $val;
                            if (is_string($val) && strpos($val, ':') === 0) {
                                $param_mapping['custom_params'][$val] = $col;
                            }
                        }
                    }
                }

                if (!empty($json_sets)) {
                    $json_expr = "custom_fields = JSON_SET(COALESCE(custom_fields, '{}'), " . implode(', ', $json_sets) . ")";
                    $standard_assignments[] = $json_expr;
                }

                $where_rewritten = preg_replace_callback('/\?/', function($m) use (&$pos_counter, &$param_mapping) {
                    $ph = ":w_pos_" . $pos_counter;
                    $param_mapping['pos_map'][$pos_counter] = $ph;
                    $param_mapping['standard_params'][$ph] = 'where_param';
                    $pos_counter++;
                    return $ph;
                }, $where);

                $rewritten_sql = "UPDATE `assets` SET " . implode(', ', $standard_assignments) . " WHERE $where_rewritten";
                $param_mapping['asset_update_where'] = $where_rewritten;
                return [
                    'rewritten' => true,
                    'sql' => $rewritten_sql,
                    'mapping' => $param_mapping
                ];
            }
        }

        // 3. Rewrite DELETE
        if (preg_match('/^DELETE\s+FROM\s+[`"\'\s]*([^`"\'\s]+|[`"][^`"]+[`"])[`"\'\s]*\s+WHERE\s+(.+)$/i', $clean_sql, $matches)) {
            $table_raw = strtolower(trim(str_replace(['`', '"', "'"], '', $matches[1])));
            $table = str_replace(['-', ' '], '_', $table_raw);
            if (in_array($table_raw, $this->category_tables) || in_array($table, $this->category_tables)) {
                $rewritten_sql = "DELETE FROM `assets` WHERE {$matches[2]}";
                return [
                    'rewritten' => true,
                    'sql' => $rewritten_sql,
                    'mapping' => ['type' => 'DELETE']
                ];
            }
        }

        // 4. Rewrite SELECT
        $rewritten = false;
        foreach ($this->category_tables as $table) {
            $norm_alias = str_replace(['-', ' '], '_', $table);
            $esc = preg_quote($table, '/');
            $pattern = '/\b(FROM|JOIN)\s+(?:`' . $esc . '`|' . $esc . ')(?!\w)/i';
            if (preg_match($pattern, $sql)) {
                $subquery = $this->getCategorySubquery($table, str_contains($sql, ':employee_name'));
                $sql = preg_replace($pattern, "$1 $subquery AS `$norm_alias`", $sql);
                $rewritten = true;
            }
        }
        if ($rewritten) {
            return [
                'rewritten' => true,
                'sql' => $sql,
                'mapping' => ['type' => 'SELECT']
            ];
        }

        return [
            'rewritten' => false,
            'sql' => $sql,
            'mapping' => []
        ];
    }
}
}

// Support modular configuration and environment variables
$db_config_file = __DIR__ . '/config/database.php';
if (file_exists($db_config_file)) {
    $custom_db = require $db_config_file;
    $host = $custom_db['host'] ?? (getenv('DB_HOST') ?: "127.0.0.1");
    $port = (int)($custom_db['port'] ?? (getenv('DB_PORT') ?: 3306));
    $db_name = $custom_db['database'] ?? $custom_db['db_name'] ?? (getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: "inventory_db"));
    $username = $custom_db['username'] ?? (getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: "root"));
    $password = isset($custom_db['password']) ? $custom_db['password'] : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : "");
} else {
    $host = getenv('DB_HOST') ?: "127.0.0.1";
    $port = (int)(getenv('DB_PORT') ?: 3306);
    $db_name = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: "inventory_db");
    $username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: "root");
    $password = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : "";
}

try {
    $pdo_options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (getenv('DB_SSL') === 'true' || (int)$port === 4000) {
        $pdo_options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        if (file_exists('/etc/ssl/certs/ca-certificates.crt')) {
            $pdo_options[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
        }
    }
    $pdo = new CentralizedPDOWrapper("mysql:host=$host;port=$port;dbname=$db_name", $username, $password, $pdo_options);
} catch (PDOException | InventorySchemaException $e) {
    http_response_code(503);
    $database_error_title = $e instanceof InventorySchemaException ? 'Database Schema Mismatch' : 'Database Connection Error';
    $database_error_hint = $e instanceof InventorySchemaException
        ? 'The configured database does not match this version of the application.'
        : 'Check that the configured database service is running and its host and port are correct.';
    $is_json_request = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') ||
                       (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
                       preg_match('/(process|fetch|get)_.*\.php$/', $_SERVER['PHP_SELF'] ?? '');

    if ($is_json_request) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['status' => 'error', 'message' => $database_error_title . ': ' . $e->getMessage()]);
        exit;
    } else {
        die("<html><body style='font-family: sans-serif; padding: 20px; text-align: center;'>
            <h2 style='color: #d9534f;'>" . $database_error_title . "</h2>
            <p>" . $database_error_hint . "</p>
            <p style='color: #777; font-size: 0.9em;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>
            <button onclick='location.reload()' style='padding: 10px 20px; cursor: pointer;'>Retry</button>
        </body></html>");
    }
}

if (!function_exists('get_factory_names')) {
    function get_factory_names() {
        global $pdo;
        try {
            $stmt = $pdo->query("SELECT company_code, company_name FROM companies WHERE is_active = 1 ORDER BY id ASC");
            $names = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $names[$row['company_code']] = $row['company_name'];
            }
            if (!empty($names)) {
                return $names;
            }
        } catch (Exception $e) {}
        
        return [
            'HO' => 'Head Office',
            'STML' => 'Shohagpur Textiles Mills LTD.',
            'KSML' => 'Karim Spinning Mills LTD.',
            'KTL' => 'Karim Textile LTD.',
            'PFL' => 'Purbani Fabrics LTD.',
            'PYDL' => 'Purbani Yarn Dyeing LTD.',
            'PRSL' => 'Purbani Rotor Spinning LTD.',
            'PSSL' => 'Purbani Synthetic Spinning LTD.',
            'PFS' => 'Purbani Fashion LTD.',
        ];
    }
}

/**
 * Role-Based Access Control (RBAC) & Multi-Company Scoping Helpers
 */
if (!function_exists('is_super_admin')) {
    function is_super_admin() {
        if(InventoryCompanyScope::$initialized)return InventoryCompanyScope::$super;
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (!empty($_SESSION['is_super_admin'])) {
            return true;
        }
        if (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin') {
            return true;
        }
        if (!empty($_SESSION['emp_id']) && !in_array($_SESSION['auth_source'] ?? '', ['users','company'], true)) {
            global $pdo;
            if (isset($pdo)) {
                try {
                    $stmt = $pdo->prepare("SELECT id FROM admin WHERE super_identity=1 AND emp_id = ? LIMIT 1");
                    $stmt->execute([$_SESSION['emp_id']]);
                    if ($stmt->fetch()) {
                        $_SESSION['is_super_admin'] = 1;
                        $_SESSION['role'] = 'super_admin';
                        return true;
                    }
                } catch (Exception $e) {}
            }
        }
        return false;
    }
}

if (!function_exists('is_company_admin')) {
    function is_company_admin() {
        if (is_super_admin()) return false;
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        return (!empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'));
    }
}

if (!function_exists('is_company_moderator')) {
    function is_company_moderator() {
        if (is_super_admin() || is_company_admin()) return false;
        return true;
    }
}

if (!function_exists('get_user_company')) {
    function get_user_company() {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $company=trim($_SESSION['factory_name'] ?? $_SESSION['branch'] ?? '');
        return function_exists('employee_company_code')?employee_company_code($company):$company;
    }
}

if (!function_exists('check_company_access')) {
    function check_company_access($target_company) {
        if (is_super_admin()) {
            return true;
        }
        $target = function_exists('employee_company_code')?employee_company_code((string)$target_company):trim((string)$target_company);
        $target=strtoupper($target);
        $user_comp = strtoupper(trim((string)get_user_company()));
        return (!empty($target) && !empty($user_comp) && $target === $user_comp);
    }
}

// Automatic sensitive page session invalidation when navigating to any other page
$current_executing_script = basename($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '');
$current_emp_id_sess = $_SESSION['emp_id'] ?? '';
if (!empty($current_emp_id_sess)) {
    if ($current_executing_script !== 'email_info.php') {
        unset($_SESSION['auth_unlocked_email_info_' . $current_emp_id_sess]);
        unset($_SESSION['auth_unlocked_time_email_info_' . $current_emp_id_sess]);
    }
    if ($current_executing_script !== 'system_info.php'
        && in_array($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document', ['document', 'iframe'], true)) {
        $system_key = 'auth_unlocked_system_info_' . $current_emp_id_sess;
        unset($_SESSION[$system_key], $_SESSION[$system_key . '_entry'], $_SESSION['auth_unlocked_time_system_info_' . $current_emp_id_sess]);
    }
}

/**
 * Security Re-authentication Gate for Sensitive Pages (e.g. Email Info & System Info)
 * Requires the currently logged-in account's password to access confidential data.
 */
if (!function_exists('check_sensitive_page_auth')) {
    function check_sensitive_page_auth($pdo, $page_key, $page_title, bool $table_request = false) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Must be logged in
        if (!isset($_SESSION['logged_in']) || empty($_SESSION['logged_in'])) {
            require_once __DIR__ . '/login_required.php';
            inventory_login_required();
        }

        $emp_id = $_SESSION['emp_id'] ?? '';
        $is_admin = !empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
        $session_key = 'auth_unlocked_' . $page_key . '_' . $emp_id;
        $session_time_key = 'auth_unlocked_time_' . $page_key . '_' . $emp_id;
        $entry_key = $session_key . '_entry';
        $system_info_lock = $page_key === 'system_info';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Handle re-lock request
        if (isset($_GET['relock']) && $_GET['relock'] == '1') {
            unset($_SESSION[$session_key]);
            unset($_SESSION[$session_time_key]);
            if ($system_info_lock) unset($_SESSION[$entry_key]);
            $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
            header("Location: " . $redirect_url);
            exit;
        }

        // Email Info uses a fixed ten-minute unlock and one document load per verification.
        $email_info_lock = $page_key === 'email_info';
        $system_export = $system_info_lock && in_array($_GET['export'] ?? '', ['pdf', 'xlsx'], true);
        $new_document = !$table_request && in_array($method, ['GET', 'HEAD'], true) && !$system_export;
        if (($email_info_lock && $method === 'GET' && !isset($_GET['export'])) || ($system_info_lock && $new_document)) {
            if (!empty($_SESSION[$entry_key])) unset($_SESSION[$entry_key]);
            else unset($_SESSION[$session_key], $_SESSION[$session_time_key]);
        }
        // Other sensitive pages retain their existing idle timeout.
        $unlock_time = $_SESSION[$session_time_key] ?? 0;
        if (!empty($_SESSION[$session_key]) && (time() - $unlock_time >= ($email_info_lock ? 600 : 900))) {
            unset($_SESSION[$session_key]);
            unset($_SESSION[$session_time_key]);
            if ($system_info_lock) unset($_SESSION[$entry_key]);
        }

        // If already unlocked for this user in current visit
        if (!empty($_SESSION[$session_key])) {
            if (!$email_info_lock) $_SESSION[$session_time_key] = time(); // Email Info expiry is fixed
            return true;
        }
        if ($table_request) {
            http_response_code(401);
            exit;
        }

        $auth_error = '';

        // Handle Password Verification Submission
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_unlock_sensitive_page'])) {
            $entered_password = $_POST['account_password'] ?? '';
            $authenticated = false;

            if (!empty($emp_id) && $entered_password !== '') {
                try {
                    // Each account re-authenticates with its own password only.
                    $authenticated = inventory_password_match($pdo, 'admin', "SELECT id, name, password FROM admin WHERE emp_id = ? AND role = ?", [$emp_id, $_SESSION['role']], $entered_password) !== null;
                } catch (Exception $e) {}
            }

            if ($authenticated) {
                $_SESSION[$session_key] = true;
                $_SESSION[$session_time_key] = time();
                if ($email_info_lock || $system_info_lock) $_SESSION[$entry_key] = true;
                $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
                if ($system_info_lock) {
                    $system_filters = array_intersect_key($_GET, array_flip(['status', 'company_filter', 'cat', 'type_filter', 'q', 'page']));
                    if ($system_filters) $redirect_url .= '?' . http_build_query($system_filters);
                }
                header("Location: " . $redirect_url);
                exit;
            } else {
                $auth_error = "Incorrect password for Employee ID: " . htmlspecialchars($emp_id) . ". Please try again.";
            }
        }

        // Fetch User Name for friendly display
        $user_display_name = "User";
        try {
            $stmt = $pdo->prepare("SELECT name FROM admin WHERE emp_id = ? AND role = ?");
            $stmt->execute([$emp_id, $_SESSION['role']]);
            $user_display_name = $stmt->fetchColumn() ?: 'User';
        } catch (Exception $e) {}

        // Render Security Lock Screen
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
          <meta charset="UTF-8">
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          <title>Security Verification — <?= htmlspecialchars($page_title) ?> | Purbani Group</title>
          <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
          <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
          <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
          <link rel="icon" href="img/logo_purbani.png">
          <style>
            *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
            :root{--p:#2563EB;--pd:#1D4ED8;--nv:#0F172A;--bg:#F8FAFC;--cd:#ffffff;--bd:#E2E8F0;--mu:#64748B}
            body{font-family:Inter,system-ui,sans-serif;background:var(--bg);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
            .lock-card-wrapper{width:100%;max-width:380px}
            .lock-card{background:var(--cd);border-radius:18px;padding:26px 24px 22px;box-shadow:0 10px 30px rgba(15,23,42,0.06),0 1px 3px rgba(0,0,0,0.03);border:1px solid #E2E8F0;text-align:center}
            .lock-icon-wrap{width:50px;height:50px;border-radius:14px;background:rgba(37,99,235,0.08);color:var(--p);display:inline-flex;align-items:center;justify-content:center;font-size:1.35rem;margin-bottom:12px;box-shadow:0 2px 6px rgba(37,99,235,0.12)}
            .lock-card h2{font-size:1.18rem;font-weight:800;color:var(--nv);margin-bottom:3px;letter-spacing:-0.3px}
            .lock-card p.subtitle{font-size:0.76rem;color:var(--mu);margin-bottom:16px}
            .user-pill{display:inline-flex;align-items:center;gap:8px;background:#F1F5F9;border:1px solid #E2E8F0;border-radius:20px;padding:5px 12px;margin-bottom:18px;font-size:0.75rem;font-weight:600;color:#1E293B}
            .user-pill i{color:var(--p)}
            .input-wrap{position:relative;display:flex;align-items:center;margin-bottom:14px}
            .input-wrap .input-icon{position:absolute;left:12px;color:#94A3B8;font-size:0.8rem;pointer-events:none}
            .input-wrap .field{padding-left:36px;padding-right:36px;height:40px;font-size:0.82rem;border:1.5px solid #CBD5E1;border-radius:9px;background:#FAFBFC;color:var(--nv);width:100%;transition:all .2s}
            .input-wrap .field:focus{background:#fff;border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,0.12);outline:none}
            .input-wrap .toggle-pw{position:absolute;right:10px;background:none;border:none;color:#94A3B8;cursor:pointer;font-size:0.82rem;padding:4px}
            .input-wrap .toggle-pw:hover{color:var(--p)}
            .btn-unlock{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;height:40px;background:linear-gradient(135deg,#2563EB,#4F46E5);color:#fff;border:none;border-radius:9px;font-size:0.82rem;font-weight:700;cursor:pointer;transition:all .2s;box-shadow:0 3px 12px rgba(37,99,235,0.25)}
            .btn-unlock:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(37,99,235,0.35)}
            .btn-back{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:8px;margin-top:10px;border:1.5px solid #E2E8F0;border-radius:9px;color:#475569;font-size:0.78rem;font-weight:600;text-decoration:none;background:#fff;transition:all .2s}
            .btn-back:hover{background:#F8FAFC;color:var(--nv)}
            .alert-box{background:rgba(239,68,68,0.08);border:1px solid rgba(239,68,68,0.2);border-radius:8px;color:#B91C1C;font-size:0.75rem;font-weight:600;padding:8px 10px;margin-bottom:14px;text-align:left;display:flex;align-items:center;gap:6px}
          </style>
        </head>
        <body>
          <div class="lock-card-wrapper">
            <div class="lock-card">
              <div class="lock-icon-wrap">
                <i class="fas fa-lock"></i>
              </div>
              <h2>Security Verification</h2>
              <p class="subtitle">Access to <strong><?= htmlspecialchars($page_title) ?></strong> is restricted. Please enter your account password to continue.</p>
              
              <div class="user-pill">
                <i class="fas fa-user-check"></i>
                <span><?= htmlspecialchars($user_display_name) ?> (ID: <?= htmlspecialchars($emp_id) ?>)</span>
              </div>

              <?php if (!empty($auth_error)): ?>
                <div class="alert-box"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($auth_error) ?></div>
              <?php endif; ?>

              <form method="POST" action="">
                <input type="hidden" name="action_unlock_sensitive_page" value="1">
                <div class="input-wrap">
                  <span class="input-icon"><i class="fas fa-key"></i></span>
                  <input type="password" class="field" id="lock_password" name="account_password" placeholder="Enter your login password" required autofocus>
                  <button type="button" class="toggle-pw" onclick="toggleLockPw()" aria-label="Toggle password"><i class="far fa-eye" id="lock_pwi"></i></button>
                </div>
                <button type="submit" class="btn-unlock"><i class="fas fa-lock-open"></i> Unlock &amp; View Page</button>
              </form>

              <a href="dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Return to Dashboard</a>
            </div>
          </div>

          <script>
            function toggleLockPw(){
              var p = document.getElementById('lock_password');
              var i = document.getElementById('lock_pwi');
              if(p.type === 'password'){
                p.type = 'text';
                i.className = 'far fa-eye-slash';
              } else {
                p.type = 'password';
                i.className = 'far fa-eye';
              }
            }
          </script>
        </body>
        </html>
        <?php
        exit;
    }
}

if (!function_exists('sanitize_category_table')) {
    function sanitize_category_table($category) {
        $raw = trim((string)$category);
        if ($raw === '') return '';
        $clean = strtolower(str_replace(['`', '"', "'"], '', $raw));
        $normalized = preg_replace('/[^a-z0-9]+/i', '_', $clean);
        return trim($normalized, '_');
    }
}

if (!function_exists('get_table_for_category')) {
    function get_table_for_category($pdo, $category) {
        $raw = trim((string)$category);
        if ($raw === '') {
            return '';
        }
        $cat = strtolower(str_replace(['`', '"', "'"], '', $raw));
        $normalized = preg_replace('/[^a-z0-9]+/i', '_', $cat);
        $normalized = trim($normalized, '_');

        $mappings = [
            'desktop' => 'desktop_pc',
            'desktop_pc' => 'desktop_pc',
            'desktop-pc' => 'desktop_pc',
            'desktop pc' => 'desktop_pc',
            'rf laptop' => 'rf_laptop',
            'rf-laptop' => 'rf_laptop',
            'rf_laptop' => 'rf_laptop',
            'rflaptop' => 'rf_laptop',
            'accessories' => 'accessories_and_others',
            'accessories_and_others' => 'accessories_and_others',
            'accessories and others' => 'accessories_and_others',
            'accessories_others' => 'accessories_and_others',
            'router_and_ap' => 'router_and_ap',
            'router and ap' => 'router_and_ap',
            'router_ap' => 'router_and_ap',
            'router-ap' => 'router_and_ap',
            'router ap' => 'router_and_ap',
            'router' => 'router_and_ap',
            'attendance' => 'attendance_device',
            'attendance_device' => 'attendance_device',
            'attendance-device' => 'attendance_device',
            'attendance device' => 'attendance_device',
            'cctv' => 'cctv',
            'cctv_camera' => 'cctv',
            'cctv camera' => 'cctv',
            'dvr-nvr' => 'dvr_nvr',
            'dvr_nvr' => 'dvr_nvr',
            'dvr nvr' => 'dvr_nvr',
            'dvr/nvr' => 'dvr_nvr',
            'dvr' => 'dvr_nvr',
            'nvr' => 'dvr_nvr',
            'smart_tv' => 'smart_tv',
            'smart tv' => 'smart_tv',
            'smart-tv' => 'smart_tv',
            'starlink_device' => 'starlink_device',
            'starlink device' => 'starlink_device',
            'starlink-device' => 'starlink_device',
        ];

        if (isset($mappings[$cat])) {
            return $mappings[$cat];
        }
        if (isset($mappings[$normalized])) {
            return $mappings[$normalized];
        }

        try {
            // First check categories table (dynamic categories) by slug or name
            $stmt = $pdo->prepare("SELECT slug FROM categories WHERE slug = ? OR slug = ? OR slug = ? OR LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = ? OR LOWER(name) = ? LIMIT 1");
            $stmt->execute([$normalized, str_replace('_', '-', $normalized), $cat, $normalized, $cat]);
            $db_slug = $stmt->fetchColumn();
            if ($db_slug) {
                return str_replace('-', '_', strtolower(trim($db_slug)));
            }
            
        } catch (Exception $e) {}

        // Only category tables and the two asset archives are valid here.
        return in_array($normalized,['scrap','recycle_bin'],true)?$normalized:'';
    }
}

if (!function_exists('ensure_category_table_exists')) {
    function ensure_category_table_exists($pdo, $category_slug) {
        // All categories are centralized in the single unified `assets` table.
        // Physical individual category tables are no longer provisioned in MySQL.
        return true;
    }
}

if (!function_exists('get_shortname_for_category')) {
    function get_shortname_for_category($pdo, $category) {
        $cat = strtolower(trim($category));
        if(preg_replace('/[^a-z0-9]/','',$cat)==='rflaptop')return 'RFLP';
        $mappings = [
            'desktop' => 'Desktop_PC',
            'desktop-pc' => 'Desktop_PC',
            'desktop_pc' => 'Desktop_PC',
            'laptop' => 'Laptop',
            'rf laptop' => 'RF Laptop',
            'rf-laptop' => 'RF Laptop',
            'rf_laptop' => 'RF Laptop',
            'rflaptop' => 'RF Laptop',
            'server' => 'Server',
            'printer' => 'Printer',
            'scanner' => 'Scanner',
            'router-ap' => 'Router_and_AP',
            'router_ap' => 'Router_and_AP',
            'switch' => 'Switch',
            'cctv' => 'CCTV',
            'dvr-nvr' => 'DVR',
            'projector' => 'Projector',
            'pabx' => 'PABX',
            'attendance' => 'Attendance_Device',
            'accessories' => 'Accessories_and_Others',
        ];
        $search = $mappings[$cat] ?? $category;
        try {
            $stmt = $pdo->prepare("SELECT short_name FROM categories WHERE slug = ? OR LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = LOWER(?) OR name = ? LIMIT 1");
            $stmt->execute([$search, $search, $search]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res) {
                return $res['short_name'];
            }
        } catch (Exception $e) {}
        if (strpos($cat, 'laptop') !== false || strpos($cat, 'rf') !== false) {
            return 'LP';
        }
        return strtoupper(substr(str_replace('-', '', $cat), 0, 3));
    }
}

if (!function_exists('get_next_category_serial_no')) {
    function get_next_category_serial_no($pdo, $category, $company_code) {
        $company_code = trim((string)$company_code);
        $cat_raw = trim((string)$category);
        if (empty($cat_raw)) return 1;

        $table = get_table_for_category($pdo, $cat_raw);
        $short_name = get_shortname_for_category($pdo, $cat_raw);

        if($short_name==='RFLP'){
            $q=$pdo->prepare("SELECT COALESCE(MAX(GREATEST(COALESCE(serial_no,0),CAST(SUBSTRING_INDEX(purbani_serial_number,'-',-1) AS UNSIGNED))),0) FROM assets WHERE company_code=? AND (unique_code='RFLP' OR LOWER(REPLACE(REPLACE(item_name,' ',''),'-',''))='rflaptop')");$q->execute([$company_code]);$max=(int)$q->fetchColumn();
            $q=$pdo->prepare("SELECT COALESCE(MAX(GREATEST(CAST(COALESCE(sl_no,0) AS UNSIGNED),CAST(SUBSTRING_INDEX(purbani_serial_number,'-',-1) AS UNSIGNED))),0) FROM stock_in WHERE company_code=? AND (unique_id='RFLP' OR purbani_serial_number LIKE ?)");$q->execute([$company_code,$company_code.'-RFLP-%']);$max=max($max,(int)$q->fetchColumn());
            $q=$pdo->prepare("SELECT COALESCE(MAX(serial_no),0) FROM recycle_bin WHERE company_code=? AND unique_code='RFLP'");$q->execute([$company_code]);return max($max,(int)$q->fetchColumn())+1;
        }
        $is_laptop = (strtoupper((string)$short_name) === 'LP' || in_array(strtolower(str_replace(['-', '_', ' '], '', $cat_raw)), ['laptop', 'rflaptop']));

        $max_s = null;
        try {
            if ($is_laptop) {
                $stmt_s = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM assets 
                    WHERE (unique_code = 'LP' OR category_id IN (SELECT id FROM categories WHERE slug IN ('laptop', 'rf_laptop', 'rf-laptop') OR name IN ('Laptop', 'RF Laptop'))) 
                      AND COALESCE(unique_code,'')<>'RFLP' AND LOWER(REPLACE(REPLACE(COALESCE(item_name,''),' ',''),'-',''))<>'rflaptop'
                      AND company_code = ?");
                $stmt_s->execute([$company_code]);
                $res = $stmt_s->fetch(PDO::FETCH_ASSOC);
                $max_s = $res['max_s'] ?? null;
            } else {
                $cat_stmt = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? OR name = ? LIMIT 1");
                $cat_stmt->execute([$cat_raw, str_replace('_', '-', $cat_raw), $cat_raw]);
                $cat_id = $cat_stmt->fetchColumn();

                if ($cat_id) {
                    $stmt_s = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM assets 
                        WHERE category_id = ? AND company_code = ?");
                    $stmt_s->execute([$cat_id, $company_code]);
                    $res = $stmt_s->fetch(PDO::FETCH_ASSOC);
                    $max_s = $res['max_s'] ?? null;
                } elseif ($table) {
                    $stmt_s = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM `$table` 
                        WHERE company_code = ?");
                    $stmt_s->execute([$company_code]);
                    $res = $stmt_s->fetch(PDO::FETCH_ASSOC);
                    $max_s = $res['max_s'] ?? null;
                }
            }
        } catch (Exception $e) {
            $max_s = null;
        }

        // Stock units reserve their tag before assignment to the asset register.
        $stockMax = $pdo->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(purbani_serial_number, '-', -1) AS UNSIGNED)) FROM stock_in WHERE company_code=? AND purbani_serial_number LIKE ? AND SUBSTRING_INDEX(purbani_serial_number, '-', -1) REGEXP '^[0-9]+$'");
        $stockMax->execute([$company_code, $company_code.'-'.$short_name.'-%']);
        $max_s = max((int)$max_s, (int)$stockMax->fetchColumn());
        // Archived tags remain reserved: deleting a device must not recycle its identity.
        $archived=$pdo->prepare('SELECT MAX(serial_no) FROM recycle_bin WHERE company_code=? AND unique_code=?');
        $archived->execute([$company_code,$short_name]);
        $max_s=max((int)$max_s,(int)$archived->fetchColumn());
        return ($max_s !== null && (int)$max_s > 0) ? (int)$max_s + 1 : 1;
    }
}

if (!function_exists('insert_asset_record')) {
    function insert_asset_record($pdo, $table, $data, $emp_id = null) {
        $stmt = $pdo->query("DESCRIBE `$table`");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $col_set = array_flip(array_map('strtolower', $columns));

        $has = function($col) use ($col_set) {
            return isset($col_set[strtolower($col)]);
        };

        $get_col = function($col) use ($columns) {
            foreach ($columns as $c) {
                if (strtolower($c) === strtolower($col)) {
                    return $c;
                }
            }
            return $col;
        };

        $insert_data = [];

        // 1. Company Code
        $company_code = $data['company_code'] ?? '';
        if ($has('company_code')) {
            $insert_data[$get_col('company_code')] = $company_code;
        }

        // 2. Unique Code
        $unique_code = $data['unique_code'] ?? $data['unique_id'] ?? '';
        if ($has('unique_code')) {
            $insert_data[$get_col('unique_code')] = $unique_code;
        }
        
        // 3. Serial Number
        $sl_no = $data['sl_no'] ?? $data['serial_no'] ?? null;
        if ($has('serial_no')) {
            if (empty($sl_no) || !is_numeric($sl_no)) {
                $serial_no = get_next_category_serial_no($pdo, $table, $company_code);
            } else {
                $serial_no = (int)$sl_no;
            }
            $insert_data[$get_col('serial_no')] = $serial_no;
        } else {
            $serial_no = is_numeric($sl_no) ? (int)$sl_no : 1;
        }

        // 4. Purbani Serial Number
        if ($has('purbani_serial_number')) {
            $purbani_sn = $data['purbani_serial_number'] ?? $data['product_prd_serial_number'] ?? '';
            if (empty($purbani_sn)) {
                $purbani_sn = $company_code . '-' . $unique_code . '-' . $serial_no;
            }
            $insert_data[$get_col('purbani_serial_number')] = $purbani_sn;
        }

        // 5. Product ID
        if ($has('product_id') && isset($data['product_id'])) {
            $insert_data[$get_col('product_id')] = $data['product_id'];
        }

        // 6. Item Name
        if ($has('item_name')) {
            $insert_data[$get_col('item_name')] = $data['item_name'] ?? '';
        }

        // 7. Manufacturer Serial Number (prd_serial_number)
        if ($has('prd_serial_number')) {
            $insert_data[$get_col('prd_serial_number')] = $data['prd_serial_number'] ?? '';
        }

        // 8. Brand Model
        if ($has('brand_model')) {
            $insert_data[$get_col('brand_model')] = $data['brand_model'] ?? '';
        }

        // 9. Specification
        if ($has('specification')) {
            $insert_data[$get_col('specification')] = $data['specification'] ?? '';
        }

        // 10. Purchase Date
        if ($has('purchase_date')) {
            $purchase_date = $data['purchase_date'] ?? $data['sr_date'] ?? date('Y-m-d');
            $insert_data[$get_col('purchase_date')] = empty($purchase_date) ? date('Y-m-d') : $purchase_date;
        }

        // 11. Purchase From / Vendor
        $purchase_from = $data['purchase_from'] ?? $data['purchase_from_vendor'] ?? '';
        if ($has('purchase_from_vendor')) {
            $insert_data[$get_col('purchase_from_vendor')] = $purchase_from;
        } elseif ($has('purchase_from')) {
            $insert_data[$get_col('purchase_from')] = $purchase_from;
        }

        // 12. Warranties
        $replacement_warranty = $data['replacement_warranty'] ?? $data['warranty_period'] ?? '';
        $service_warranty = $data['service_warranty'] ?? $data['warranty_period'] ?? '';
        $warranty_period = $data['warranty_period'] ?? (($replacement_warranty && $service_warranty && $replacement_warranty !== $service_warranty) ? ($replacement_warranty . ' (Replacement) | ' . $service_warranty . ' (Service)') : ($replacement_warranty ?: $service_warranty));

        if ($has('replacement_warranty')) {
            $insert_data[$get_col('replacement_warranty')] = $replacement_warranty;
        }
        if ($has('service_warranty')) {
            $insert_data[$get_col('service_warranty')] = $service_warranty;
        }
        if ($has('warranty_period')) {
            $insert_data[$get_col('warranty_period')] = $warranty_period;
        }

        // 13. Comments
        if ($has('comments')) {
            $insert_data[$get_col('comments')] = $data['comments'] ?? '';
        }

        // 14. Emp ID (operator/creator)
        $creator_emp_id = $emp_id ?? $data['emp_id'] ?? null;
        if ($has('emp_id')) {
            $insert_data[$get_col('emp_id')] = $creator_emp_id;
        }

        // 15. Present Condition / Item Condition / Status
        $present_cond = $data['present_condition'] ?? $data['present_status'] ?? $data['item_condition'] ?? 'In Stock';
        if (empty($present_cond)) $present_cond = 'In Stock';
        if ($has('present_condition')) {
            $insert_data[$get_col('present_condition')] = $present_cond;
        }
        if ($has('item_condition')) {
            $insert_data[$get_col('item_condition')] = $present_cond;
        }

        // 16. Assigned/Purchased User Info
        $raw_user_id = $data['purchased_for_user_id'] ?? $data['existing_user_id'] ?? $data['user_id'] ?? null;
        $validated_emp_id = null;
        if (!empty($raw_user_id)) {
            try {
                $stmt_check = $pdo->prepare("SELECT emp_id FROM employee_info WHERE emp_id = ?");
                $stmt_check->execute([$raw_user_id]);
                if ($stmt_check->rowCount() > 0) {
                    $validated_emp_id = (int)$raw_user_id;
                }
            } catch (Exception $e) {}
        }

        $user_name = $data['purchased_for_user'] ?? $data['purchase_for_user'] ?? $data['existing_user'] ?? $data['existing_user_name'] ?? $data['user_name'] ?? '';
        $user_desig = $data['purchased_for_user_designation'] ?? $data['purchased_user_designation'] ?? $data['user_designation'] ?? $data['existing_user_designation'] ?? '';
        $user_dept = $data['purchased_for_dept'] ?? $data['purchased_user_dept'] ?? $data['user_dept'] ?? $data['existing_dept'] ?? '';
        $user_section = $data['purchased_for_user_section'] ?? $data['purchased_user_section'] ?? $data['existing_section'] ?? $data['section'] ?? '';
        $user_company = $data['purchased_for_user_company'] ?? $data['existing_user_company'] ?? $data['consignee_company'] ?? $data['existing_company'] ?? $company_code;

        if ($has('purchased_for_user')) {
            $insert_data[$get_col('purchased_for_user')] = $user_name;
        }
        if ($has('purchased_for_user_id')) {
            $insert_data[$get_col('purchased_for_user_id')] = $validated_emp_id;
        }
        if ($has('purchased_for_user_designation')) {
            $insert_data[$get_col('purchased_for_user_designation')] = $user_desig;
        }
        if ($has('purchased_for_dept')) {
            $insert_data[$get_col('purchased_for_dept')] = $user_dept;
        }
        if ($has('purchased_for_user_section')) {
            $insert_data[$get_col('purchased_for_user_section')] = $user_section;
        }
        if ($has('purchased_for_user_company')) {
            $insert_data[$get_col('purchased_for_user_company')] = $user_company;
        }

        if ($has('existing_user')) {
            $insert_data[$get_col('existing_user')] = $user_name;
        }
        if ($has('existing_user_name')) {
            $insert_data[$get_col('existing_user_name')] = $user_name;
        }
        if ($has('existing_user_id')) {
            $insert_data[$get_col('existing_user_id')] = $validated_emp_id;
        }
        if ($has('existing_user_designation')) {
            $insert_data[$get_col('existing_user_designation')] = $user_desig;
        }
        if ($has('existing_dept')) {
            $insert_data[$get_col('existing_dept')] = $user_dept;
        }
        if ($has('existing_section')) {
            $insert_data[$get_col('existing_section')] = $user_section;
        }
        if ($has('existing_company')) {
            $insert_data[$get_col('existing_company')] = $user_company;
        }

        // 17. Flags
        if ($has('delete_flag')) {
            $insert_data[$get_col('delete_flag')] = $data['delete_flag'] ?? 0;
        }
        if ($has('transfer_flag')) {
            $insert_data[$get_col('transfer_flag')] = $data['transfer_flag'] ?? 0;
        }
        if ($has('scrap_flag')) {
            $insert_data[$get_col('scrap_flag')] = $data['scrap_flag'] ?? 0;
        }
        if ($has('h_w_replace_history')) {
            $insert_data[$get_col('h_w_replace_history')] = $data['h_w_replace_history'] ?? 'N/A';
        }

        // 18. Pass any additional specification / custom keys passed in $data
        foreach ($data as $k => $v) {
            if ($has($k) && !isset($insert_data[$get_col($k)])) {
                $insert_data[$get_col($k)] = $v;
            }
        }

        $fields = array_keys($insert_data);
        $placeholders = array_map(fn($f) => ":$f", $fields);
        
        $sql = "INSERT INTO `$table` (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt_insert = $pdo->prepare($sql);
        
        $binds = [];
        foreach ($insert_data as $field => $val) {
            $binds[":$field"] = $val;
        }
        return $stmt_insert->execute($binds);
    }
}

if (!function_exists('insert_binned_or_scrapped_record')) {
    function insert_binned_or_scrapped_record($pdo, $target_table, $item_data, $ignore = true) {
        unset($item_data['delete_flag'], $item_data['transfer_flag'], $item_data['scrap_flag']);
        if ($target_table !== 'scrap') {
            unset($item_data['location']);
        }
        static $table_columns_cache = [];
        if (!isset($table_columns_cache[$target_table])) {
            $stmt = $pdo->query("DESCRIBE `$target_table`");
            $table_columns_cache[$target_table] = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'Field');
        }

        $columns_by_name = $table_columns_cache[$target_table];
        $filtered_data = array_intersect_key($item_data, $columns_by_name);
        foreach ($filtered_data as $field => $value) {
            $column = $columns_by_name[$field];
            $nullable_typed_field = $column['Null'] === 'YES'
                && preg_match('/^(?:tinyint|smallint|mediumint|int|bigint|decimal|float|double|date|datetime|timestamp|time|year)\b/i', $column['Type']);
            if ($nullable_typed_field && ($value === null || (is_string($value) && trim($value) === ''))) {
                $filtered_data[$field] = null;
            } elseif ($value === null) {
                $filtered_data[$field] = '';
            }
        }

        if (empty($filtered_data)) return false;

        $columns = array_keys($filtered_data);
        $placeholders = array_map(fn($col) => ":$col", $columns);
        $values = array_combine($placeholders, $filtered_data);

        $ignore_sql = $ignore ? "IGNORE " : "";
        $sql = "INSERT {$ignore_sql}INTO `$target_table` (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($values);
    }
}

if (!function_exists('record_stock_out_assignment')) {
    function record_stock_out_assignment($pdo, $product_id, $company_code, $emp_id = null, $remarks = 'Assigned via Category Entry Form', $stock_in_id = null, bool $requireLinkedStock = false) {
        if (!$product_id) return false;
        $ownsTransaction=!$pdo->inTransaction();
        try {
            if($ownsTransaction)$pdo->beginTransaction();else $pdo->exec("SAVEPOINT assignment_stockout");
            $out_date = date('Y-m-d');
            $emp_val = !empty($emp_id) ? (string)$emp_id : 'N/A';
            
            // 1. Consume availability while retaining the source row and attached documents.
            $stockId=!empty($_POST['stock_in_id'])?(int)$_POST['stock_in_id']:(int)$stock_in_id;
            $assetTag=trim($_POST['purbani_serial_number']??'');$hardware=trim($_POST['prd_serial_number']??'');
            if($stockId){$q=$pdo->prepare('SELECT * FROM stock_in WHERE id=? AND (company_code=? OR consignee_company=?) FOR UPDATE');$q->execute([$stockId,$company_code,$company_code]);}
            else{
                $parts=[];$args=[$company_code];if($assetTag!==''){$parts[]='purbani_serial_number=?';$args[]=$assetTag;}if($hardware!==''&&!in_array(strtolower($hardware),['n/a','na','0','-'])){$parts[]='prd_serial_number=?';$args[]=$hardware;}
                $q=null;if($parts){$q=$pdo->prepare("SELECT * FROM stock_in WHERE company_code=? AND (".implode(' OR ',$parts).") AND quantity>0 AND present_status IN ('In Stock','Available','Assigned') ORDER BY id DESC LIMIT 2 FOR UPDATE");$q->execute($args);}
            }
            $rows=$q?$q->fetchAll(PDO::FETCH_ASSOC):[];
            if(count($rows)>1)throw new RuntimeException('Select the exact Stock In unit before assigning.');
            if($stockId&&!$rows)throw new RuntimeException('Selected stock unit is unavailable for this company.');
            if($rows){$stock=$rows[0];if((int)$stock['product_id'] !== (int)$product_id)throw new RuntimeException('The selected stock unit belongs to a different product.');if((int)$stock['quantity']<1)throw new RuntimeException('This stock unit has already been assigned.');
                preserve_assigned_stock_purchase($pdo,$stock,$company_code,$assetTag,$hardware);
                $remaining=max(0,(int)$stock['quantity']-1);
                if((float)$stock['unit_price']<=0&&(float)$stock['total_cost']>0)$pdo->prepare('UPDATE stock_in SET unit_price=? WHERE id=?')->execute([(float)$stock['total_cost']/(int)$stock['quantity'],$stock['id']]);
                $pdo->prepare('UPDATE stock_in SET quantity=?,present_status=? WHERE id=?')->execute([$remaining,$remaining>0?'In Stock':'Assigned',$stock['id']]);
            }

            // 2. Deduct from specific branch stock
            $stmt_b = $pdo->prepare("UPDATE branch_stocks SET current_stock = current_stock - 1 WHERE product_id = ? AND company_name = ? AND current_stock > 0");
            if ($rows || !$requireLinkedStock) {
                $stmt_b->execute([$product_id, $company_code]);
                if ($rows && $stmt_b->rowCount() !== 1) throw new RuntimeException('No available units remain in this office.');
            }

            // 4. Insert into stock_out history table
            if (is_file(__DIR__ . '/operation_audit_helper.php')) {
                require_once __DIR__ . '/operation_audit_helper.php';
            }
            if (function_exists('inventory_operation_column_exists') && inventory_operation_column_exists($pdo, 'stock_out', 'issued_by')) {
                $op = inventory_current_operator($pdo);
                $stmt_out = $pdo->prepare("INSERT INTO stock_out (product_id, quantity, out_date, emp_id, remarks, company_code, issued_by, issued_by_name) VALUES (?, 1, ?, ?, ?, ?, ?, ?)");
                $stmt_out->execute([$product_id, $out_date, $emp_val, $remarks, $company_code, $op['emp_id'], $op['name']]);
            } else {
                $stmt_out = $pdo->prepare("INSERT INTO stock_out (product_id, quantity, out_date, emp_id, remarks, company_code) VALUES (?, 1, ?, ?, ?, ?)");
                $stmt_out->execute([$product_id, $out_date, $emp_val, $remarks, $company_code]);
            }

            if($ownsTransaction)$pdo->commit();else $pdo->exec("RELEASE SAVEPOINT assignment_stockout");
            return true;
        } catch (Exception $e) {
            if($pdo->inTransaction()){if($ownsTransaction)$pdo->rollBack();else {$pdo->exec("ROLLBACK TO SAVEPOINT assignment_stockout");$pdo->exec("RELEASE SAVEPOINT assignment_stockout");}}
            error_log("Error in record_stock_out_assignment: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('handle_asset_assignment_stock_out')) {
    function handle_asset_assignment_stock_out($pdo, $category, $company_code, $post_data = [], bool $requireLinkedStock = false) {
        if (empty($category) || asset_condition_destination($post_data['present_condition'] ?? null) !== null) return false;
        
        $brand_model = trim($post_data['brand_model'] ?? '');

        $stock_product_id = !empty($post_data['stock_in_product_id']) ? (int)$post_data['stock_in_product_id'] : 0;
        $stock_in_id = !empty($post_data['stock_in_id']) ? (int)$post_data['stock_in_id'] : 0;

        // 1. Resolve product_id dynamically from stock_catalog table by product_name or category
        if (!$stock_product_id && !empty($brand_model)) {
            $stmt_bm = $pdo->prepare("SELECT id FROM stock_catalog WHERE LOWER(product_name) LIKE LOWER(?) LIMIT 1");
            $stmt_bm->execute(['%' . $brand_model . '%']);
            $stock_product_id = (int)$stmt_bm->fetchColumn();
        }

        if (!$stock_product_id) {
            $norm_cat = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
            $stmt_pid = $pdo->prepare("SELECT id FROM stock_catalog
                WHERE LOWER(REPLACE(REPLACE(REPLACE(category, ' ', ''), '-', ''), '_', '')) = :norm_cat 
                   OR LOWER(REPLACE(REPLACE(REPLACE(product_name, ' ', ''), '-', ''), '_', '')) = :norm_cat 
                LIMIT 1");
            $stmt_pid->execute([':norm_cat' => $norm_cat]);
            $stock_product_id = (int)$stmt_pid->fetchColumn();
            
            // Auto-create product entry if not existing in products table so stock_out assignment never fails
            if (!$stock_product_id) {
                $cat_display = ucfirst(strtolower(str_replace(['_', '-'], ' ', $category)));
                $stock_product_id = stock_catalog_product($pdo, $cat_display, strtoupper(str_replace(' ', '_', $cat_display)), 'Serialized Asset');
            }
        }

        // 2. Resolve assigned employee ID / User / Dept details
        $existing_user_id = trim($post_data['existing_user_id'] ?? '');
        $purchased_for_user_id = trim($post_data['purchased_for_user_id'] ?? '');
        $emp_id_post = trim($post_data['emp_id'] ?? '');
        $assigned_emp = !empty($existing_user_id) ? $existing_user_id : (!empty($purchased_for_user_id) ? $purchased_for_user_id : (!empty($emp_id_post) ? $emp_id_post : 'N/A'));

        // 3. Build rich remarks detailing user, department, and asset info
        $assigned_name = trim($post_data['existing_user'] ?? $post_data['purchased_for_user'] ?? '');
        $assigned_dept = trim($post_data['existing_dept'] ?? $post_data['purchased_for_dept'] ?? '');
        $brand_model = trim($post_data['brand_model'] ?? '');
        $purbani_sn = trim($post_data['purbani_serial_number'] ?? $post_data['prd_serial_number'] ?? '');

        $detail_parts = [];
        if ($brand_model) $detail_parts[] = "Brand: $brand_model";
        if ($purbani_sn) $detail_parts[] = "S/N: $purbani_sn";
        if ($assigned_name) $detail_parts[] = "User: $assigned_name";
        if ($assigned_dept) $detail_parts[] = "Dept: $assigned_dept";

        $category_label = ucfirst(strtolower(str_replace(['_', '-'], ' ', $category)));
        $remarks = "Assigned via $category_label entry";
        if (!empty($detail_parts)) {
            $remarks .= " (" . implode(' | ', $detail_parts) . ")";
        }

        // 4. Record stock out and deduct from stock_in
        return record_stock_out_assignment($pdo, $stock_product_id, $company_code, $assigned_emp, $remarks, $stock_in_id, $requireLinkedStock);
    }
}
if(isset($pdo)) InventoryCompanyScope::bootstrap($pdo);
// Old print/edit/progress URLs remain valid after yearly renumbering.
if(isset($pdo)&&$pdo instanceof PDO){
 foreach(['req_id','requisition_id','delete_req_id'] as $key){
  if(isset($_GET[$key])&&is_string($_GET[$key]))$_GET[$key]=resolve_requisition_number($pdo,trim($_GET[$key]));
  if(isset($_POST[$key])&&is_string($_POST[$key]))$_POST[$key]=resolve_requisition_number($pdo,trim($_POST[$key]));
 }
}
require_once __DIR__.'/system_pause_helper.php';
if(isset($pdo))inventory_enforce_system_pause($pdo);
require_once __DIR__.'/module_access.php';
if(isset($pdo))inventory_enforce_route($pdo);
?>
