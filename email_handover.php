<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function handover_response(int $status, array $body): void {
    http_response_code($status);echo json_encode($body,JSON_HEX_TAG|JSON_HEX_AMP);exit;
}
if (($_SERVER['REQUEST_METHOD']??'') !== 'POST') handover_response(405,['success'=>false,'message'=>'Use the handover form.']);
$employee=(string)($_SESSION['emp_id']??'');
$unlocked='auth_unlocked_email_info_'.$employee;
$verified=(int)($_SESSION['auth_unlocked_time_email_info_'.$employee]??0);
if (empty($_SESSION['logged_in'])||empty($_SESSION[$unlocked])||$verified<=0||time()-$verified>=600) {
    handover_response(401,['success'=>false,'message'=>'Email Info access has expired. Unlock Email Info again before confirming handover.']);
}
if (empty($_SESSION['email_request_save_csrf'])||!hash_equals($_SESSION['email_request_save_csrf'],(string)($_POST['request_csrf']??''))) handover_response(403,['success'=>false,'message'=>'Session changed. Unlock Email Info again.']);
require __DIR__.'/config.php';
require_once __DIR__.'/email_directory_sync.php';
try {
    record_email_directory_handover($pdo,(int)($_POST['handover_account_id']??0),(int)($_POST['handover_item_id']??0),trim($_POST['handover_date']??''),trim($_POST['handover_note']??''));
    handover_response(200,['success'=>true,'date'=>trim($_POST['handover_date']),'message'=>'Email access marked Handed Over.']);
} catch(Throwable $e) {
    handover_response(422,['success'=>false,'message'=>$e->getMessage()]);
}
