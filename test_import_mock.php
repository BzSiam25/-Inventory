<?php
class MockPDO {
    public function prepare($sql) {
        return new MockPDOStatement($sql);
    }
    public function lastInsertId() { return 1; }
    public function beginTransaction() {}
    public function commit() {}
    public function rollBack() {}
}
class MockPDOStatement {
    public $sql;
    public function __construct($sql) { $this->sql = $sql; }
    public function execute($params = []) {
        if (strpos($this->sql, 'SHOW COLUMNS') !== false) {
            // return dummy columns for laptop
            return true;
        }
        if (strpos($this->sql, 'INSERT INTO') !== false) {
            echo "EXECUTING SQL: " . $this->sql . "\n";
            echo "WITH PARAMS: " . print_r($params, true) . "\n";
        }
        return true;
    }
    public function fetchAll($mode = null) {
        return [
            ['Field' => 'company_code', 'Null' => 'NO'],
            ['Field' => 'unique_code', 'Null' => 'NO'],
            ['Field' => 'serial_no', 'Null' => 'NO'],
            ['Field' => 'purbani_serial_number', 'Null' => 'NO'],
            ['Field' => 'item_name', 'Null' => 'YES'],
            ['Field' => 'serial_number', 'Null' => 'NO'],
            ['Field' => 'emp_id', 'Null' => 'NO'],
            ['Field' => 'delete_flag', 'Null' => 'NO'],
            ['Field' => 'transfer_flag', 'Null' => 'NO'],
            ['Field' => 'scrap_flag', 'Null' => 'NO'],
            ['Field' => 'location', 'Null' => 'YES'],
            ['Field' => 'date_and_time', 'Null' => 'YES']
        ];
    }
    public function fetchColumn() { return 1000; }
}
$pdo = new MockPDO();
$_SESSION['emp_id'] = 1;
$data = ['category' => 'laptop', 'company' => 'HO', 'rows' => [['company_code' => 'HO', 'serial_number' => 'ABC']]];
