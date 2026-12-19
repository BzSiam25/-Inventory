<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}
require 'config.php';

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']) || (function_exists('is_super_admin') && is_super_admin()) || (function_exists('is_company_admin') && is_company_admin());
$user_branch = function_exists('get_user_company') ? get_user_company() : (isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO');

$documentToken=(string)($_GET['id']??'');
if(isset($_GET['path'])){
    require_once __DIR__.'/company_document_access.php';
    $doc=inventory_find_company_document($pdo,(string)$_GET['path']);
}elseif(preg_match('/^clearance-([1-9][0-9]*)$/',$documentToken,$match)){
    $stmt=$pdo->prepare("SELECT id,file_path,original_file_name,stored_file_name,file_extension,mime_type,company_code FROM it_clearance_documents WHERE id=? AND status='active' LIMIT 1");
    $stmt->execute([(int)$match[1]]);
    $doc=$stmt->fetch(PDO::FETCH_ASSOC);
}elseif(preg_match('/^asset-([1-9][0-9]*)-([0-9]+)$/',$documentToken,$match)){
    $stmt=$pdo->prepare('SELECT company_code,custom_fields FROM assets WHERE id=? AND delete_flag=0');$stmt->execute([(int)$match[1]]);$asset=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$asset||!check_company_access($asset['company_code'])){http_response_code(403);exit('Document access denied.');}
    $custom=json_decode($asset['custom_fields']??'{}',true)?:[];$saved=$custom['purchase_documents'][(int)$match[2]]??null;
    $doc=$saved?['file_path'=>$saved['payment_slip_path']??'','original_file_name'=>$saved['payment_slip_original_name']??'Invoice','file_extension'=>$saved['payment_slip_ext']??'','mime_type'=>$saved['payment_slip_mime']??'','company_code'=>$asset['company_code']]:null;
}else{
    $doc_id=(int)$documentToken;if($doc_id<=0){http_response_code(400);exit('Invalid document ID.');}
    $stmt=$pdo->prepare("SELECT d.*,s.company_code FROM stock_in_documents d LEFT JOIN stock_in s ON d.stock_in_id=s.id WHERE d.id=? AND d.status='active'");$stmt->execute([$doc_id]);$doc=$stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$doc) {
    http_response_code(404);
    die("Document not found or access denied.");
}

// RBAC check
if (!check_company_access($doc['company_code'] ?? '')) {
    http_response_code(403);
    die("Access denied. You do not have permission to access this document.");
}

// Standardize file path
$rel_path = ltrim(str_replace('\\', '/', $doc['file_path'] ?? ''), '/');
if (empty($rel_path)) {
    http_response_code(404);
    die("File path is missing from database record.");
}

$filepath = __DIR__ . '/' . $rel_path;

if (!file_exists($filepath)) {
    http_response_code(404);
    die("File not found on disk. The file may have been moved or removed.");
}

$real_filepath = realpath($filepath);
$base_dir = realpath(__DIR__ . '/uploads');

// Prevent directory traversal
$norm_filepath = str_replace('\\', '/', strtolower($real_filepath));
$norm_base_dir = str_replace('\\', '/', strtolower($base_dir));

if ($real_filepath === false || $base_dir === false || strpos($norm_filepath, $norm_base_dir) !== 0) {
    http_response_code(403);
    die("Access denied: Invalid file path.");
}

// Resolve filename & extension
$display_name = !empty($doc['original_file_name']) ? basename($doc['original_file_name']) : (!empty($doc['stored_file_name']) ? basename($doc['stored_file_name']) : basename($real_filepath));
$ext = !empty($doc['file_extension']) ? strtolower(ltrim($doc['file_extension'], '.')) : strtolower(pathinfo($real_filepath, PATHINFO_EXTENSION));

if (pathinfo($display_name, PATHINFO_EXTENSION) === '' && !empty($ext)) {
    $display_name .= '.' . $ext;
}
$safe_filename = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $display_name);

// Determine MIME type
$mime_type = !empty($doc['mime_type']) ? $doc['mime_type'] : '';
if (empty($mime_type) || $mime_type === 'application/octet-stream') {
    if (function_exists('mime_content_type')) {
        $detected_mime = @mime_content_type($real_filepath);
        if ($detected_mime) {
            $mime_type = $detected_mime;
        }
    }
}
if (empty($mime_type)) {
    $mime_map = [
        'pdf'  => 'application/pdf',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'txt'  => 'text/plain',
        'csv'  => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'doc'  => 'application/msword',
        'xls'  => 'application/vnd.ms-excel',
        'zip'  => 'application/zip',
    ];
    $mime_type = $mime_map[$ext] ?? 'application/octet-stream';
}

// Clean any buffer
while (ob_get_level() > 0) {
    ob_end_clean();
}

// Serve file
header('Content-Description: File Transfer');
header('Content-Type: ' . $mime_type);
$is_download = (isset($_GET['download']) && $_GET['download'] == 1);
$disposition = $is_download ? 'attachment' : 'inline';
header('Content-Disposition: ' . $disposition . '; filename="' . $safe_filename . '"; filename*=UTF-8\'\'' . rawurlencode($display_name));
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . filesize($real_filepath));

readfile($real_filepath);
exit;
