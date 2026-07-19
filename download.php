<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

$doc_id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT d.*, s.company_code 
    FROM stock_in_documents d 
    JOIN stock_in s ON d.stock_in_id = s.id 
    WHERE d.id = ? AND d.status = 'active'
");
$stmt->execute([$doc_id]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$doc) {
    die("Document not found or access denied.");
}

// RBAC check
if (!$is_admin && $doc['company_code'] !== $user_branch) {
    die("Access denied. You do not have permission to access this document.");
}

$filepath = __DIR__ . '/' . $doc['file_path'];

// Prevent directory traversal
$filepath = realpath($filepath);
$base_dir = realpath(__DIR__ . '/uploads/stock_documents');
if ($filepath === false || strpos($filepath, $base_dir) !== 0) {
    die("Access denied: Invalid file path.");
}

if (!file_exists($filepath)) {
    die("File does not exist on disk.");
}

// Serve file securely
header('Content-Description: File Transfer');
header('Content-Type: ' . $doc['mime_type']);
if (isset($_GET['download']) && $_GET['download'] == 1) {
    header('Content-Disposition: attachment; filename="' . basename($doc['original_file_name']) . '"');
} else {
    header('Content-Disposition: inline; filename="' . basename($doc['original_file_name']) . '"');
}
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);
exit;
