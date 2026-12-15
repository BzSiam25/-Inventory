<?php

// Super Admin access is determined by role. The stored wildcard makes that scope visible in the directory data.
const INVENTORY_SUPER_ADMIN_MODULE_PERMISSIONS = '["*"]';

function inventory_backfill_super_admin_details(PDO $db): int
{
    $update = $db->prepare("UPDATE admin a
        LEFT JOIN employee_info e ON a.emp_id = CAST(e.emp_id AS CHAR)
        SET a.factory_name = IF(NULLIF(TRIM(a.factory_name), '') IS NULL, 'HO', a.factory_name),
            a.designation = IF(NULLIF(TRIM(a.designation), '') IS NULL, NULLIF(TRIM(e.designation), ''), a.designation),
            a.department = IF(NULLIF(TRIM(a.department), '') IS NULL, NULLIF(TRIM(e.department), ''), a.department),
            a.module_permissions = IF(NULLIF(TRIM(a.module_permissions), '') IS NULL, ?, a.module_permissions)
        WHERE a.role = 'super_admin'
          AND (NULLIF(TRIM(a.factory_name), '') IS NULL
            OR NULLIF(TRIM(a.module_permissions), '') IS NULL
            OR (NULLIF(TRIM(a.designation), '') IS NULL AND NULLIF(TRIM(e.designation), '') IS NOT NULL)
            OR (NULLIF(TRIM(a.department), '') IS NULL AND NULLIF(TRIM(e.department), '') IS NOT NULL))");
    $update->execute([INVENTORY_SUPER_ADMIN_MODULE_PERMISSIONS]);
    return $update->rowCount();
}
