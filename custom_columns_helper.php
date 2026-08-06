<?php
// custom_columns_helper.php
// Dynamic custom column support for asset category tables.
// Used by laptop.php, desktop_pc.php (and later all category pages).

if (!function_exists('get_custom_columns')) {

    /**
     * Return custom columns (from meta) for a given asset table.
     * @return array list of ['id','table_name','column_name','label','data_type']
     */
    function get_custom_columns($pdo, $table_name) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM custom_columns WHERE table_name = :t ORDER BY id ASC");
            $stmt->execute([':t' => $table_name]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Add a new custom column to an asset table + meta.
     * Returns [success(bool), message(string)].
     */
    function add_custom_column($pdo, $table_name, $label, $data_type) {
        $label = trim($label);
        if ($label === '') {
            return [false, 'Column label cannot be empty.'];
        }
        if (!in_array($data_type, ['text', 'number', 'date'], true)) {
            $data_type = 'text';
        }

        // Generate a DB column name from the label (e.g. "Home Address" -> home_address)
        $base = strtolower(trim($label));
        $base = preg_replace('/[^a-z0-9_]+/', '_', $base);
        $base = trim($base, '_');
        if ($base === '' || preg_match('/^[0-9]/', $base)) {
            $base = 'custom_' . $base;
        }

        // Ensure uniqueness against meta + real table columns
        $existing = [];
        $stmt = $pdo->prepare("SELECT column_name FROM custom_columns WHERE table_name = :t");
        $stmt->execute([':t' => $table_name]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $existing[$c] = true;
        }
        $real = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `$table_name`")->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $real[$c] = true;
        }
        $col = $base;
        $i = 2;
        while (isset($existing[$col]) || isset($real[$col])) {
            $col = $base . '_' . $i;
            $i++;
        }

        $sql_type = 'VARCHAR(255) DEFAULT NULL';
        if ($data_type === 'number') $sql_type = 'INT(11) DEFAULT NULL';
        if ($data_type === 'date') $sql_type = 'DATE DEFAULT NULL';

        try {
            // Some asset tables have DATE columns defaulting to '0000-00-00', which
            // strict SQL mode rejects during ALTER TABLE ADD COLUMN. Relax the mode
            // for this session so the new column can be added without error.
            $prev_mode = null;
            try { $prev_mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(); } catch (Exception $e2) {}
            try { $pdo->exec("SET SESSION sql_mode = ''"); } catch (Exception $e2) {}
            $pdo->exec("ALTER TABLE `$table_name` ADD COLUMN `$col` $sql_type");
            if ($prev_mode !== null) {
                try { $pdo->exec("SET SESSION sql_mode = " . $pdo->quote($prev_mode)); } catch (Exception $e2) {}
            }
        } catch (Exception $e) {
            return [false, 'DB error adding column: ' . $e->getMessage()];
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO custom_columns (table_name, column_name, label, data_type) VALUES (:t, :c, :l, :d)");
            $stmt->execute([':t' => $table_name, ':c' => $col, ':l' => $label, ':d' => $data_type]);
        } catch (Exception $e) {
            // rollback the ALTER
            try { $pdo->exec("ALTER TABLE `$table_name` DROP COLUMN `$col`"); } catch (Exception $e2) {}
            return [false, 'Meta insert failed: ' . $e->getMessage()];
        }

        return [true, "Column '{$label}' added successfully."];
    }

    /**
     * Drop a custom column from an asset table + meta.
     * Only allows dropping columns tracked in meta (never system columns).
     */
    function drop_custom_column($pdo, $table_name, $column_name) {
        $stmt = $pdo->prepare("SELECT id FROM custom_columns WHERE table_name = :t AND column_name = :c");
        $stmt->execute([':t' => $table_name, ':c' => $column_name]);
        if (!$stmt->fetchColumn()) {
            return [false, "Column '{$column_name}' is not a custom column for this table."];
        }
        try {
            // Some asset tables have DATE columns defaulting to '0000-00-00', which
            // strict SQL mode rejects during ALTER TABLE DROP COLUMN. Relax the mode
            // for this session so the column can be dropped without error.
            $prev_mode = null;
            try { $prev_mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(); } catch (Exception $e2) {}
            try { $pdo->exec("SET SESSION sql_mode = ''"); } catch (Exception $e2) {}
            $pdo->exec("ALTER TABLE `$table_name` DROP COLUMN `$column_name`");
            if ($prev_mode !== null) {
                try { $pdo->exec("SET SESSION sql_mode = " . $pdo->quote($prev_mode)); } catch (Exception $e2) {}
            }
        } catch (Exception $e) {
            return [false, 'DB error dropping column: ' . $e->getMessage()];
        }
        try {
            $stmt = $pdo->prepare("DELETE FROM custom_columns WHERE table_name = :t AND column_name = :c");
            $stmt->execute([':t' => $table_name, ':c' => $column_name]);
        } catch (Exception $e) {
            return [false, 'Meta delete failed: ' . $e->getMessage()];
        }
        return [true, "Column '{$column_name}' deleted successfully."];
    }

    /**
     * Collect custom column values from $_POST (keyed by column_name).
     */
    function collect_custom_post($pdo, $table_name) {
        $out = [];
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            if (isset($_POST[$col])) {
                $out[$col] = trim($_POST[$col]);
            } else {
                $out[$col] = '';
            }
        }
        return $out;
    }

    /**
     * Render custom column inputs for the ENTRY form (returns HTML string).
     */
    function render_custom_entry_fields($pdo, $table_name) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            $label = htmlspecialchars($cc['label']);
            $type = $cc['data_type'];
            $input = '';
            if ($type === 'date') {
                $input = '<input type="date" class="form-control" id="' . $col . '" name="' . $col . '">';
            } elseif ($type === 'number') {
                $input = '<input type="number" class="form-control" id="' . $col . '" name="' . $col . '">';
            } else {
                $input = '<input type="text" class="form-control" id="' . $col . '" name="' . $col . '">';
            }
            $html .= '<div class="col-md-4 custom-field-item" data-custom="' . $col . '">'
                   . '<div class="form-group">'
                   . '<input type="text" class="form-control form-control-lg text-uppercase" value="' . $label . '" disabled>'
                   . $input
                   . '</div></div>';
        }
        return $html;
    }

    /**
     * Render a <th> header cell for each custom column (edit table).
     */
    function render_custom_edit_th($pdo, $table_name) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $label = htmlspecialchars($cc['label']);
            $html .= '<th>' . $label . '</th>';
        }
        return $html;
    }

    /**
     * Render a <th> header cell for each custom column (view table).
     */
    function render_custom_view_th($pdo, $table_name) {
        return render_custom_edit_th($pdo, $table_name);
    }

    /**
     * Render custom column <td> inputs for a row in the EDIT table.
     */
    function render_custom_edit_td($pdo, $table_name, $row) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            $val = isset($row[$col]) ? $row[$col] : '';
            $type = $cc['data_type'];
            $input = '';
            if ($type === 'date') {
                $input = '<input type="date" name="' . $col . '" value="' . htmlspecialchars($val) . '" class="form-control form-control-sm">';
            } elseif ($type === 'number') {
                $input = '<input type="number" name="' . $col . '" value="' . htmlspecialchars($val) . '" class="form-control form-control-sm">';
            } else {
                $input = '<input type="text" name="' . $col . '" value="' . htmlspecialchars($val) . '" class="form-control form-control-sm">';
            }
            $html .= '<td>' . $input . '</td>';
        }
        return $html;
    }

    /**
     * Render custom column <td> display for a row in the VIEW table.
     */
    function render_custom_view_td($pdo, $table_name, $row) {
        $html = '';
        foreach (get_custom_columns($pdo, $table_name) as $cc) {
            $col = $cc['column_name'];
            $val = isset($row[$col]) ? $row[$col] : '';
            $html .= '<td>' . htmlspecialchars($val) . '</td>';
        }
        return $html;
    }
}
