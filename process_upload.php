<?php
session_start();
require 'config.php';
require 'vendor/autoload.php'; // For PHPSpreadsheet

use PhpOffice\PhpSpreadsheet\IOFactory;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item = $_POST['item'] ?? '';
    $tableName = $item;

    if (isset($_FILES['excelFile']) && $_FILES['excelFile']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['excelFile']['tmp_name'];
        $fileExtension = pathinfo($_FILES['excelFile']['name'], PATHINFO_EXTENSION);

        if (!in_array($fileExtension, ['xls', 'xlsx'])) {
            $_SESSION['message'] = "Invalid file type. Only Excel files are allowed.";
            $_SESSION['alert_type'] = "danger";
            header("Location: dashboard.php");
            exit;
        }

        $emp_id = $_SESSION['emp_id'] ?? null;

        try {
            $spreadsheet = IOFactory::load($fileTmpPath);
            $sheet = $spreadsheet->getActiveSheet();
            $excelData = $sheet->toArray(null, true, true, true);

            if (empty($excelData)) {
                $_SESSION['message'] = "The Excel file is empty.";
                $_SESSION['alert_type'] = "warning";
                header("Location: dashboard.php");
                exit;
            }

            $excelHeadersRaw = array_map('trim', $excelData[1]);
            $excelHeaders = array_map(function($h) {
                return str_replace([' ', '-'], '_', strtolower($h));
            }, $excelHeadersRaw);

            $query = $pdo->query("DESCRIBE `$tableName`");
            $dbColumns = $query->fetchAll(PDO::FETCH_COLUMN);
            $dbColumnsLower = array_map('strtolower', $dbColumns);

            $matchingColumns = array_intersect($dbColumnsLower, $excelHeaders);

            // Add emp_id if it exists in DB but not in Excel
            $shouldAddEmpId = in_array('emp_id', $dbColumnsLower) && !in_array('emp_id', $excelHeaders);
            if ($shouldAddEmpId) {
                $matchingColumns[] = 'emp_id'; // Add emp_id to insert columns
            }

            if (empty($matchingColumns)) {
                $_SESSION['message'] = "No matching columns found between the Excel file and the table.";
                $_SESSION['alert_type'] = "danger";
                header("Location: dashboard.php");
                exit;
            }

            $insertColumns = implode(", ", $matchingColumns);
            $placeholders = implode(", ", array_map(fn($col) => ":$col", $matchingColumns));
            $insertQuery = $pdo->prepare("INSERT INTO `$tableName` ($insertColumns) VALUES ($placeholders)");

            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->beginTransaction();

            $rowCount = 0;

            foreach (array_slice($excelData, 1) as $row) {
                $data = [];
                foreach ($matchingColumns as $col) {
                    if ($col === 'emp_id' && $shouldAddEmpId) {
                        $data[":emp_id"] = $emp_id;
                    } else {
                        $colIndex = array_search($col, $excelHeaders);
                        $data[":$col"] = $colIndex !== false ? $row[$colIndex] : null;
                    }
                }
                $insertQuery->execute($data);
                $rowCount++;
            }

            $pdo->commit();
            $_SESSION['message'] = "$rowCount rows successfully inserted into $tableName.";
            $_SESSION['alert_type'] = "success";
            header("Location: dashboard.php");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['message'] = "Error occurred. Changes rolled back: " . $e->getMessage();
            $_SESSION['alert_type'] = "danger";
            header("Location: dashboard.php");
            exit;
        }
    } else {
        $_SESSION['message'] = "No file uploaded or an error occurred during upload.";
        $_SESSION['alert_type'] = "danger";
        header("Location: dashboard.php");
        exit;
    }
} else {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['alert_type'] = "danger";
    header("Location: dashboard.php");
    exit;
}
