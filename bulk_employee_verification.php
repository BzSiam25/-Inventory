<?php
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
    private array $offices;

    public function __construct(PDO $pdo, string $company)
    {
        $stmt = $pdo->query('SELECT emp_id, name, designation, department, section, company FROM employee_info');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $employee) {
            $id = trim((string) $employee['emp_id']);
            $this->byId[$id] = $employee;
            $name = bulk_employee_normalize($employee['name'] ?? '');
            if ($name !== '') {
                $this->byName[$name][] = $employee;
            }
        }
        $this->offices = [bulk_employee_normalize($company)];
        if (function_exists('get_factory_names')) {
            $names = get_factory_names();
            if (isset($names[$company])) {
                $this->offices[] = bulk_employee_normalize($names[$company]);
            }
        }
    }

    public function find(string $id): ?array
    {
        return $this->byId[$id] ?? null;
    }

    public function named(string $name): array
    {
        $matches = $this->byName[bulk_employee_normalize($name)] ?? [];
        if (count($matches) > 1) {
            $local = array_values(array_filter($matches, fn(array $employee): bool =>
                in_array(bulk_employee_normalize($employee['company'] ?? ''), $this->offices, true)));
            if (count($local) === 1) {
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
function bulk_verify_employee_row(BulkEmployeeDirectory $directory, array $values, array $columns): array
{
    $errors = [];
    $fills = [];
    $fieldLabels = ['name' => 'Name', 'designation' => 'Designation', 'department' => 'Department', 'section' => 'Section'];
    foreach (bulk_employee_blocks() as $block) {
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
            if (!$employee) {
                $errors[] = "$label ID \"$id\" was not found in Manage Employees.";
                continue;
            }
        } elseif (isset($given['name'])) {
            $matches = $directory->named($given['name']['value']);
            if (count($matches) === 0) {
                $errors[] = "$label \"{$given['name']['value']}\" was not found in Manage Employees. Check the spelling or add the Employee ID.";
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
