<?php
/**
 * Product requisition summary fields, derived from the child tables.
 *
 * product_requisition used to keep comma-joined copies of its items and beneficiaries
 * (item_name, quantity, beneficiary_name ...). Those copies drifted from the real rows,
 * so pages now read them from requisition_items / requisition_beneficiaries instead.
 * The aliases keep the old column names, so `$row['item_name']` keeps working.
 *
 * Use after `pr.*` so the derived values win while the old columns still exist:
 *     SELECT pr.* {product_requisition_summary_sql('pr')} FROM product_requisition pr
 */

if (!function_exists('product_requisition_summary_sql')) {
    function product_requisition_summary_sql(string $alias = 'pr'): string
    {
        $items = function (string $expr, string $sep = ', ', bool $distinct = true) use ($alias): string {
            return "(SELECT GROUP_CONCAT(" . ($distinct ? 'DISTINCT ' : '') . "NULLIF($expr, '') ORDER BY __ri.id SEPARATOR '$sep')"
                . " FROM requisition_items __ri WHERE __ri.requisition_id = $alias.requisition_id)";
        };
        $beneficiaries = function (string $column) use ($alias): string {
            return "(SELECT GROUP_CONCAT(DISTINCT NULLIF(__rb.$column, '') ORDER BY __rb.id SEPARATOR ', ')"
                . " FROM requisition_beneficiaries __rb WHERE __rb.requisition_id = $alias.requisition_id)";
        };

        return ",\n " . implode(",\n ", [
            $items('__ri.item_name') . ' AS item_name',
            $items('__ri.specification', '; ', false) . ' AS specification',
            "(SELECT SUM(__ri.requested_qty) FROM requisition_items __ri WHERE __ri.requisition_id = $alias.requisition_id) AS quantity",
            $items('__ri.required_for') . ' AS required_for',
            $items('__ri.purpose_reason', '; ', false) . ' AS purpose_reason',
            $items('__ri.product_status') . ' AS product_status',
            $items('__ri.serial_no') . ' AS serial_no',
            $beneficiaries('beneficiary_name') . ' AS beneficiary_name',
            $beneficiaries('beneficiary_emp_id') . ' AS beneficiary_emp_id',
            $beneficiaries('beneficiary_designation') . ' AS beneficiary_designation',
            $beneficiaries('beneficiary_dept') . ' AS beneficiary_dept',
            $beneficiaries('beneficiary_section') . ' AS beneficiary_section',
        ]);
    }
}

if (!function_exists('product_requisition_first_beneficiary_sql')) {
    /** First beneficiary row's column, for list queries that show one person per requisition. */
    function product_requisition_first_beneficiary_sql(string $column, string $alias = 'pr'): string
    {
        return "(SELECT __rb1.$column FROM requisition_beneficiaries __rb1 WHERE __rb1.requisition_id = $alias.requisition_id ORDER BY __rb1.id LIMIT 1)";
    }
}

if (!function_exists('fetch_product_requisition')) {
    /** Header row plus derived summary fields, or null. */
    function fetch_product_requisition(PDO $pdo, string $requisitionId, bool $forUpdate = false): ?array
    {
        $stmt = $pdo->prepare('SELECT pr.*' . product_requisition_summary_sql('pr')
            . ' FROM product_requisition pr WHERE pr.requisition_id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''));
        $stmt->execute([$requisitionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('ensure_requisition_allocation_columns')) {
    /**
     * Department / office allocation target of a shared-asset requisition.
     * Earlier this lived only inside the beneficiary summary text and was overwritten on edit.
     */
    function ensure_requisition_allocation_columns(PDO $pdo): void
    {
        static $ready = [];
        $key = spl_object_id($pdo);
        if (isset($ready[$key])) return;
        $columns = $pdo->query('SHOW COLUMNS FROM product_requisition')->fetchAll(PDO::FETCH_COLUMN);
        $add = [];
        if (!in_array('allocation_department', $columns, true)) $add[] = 'ADD COLUMN allocation_department VARCHAR(255) NULL DEFAULT NULL';
        if (!in_array('allocation_section', $columns, true)) $add[] = 'ADD COLUMN allocation_section VARCHAR(150) NULL DEFAULT NULL';
        if (!in_array('allocation_extra_targets', $columns, true)) $add[] = 'ADD COLUMN allocation_extra_targets TEXT NULL DEFAULT NULL';
        if ($add) $pdo->exec('ALTER TABLE product_requisition ' . implode(', ', $add));
        $ready[$key] = true;
    }
}
