<?php
require_once __DIR__ . '/employee_lookup_helper.php';

// Bulk upload employee verification.
// Manage Employees (employee_info) is the source of truth: every employee name, ID,
// designation, department and section in an uploaded row must match it, otherwise the
// row fails. Matching rows take the exact Manage Employees spelling.

function bulk_employee_blocks(): array
{
    return [
        'existing' => [
            'label' => 'Existing User',
            'id' => ['existing_user_id', 'user_id'],
            'name' => ['existing_user', 'existing_user_name'],
            'designation' => ['existing_user_designation', 'user_designation'],
            'department' => ['existing_dept', 'user_dept'],
            'section' => ['existing_section'],
            'company' => ['existing_company'],
        ],
        'purchased' => [
            'label' => 'Purchased for User',
            'id' => ['purchased_for_user_id'],
            'name' => ['purchased_for_user', 'purchase_for'],
            'designation' => ['purchased_for_user_designation'],
            'department' => ['purchased_for_dept'],
            'section' => ['purchased_for_user_section'],
            'company' => ['purchased_for_user_company'],
        ],
    ];
}

function bulk_employee_is_blank($value): bool
{
    if ($value === null) {
        return true;
    }
    $text = strtoupper(trim((string) $value));
    return in_array($text, ['', '-', '--', '---', 'N/A', 'NA', 'N.A.', 'N/A.', 'NULL', 'NONE', 'NIL',
        'NOT AVAILABLE', 'NOT ASSIGNED', 'UNASSIGNED', 'UNKNOWN', 'EMPTY', '?'], true)
        || preg_match('/^[0\-\/\.\s]+$/', $text) === 1;
}

function bulk_employee_normalize($value): string
{
    // Only letter case and repeated spaces are ignored; spelling must match.
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value)), 'UTF-8');
}

final class BulkEmployeeDirectory
{
    private array $byId = [];
    private array $byName = [];
    private array $departments = [];
    private array $sections = [];
    private array $offices;

    public function __construct(PDO $pdo, string $company)
    {
        $this->offices = array_map('bulk_employee_normalize', employee_company_aliases($company));
        $stmt = $pdo->query('SELECT emp_id, name, designation, department, section, company FROM employee_info ORDER BY emp_id');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $employee) {
            $id = trim((string) $employee['emp_id']);
            $this->byId[$id] = $employee;
            $name = bulk_employee_normalize($employee['name'] ?? '');
            if ($name !== '') {
                $this->byName[$name][] = $employee;
            }
            $department = trim((string) $employee['department']);
            if ($this->belongsToOffice($employee) && !bulk_employee_is_blank($department)) {
                $departmentKey = bulk_employee_normalize($department);
                $this->departments[$departmentKey] ??= $department;
                $section = trim((string) $employee['section']);
                if (!bulk_employee_is_blank($section)) {
                    $this->sections[$departmentKey][bulk_employee_normalize($section)] ??= $section;
                }
            }
        }
        ksort($this->departments, SORT_NATURAL);
    }

    public function belongsToOffice(array $employee): bool
    {
        return in_array(bulk_employee_normalize($employee['company'] ?? ''), $this->offices, true);
    }

    public function departments(): array
    {
        return array_values($this->departments);
    }

    public function department(string $name): ?string
    {
        return $this->departments[bulk_employee_normalize($name)] ?? null;
    }

    public function departmentSections(): array
    {
        $result = [];
        foreach ($this->departments as $key => $department) {
            $sections = array_values($this->sections[$key] ?? []);
            natcasesort($sections);
            $result[$department] = array_values($sections);
        }
        return $result;
    }

    public function section(string $department, string $name): ?string
    {
        return $this->sections[bulk_employee_normalize($department)][bulk_employee_normalize($name)] ?? null;
    }

    public function find(string $id): ?array
    {
        return $this->byId[$id] ?? null;
    }

    public function named(string $name, bool $officeOnly = false): array
    {
        $matches = $this->byName[bulk_employee_normalize($name)] ?? [];
        if ($officeOnly || count($matches) > 1) {
            $local = array_values(array_filter($matches, [$this, 'belongsToOffice']));
            if ($officeOnly || count($local) === 1) {
                return $local;
            }
        }
        return $matches;
    }
}

/**
 * @param array $values Uploaded values keyed by database column.
 * @param array $columns Columns that exist in the target table.
 * @return array{0: string[], 1: array<string, string>} [errors, values to store]
 */
function bulk_verify_employee_row(BulkEmployeeDirectory $directory, array $values, array $columns, ?string $assignment = null): array
{
    $errors = [];
    $fills = [];
    $fieldLabels = ['name' => 'Name', 'designation' => 'Designation', 'department' => 'Department', 'section' => 'Section'];
    foreach (bulk_employee_blocks() as $kind => $block) {
        $explicitEmployee = $kind === 'existing' && $assignment === 'employee';
        if ($kind === 'existing' && in_array($assignment, ['department', 'stock'], true)) {
            continue;
        }
        $given = [];
        foreach (['id', 'name', 'designation', 'department', 'section'] as $field) {
            foreach ($block[$field] as $column) {
                if (array_key_exists($column, $values) && !bulk_employee_is_blank($values[$column])) {
                    $given[$field] = ['column' => $column, 'value' => trim((string) $values[$column])];
                    break;
                }
            }
        }
        if (!$given) {
            if ($explicitEmployee) $errors[] = 'Enter the Existing User name or Employee ID in the ledger.';
            continue;
        }

        $label = $block['label'];
        $employee = null;
        if (isset($given['id'])) {
            $id = $given['id']['value'];
            if (!preg_match('/^[0-9]{1,12}$/D', $id)) {
                $errors[] = "$label ID \"$id\" is not a valid employee ID.";
                continue;
            }
            $employee = $directory->find($id);
            if (!$employee || ($explicitEmployee && !$directory->belongsToOffice($employee))) {
                $location = $explicitEmployee ? ' for the selected office' : '';
                $errors[] = "$label ID \"$id\" was not found in Manage Employees$location.";
                continue;
            }
        } elseif (isset($given['name'])) {
            $matches = $directory->named($given['name']['value'], $explicitEmployee);
            if (count($matches) === 0) {
                $location = $explicitEmployee ? ' for the selected office' : '';
                $errors[] = "$label \"{$given['name']['value']}\" was not found in Manage Employees$location. Check the spelling or add the Employee ID.";
                continue;
            }
            if (count($matches) > 1) {
                $errors[] = "$label \"{$given['name']['value']}\" matches more than one employee in Manage Employees. Add the Employee ID.";
                continue;
            }
            $employee = $matches[0];
        } else {
            $errors[] = "$label designation, department or section is given without an employee name or ID.";
            continue;
        }

        if ($kind === 'existing' && !$directory->belongsToOffice($employee)) {
            $errors[] = 'Existing User does not belong to the selected office.';
            continue;
        }
        foreach ($fieldLabels as $field => $fieldLabel) {
            if (!isset($given[$field])) {
                continue;
            }
            $expected = trim((string) ($employee[$field] ?? ''));
            if (bulk_employee_normalize($given[$field]['value']) !== bulk_employee_normalize($expected)) {
                $errors[] = "$label $fieldLabel \"{$given[$field]['value']}\" does not match Manage Employees "
                    . ($expected === '' ? '(empty)' : "\"$expected\"") . " for ID {$employee['emp_id']}.";
            }
        }

        foreach (['id' => 'emp_id', 'name' => 'name', 'designation' => 'designation',
            'department' => 'department', 'section' => 'section', 'company' => 'company'] as $field => $source) {
            $value = trim((string) ($employee[$source] ?? ''));
            if ($explicitEmployee) {
                foreach ($block[$field] as $column) {
                    $fills[$column] = $value;
                }
                continue;
            }
            if ($value === '') {
                continue;
            }
            $targets = $block[$field];
            if (isset($given[$field])) {
                array_unshift($targets, $given[$field]['column']);
            }
            foreach ($targets as $column) {
                if (in_array($column, $columns, true)) {
                    if ($field === 'company' && array_key_exists($column, $values) && !bulk_employee_is_blank($values[$column])) {
                        break;
                    }
                    $fills[$column] = $value;
                    break;
                }
            }
        }
    }
    return [$errors, $errors ? [] : $fills];
}

function bulk_assignment_type(array $values, mixed $assignment): string
{
    $type = is_array($assignment) ? ($assignment['type'] ?? '') : '';
    if ($type !== 'auto') return is_string($type) ? $type : '';
    $destination = asset_condition_destination($values['present_condition'] ?? null);
    if ($destination) return $destination;
    foreach (['existing_user_id', 'user_id', 'existing_user', 'existing_user_name'] as $key) {
        if (!bulk_employee_is_blank($values[$key] ?? null)) return 'employee';
    }
    foreach (['existing_dept', 'user_dept', 'assigned_department'] as $key) {
        if (!bulk_employee_is_blank($values[$key] ?? null)) return 'ledger_department';
    }
    return '';
}

function bulk_verify_assignment_row(BulkEmployeeDirectory $directory, array $values, array $columns, string $company, mixed $assignment): array
{
    $destination = asset_condition_destination($values['present_condition'] ?? null);
    if ($assignment === null) {
        return bulk_verify_employee_row($directory, $values, $columns);
    }
    $type = bulk_assignment_type($values, $assignment);
    if (!in_array($type, ['employee', 'department', 'ledger_department', 'old_stock_in', 'scrap'], true)) {
        return [['Select an assignment type or enter an employee or department.'], []];
    }
    $rowCompany = $values['company_code'] ?? '';
    if (!bulk_employee_is_blank($rowCompany) && employee_company_code($rowCompany) !== $company) {
        return [['The ledger office does not match the selected office.'], []];
    }
    if (in_array($type, ['old_stock_in', 'scrap'], true)) {
        [$errors, $fills] = bulk_verify_employee_row($directory, $values, $columns, 'stock');
        $fills['present_condition'] = $type === 'scrap' ? 'Out of Order' : 'Stock in Hand';
        return [$errors, $fills];
    }

    $fromLedger = $type === 'ledger_department';
    $scope = $fromLedger ? 'department' : $type;
    [$errors, $fills] = bulk_verify_employee_row($directory, $values, $columns, $scope);
    if ($destination !== null) $fills['present_condition'] = 'Running';
    if ($errors) return [$errors, []];
    $department = '';
    $section = '';
    if ($scope === 'department') {
        $departmentFields = ['existing_dept', 'user_dept', 'assigned_department'];
        $selection = $assignment['department'] ?? '';
        $sectionSelection = $assignment['section'] ?? '';
        if ($fromLedger) {
            $selection = '';
            foreach ($departmentFields as $key) {
                if (!bulk_employee_is_blank($values[$key] ?? null)) {
                    $selection = $values[$key];
                    break;
                }
            }
            if ($selection === '') return [['Department is missing from this ledger row.'], []];
            $sectionSelection = $values['existing_section'] ?? '';
        }
        $department = is_string($selection) ? $directory->department($selection) : null;
        if ($department === null) {
            return [[$fromLedger ? "Department \"$selection\" was not found in Manage Employees for the selected office."
                : 'Select a department from the selected office.'], []];
        }
        if (($assignment['override'] ?? false) !== true || $fromLedger) {
            foreach ($departmentFields as $key) {
                $ledgerDepartment = $values[$key] ?? '';
                if (!bulk_employee_is_blank($ledgerDepartment) && $directory->department($ledgerDepartment) !== $department) {
                    return [['The ledger department does not match the selected department.'], []];
                }
            }
        }
        if (!is_string($sectionSelection)) return [['Select a valid section.'], []];
        if (!bulk_employee_is_blank($sectionSelection)) {
            $section = $directory->section($department, $sectionSelection);
            if ($section === null) {
                return [["Section \"$sectionSelection\" was not found under \"$department\" in the selected office."], []];
            }
        }
        $fills += [
            'existing_user' => $department, 'existing_user_name' => $department,
            'existing_user_id' => '', 'user_id' => '', 'existing_user_designation' => '', 'user_designation' => '',
            'existing_dept' => $department, 'user_dept' => $department, 'existing_section' => $section,
            'existing_user_email' => '', 'existing_user_joining_date' => '',
        ];
    }
    return [[], $fills + [
        'existing_company' => $company, 'allocation_scope' => $scope,
        'allocation_department' => $department, 'allocation_section' => $section, 'allocation_room' => '',
        'assigned_department' => $department,
    ]];
}
