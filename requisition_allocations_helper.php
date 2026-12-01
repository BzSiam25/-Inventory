<?php
/**
 * Shared-asset allocation targets of a product requisition.
 *
 * One row per target. Position 0 is the primary target from the form's
 * "Department / Shared allocation" card; later positions are the extra targets.
 * Before Phase 3 these lived on product_requisition (location_room, allocation_scope,
 * custodian_*, allocation_department / _section / _extra_targets). Extra targets were
 * a comma-joined label, and their section and location were never saved.
 *
 * Also links requisition beneficiaries and custodians to employee_info. The link is
 * optional: department rows ("DEPT") and employees missing from the master list stay
 * unlinked. Name and designation are kept as written at requisition time.
 */

if (!function_exists('ensure_requisition_allocations_schema')) {
    function ensure_requisition_allocations_schema(PDO $pdo): void
    {
        static $ready = [];
        $key = spl_object_id($pdo);
        if (isset($ready[$key])) return;
        $ready[$key] = true;

        // DDL commits an open transaction, so it only runs when something is missing.
        $exists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'requisition_allocations'")->fetchColumn();
        if (!$exists) $pdo->exec("CREATE TABLE requisition_allocations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            requisition_id VARCHAR(100) NOT NULL,
            position SMALLINT NOT NULL DEFAULT 0,
            scope VARCHAR(20) NOT NULL DEFAULT 'department',
            company_code VARCHAR(50) NULL,
            department VARCHAR(255) NULL,
            section VARCHAR(150) NULL,
            location_room VARCHAR(150) NULL,
            custodian_emp_id VARCHAR(50) NULL,
            custodian_name VARCHAR(150) NULL,
            custodian_designation VARCHAR(100) NULL,
            custodian_ref INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_requisition_allocation_position (requisition_id, position),
            KEY idx_requisition_allocation_custodian (custodian_ref),
            CONSTRAINT fk_req_allocations_requisition FOREIGN KEY (requisition_id)
                REFERENCES product_requisition (requisition_id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        try {
            $hasRef = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'requisition_beneficiaries' AND column_name = 'employee_ref'")->fetchColumn();
            if (!$hasRef) {
                $pdo->exec('ALTER TABLE requisition_beneficiaries ADD COLUMN employee_ref INT NULL DEFAULT NULL AFTER beneficiary_emp_id, ADD KEY idx_req_beneficiary_employee (employee_ref)');
            }
        } catch (Exception $e) { error_log('requisition_beneficiaries.employee_ref: ' . $e->getMessage()); }

        // Requisitions saved before this table existed: copy their header allocation once.
        try { requisition_allocations_backfill_from_header($pdo); }
        catch (Exception $e) { error_log('Requisition allocation backfill failed: ' . $e->getMessage()); }
    }
}

if (!function_exists('requisition_office_label')) {
    function requisition_office_label(string $company): string
    {
        return $company === 'HO' ? 'Head Office All' : 'Whole Office (' . $company . ')';
    }
}

if (!function_exists('requisition_allocation_label')) {
    /** Text used on prints and in item "required for" fields, e.g. "Finance [HO]". */
    function requisition_allocation_label(array $a, bool $withCompany = true): string
    {
        if (($a['scope'] ?? '') === 'office') return requisition_office_label((string)($a['company_code'] ?? ''));
        $label = trim((string)($a['department'] ?? ''));
        if ($withCompany && !empty($a['company_code'])) $label .= ' [' . $a['company_code'] . ']';
        return $label;
    }
}

if (!function_exists('save_requisition_allocations')) {
    /** Replaces the allocation rows of one requisition. Each entry: scope, company_code, department, section, location_room, custodian_*. */
    function save_requisition_allocations(PDO $pdo, string $requisitionId, array $allocations): void
    {
        ensure_requisition_allocations_schema($pdo);
        $pdo->prepare('DELETE FROM requisition_allocations WHERE requisition_id = ?')->execute([$requisitionId]);
        $insert = $pdo->prepare('INSERT INTO requisition_allocations (requisition_id, position, scope, company_code, department, section,
            location_room, custodian_emp_id, custodian_name, custodian_designation) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $nullable = fn($v) => ($v === null || trim((string)$v) === '') ? null : trim((string)$v);
        foreach (array_values($allocations) as $position => $a) {
            $insert->execute([
                $requisitionId, $position, ($a['scope'] ?? '') === 'office' ? 'office' : 'department',
                $nullable($a['company_code'] ?? null), $nullable($a['department'] ?? null), $nullable($a['section'] ?? null),
                $nullable($a['location_room'] ?? null), $nullable($a['custodian_emp_id'] ?? null),
                $nullable($a['custodian_name'] ?? null), $nullable($a['custodian_designation'] ?? null),
            ]);
        }
        link_requisition_employees($pdo, $requisitionId);
    }
}

if (!function_exists('link_requisition_employees')) {
    /** Sets employee_ref / custodian_ref where the typed employee ID exists in employee_info. Pass null for all requisitions. */
    function link_requisition_employees(PDO $pdo, ?string $requisitionId = null): void
    {
        $where = $requisitionId === null ? '' : ' AND x.requisition_id = ?';
        $params = $requisitionId === null ? [] : [$requisitionId];
        // Only sets links; a user scoped to one company cannot see other companies' employees,
        // so a missing match must not clear an existing link.
        $pdo->prepare("UPDATE requisition_beneficiaries x
            JOIN employee_info e ON e.emp_id = CAST(x.beneficiary_emp_id AS UNSIGNED)
            SET x.employee_ref = e.emp_id
            WHERE x.beneficiary_emp_id REGEXP '^[0-9]{1,9}$' AND NOT (x.employee_ref <=> e.emp_id)$where")->execute($params);
        $pdo->prepare("UPDATE requisition_allocations x
            JOIN employee_info e ON e.emp_id = CAST(x.custodian_emp_id AS UNSIGNED)
            SET x.custodian_ref = e.emp_id
            WHERE x.custodian_emp_id REGEXP '^[0-9]{1,9}$' AND NOT (x.custodian_ref <=> e.emp_id)$where")->execute($params);
    }
}

if (!function_exists('requisition_allocations_backfill_from_header')) {
    /**
     * Creates allocation rows for requisitions whose allocation still sits on old header columns.
     * Works with whichever of those columns exist. Returns requisition IDs whose department name
     * could not be recovered (an earlier edit had overwritten it).
     */
    function requisition_allocations_backfill_from_header(PDO $pdo): array
    {
        $cols = $pdo->query('SHOW COLUMNS FROM product_requisition')->fetchAll(PDO::FETCH_COLUMN);
        $legacy = array_values(array_intersect(['location_room', 'allocation_scope', 'custodian_emp_id', 'custodian_name', 'custodian_designation',
            'allocation_department', 'allocation_section', 'allocation_extra_targets', 'beneficiary_name', 'beneficiary_dept', 'beneficiary_section'], $cols));
        $markers = array_intersect(['location_room', 'allocation_scope', 'custodian_emp_id', 'allocation_department'], $legacy);

        $candidates = "pr.requisition_mode IN ('department','hybrid')";
        foreach ($markers as $c) $candidates .= " OR (pr.`$c` IS NOT NULL AND pr.`$c` <> '')";
        $select = 'pr.requisition_id, pr.requisition_mode, pr.company_name' . ($legacy ? ', ' . implode(', ', array_map(fn($c) => "pr.`$c`", $legacy)) : '');
        $rows = $pdo->query("SELECT $select FROM product_requisition pr
            WHERE ($candidates) AND NOT EXISTS (SELECT 1 FROM requisition_allocations ra WHERE ra.requisition_id = pr.requisition_id)")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return [];

        // Department-mode requisitions saved one beneficiary row standing for the department
        // (emp ID "DEPT", or the custodian's ID). Hybrid rows are employees, so only DEPT/SHARED count there.
        $deptRow = $pdo->prepare("SELECT beneficiary_dept, beneficiary_section FROM requisition_beneficiaries
            WHERE requisition_id = ? AND (? = 'department' OR UPPER(beneficiary_emp_id) IN ('DEPT','SHARED'))
            ORDER BY UPPER(beneficiary_emp_id) IN ('DEPT','SHARED') DESC, id LIMIT 1");
        $unresolved = [];
        foreach ($rows as $r) {
            $scope = ($r['allocation_scope'] ?? '') === 'office' ? 'office' : 'department';
            $department = $r['allocation_department'] ?? null;
            $section = $r['allocation_section'] ?? null;
            if (!$department) {
                $deptRow->execute([$r['requisition_id'], $r['requisition_mode']]);
                if ($d = $deptRow->fetch(PDO::FETCH_ASSOC)) { $department = $d['beneficiary_dept']; $section = $section ?: $d['beneficiary_section']; }
            }
            if (!$department && $r['requisition_mode'] === 'department' && !empty($r['beneficiary_dept'])) {
                $department = trim(explode(',', $r['beneficiary_dept'])[0]);
                $section = $section ?: ($r['beneficiary_section'] ?? null);
            }
            // Hybrid headers were saved as "Alice, Bob & <Department> (Shared)" until an edit overwrote them.
            if (!$department && !empty($r['beneficiary_name']) && preg_match('/&\s*(.+?)\s*\(Shared\)\s*$/', $r['beneficiary_name'], $m)) {
                $department = trim($m[1]);
            }
            if (!$department && $scope === 'department' && $r['requisition_mode'] !== 'individual') $unresolved[] = $r['requisition_id'];

            $allocations = [[
                'scope' => $scope, 'company_code' => $r['company_name'], 'department' => $scope === 'office' ? null : $department,
                'section' => $section, 'location_room' => $r['location_room'] ?? null,
                'custodian_emp_id' => $r['custodian_emp_id'] ?? null, 'custodian_name' => $r['custodian_name'] ?? null,
                'custodian_designation' => $r['custodian_designation'] ?? null,
            ]];
            // Extra targets were stored as "Finance [KTL], Whole Office (PTL)".
            foreach (array_filter(array_map('trim', preg_split('/,\s*(?![^\[]*\])/', (string)($r['allocation_extra_targets'] ?? '')))) as $label) {
                if (preg_match('/^(.+?)\s*\[([^\]]+)\]$/', $label, $m)) $allocations[] = ['scope' => 'department', 'department' => $m[1], 'company_code' => $m[2]];
                elseif (preg_match('/^Whole Office \(([^)]+)\)$/', $label, $m)) $allocations[] = ['scope' => 'office', 'company_code' => $m[1]];
                elseif ($label === 'Head Office All') $allocations[] = ['scope' => 'office', 'company_code' => 'HO'];
                else $allocations[] = ['scope' => 'department', 'department' => $label];
            }
            save_requisition_allocations($pdo, $r['requisition_id'], $allocations);
        }
        return $unresolved;
    }
}

if (!function_exists('requisition_allocation_summary_sql')) {
    /** Old header field names, derived from requisition_allocations, for use after `pr.*`. */
    function requisition_allocation_summary_sql(string $alias = 'pr'): string
    {
        $primary = fn(string $col) => "(SELECT __ra.$col FROM requisition_allocations __ra WHERE __ra.requisition_id = $alias.requisition_id AND __ra.position = 0)";
        $extraLabel = "CASE WHEN __rx.scope = 'office' THEN IF(__rx.company_code = 'HO', 'Head Office All', CONCAT('Whole Office (', COALESCE(__rx.company_code, ''), ')'))"
            . " ELSE CONCAT(COALESCE(__rx.department, ''), IF(__rx.company_code IS NULL OR __rx.company_code = '', '', CONCAT(' [', __rx.company_code, ']'))) END";
        return ",\n " . implode(",\n ", [
            $primary('scope') . ' AS allocation_scope',
            "(SELECT CASE WHEN __rd.scope = 'office' THEN IF(__rd.company_code = 'HO', 'Head Office All', CONCAT('Whole Office (', COALESCE(__rd.company_code, ''), ')')) ELSE __rd.department END"
                . " FROM requisition_allocations __rd WHERE __rd.requisition_id = $alias.requisition_id AND __rd.position = 0) AS allocation_department",
            $primary('section') . ' AS allocation_section',
            $primary('location_room') . ' AS location_room',
            $primary('custodian_emp_id') . ' AS custodian_emp_id',
            $primary('custodian_name') . ' AS custodian_name',
            $primary('custodian_designation') . ' AS custodian_designation',
            "(SELECT GROUP_CONCAT($extraLabel ORDER BY __rx.position SEPARATOR ', ') FROM requisition_allocations __rx WHERE __rx.requisition_id = $alias.requisition_id AND __rx.position > 0) AS allocation_extra_targets",
        ]);
    }
}

if (!function_exists('requisition_allocations_unresolved')) {
    /** Department / hybrid requisitions whose department target is unknown. */
    function requisition_allocations_unresolved(PDO $pdo): array
    {
        return $pdo->query("SELECT pr.requisition_id FROM product_requisition pr
            LEFT JOIN requisition_allocations ra ON ra.requisition_id = pr.requisition_id AND ra.position = 0
            WHERE pr.requisition_mode IN ('department','hybrid')
              AND (ra.id IS NULL OR (ra.scope = 'department' AND (ra.department IS NULL OR ra.department = '')))
            ORDER BY pr.id")->fetchAll(PDO::FETCH_COLUMN);
    }
}
