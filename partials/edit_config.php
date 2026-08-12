<?php
// partials/edit_table.php supporting config.
// Each category config file returns:
//   ['page' => 'switch.php', 'hw' => false, 'cols' => [
//       ['label' => '...', 'key' => '...', 'type' => 'ro'|'text'|'date'|'number'|'textarea'],
//   ]]
// Identity columns (company_code, unique_code, serial_no, purbani_serial_number,
// prd_serial_number) are marked 'ro' so they render read-only in the table and
// are carried as hidden inputs in the edit modal (posted unchanged).