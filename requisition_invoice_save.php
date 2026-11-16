<?php
if(session_status()===PHP_SESSION_NONE)session_start();
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(empty($_SESSION['logged_in'])){http_response_code(401);echo json_encode(['success'=>false,'message'=>'Please sign in again.']);exit;}
require_once __DIR__.'/requisition_receiving_helper.php';
require_once __DIR__.'/requisition_documents_helper.php';
require_once __DIR__.'/requisition_invoice_helper.php';
$uploaded=[];
try{
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new RuntimeException('Use the invoice form.');
    if(empty($_SESSION['requisition_invoice_csrf'])||!hash_equals($_SESSION['requisition_invoice_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Session expired. Reopen Receive.');
    $req=trim($_POST['requisition_id']??'');requisition_invoice_access($pdo,$req,true);
    ensure_requisition_invoice_schema($pdo);
    if (($_POST['mode'] ?? '') === 'delete') {
        delete_requisition_invoice($pdo, $req, (int) ($_POST['invoice_id'] ?? 0));
        echo json_encode(['success'=>true,'invoices'=>get_requisition_invoices($pdo,$req)],JSON_HEX_TAG|JSON_HEX_AMP);exit;
    }
    if (($_POST['mode'] ?? '') === 'add_products') {
        $coverage=$_POST['coverage']??[];$expected=$_POST['expected']??[];
        if(!is_array($coverage)||!is_array($expected))throw new InvalidArgumentException('Select invoice products.');
        add_requisition_invoice_products($pdo,$req,(int)($_POST['invoice_id']??0),$coverage,$expected);
        echo json_encode(['success'=>true,'invoice_id'=>(int)$_POST['invoice_id'],'invoices'=>get_requisition_invoices($pdo,$req)],JSON_HEX_TAG|JSON_HEX_AMP);exit;
    }
    if (($_POST['mode'] ?? '') === 'reuse_remaining') {
        extend_requisition_invoice_coverage($pdo,$req,(int)($_POST['invoice_id']??0),(int)($_POST['item_id']??0),(int)($_POST['additional_qty']??0),(int)($_POST['expected_quantity']??-1));
        echo json_encode(['success'=>true,'invoices'=>get_requisition_invoices($pdo,$req)],JSON_HEX_TAG|JSON_HEX_AMP);exit;
    }

    $coverage=$_POST['coverage']??[];if(!is_array($coverage))throw new InvalidArgumentException('Select invoice products.');
    $uploaded=store_requisition_receipt_documents($_FILES['documents']??[],[],[],[]);
    $documents=$uploaded;
    $existing=trim($_POST['existing_document']??'');
    if($existing!==''){
        $data=get_product_requisition_receiving_data($pdo,$req);$found=null;
        foreach($data['existing_documents']??[] as $doc)if($doc['file_path']===$existing)$found=$doc;
        if(!$found)throw new InvalidArgumentException('Choose an existing document from this requisition.');
        $path=__DIR__.'/'.$found['file_path'];
        if(!is_file($path))throw new InvalidArgumentException('Existing document is missing. Upload the invoice.');
        $documents[]=['payment_slip_path'=>$found['file_path'],'payment_slip_original_name'=>$found['file_name'],'payment_slip_ext'=>strtolower(pathinfo($path,PATHINFO_EXTENSION)),'payment_slip_mime'=>(new finfo(FILEINFO_MIME_TYPE))->file($path),'payment_slip_size'=>filesize($path)];
    }
    $id=create_requisition_invoice($pdo,$req,trim($_POST['vendor']??''),trim($_POST['invoice_no']??''),trim($_POST['invoice_date']??''),$coverage,$documents,($_POST['reallocate_unreceived']??'')==='1');
    echo json_encode(['success'=>true,'invoice_id'=>$id,'invoices'=>get_requisition_invoices($pdo,$req)],JSON_HEX_TAG|JSON_HEX_AMP);
}catch(Throwable $e){
    foreach($uploaded as $doc){$q=$pdo->prepare("SELECT COUNT(*) FROM requisition_invoices WHERE JSON_CONTAINS(documents, JSON_OBJECT('payment_slip_path', ?))=1");$q->execute([$doc['payment_slip_path']]);if(!$q->fetchColumn())@unlink(__DIR__.'/'.$doc['payment_slip_path']);}
    http_response_code(422);echo json_encode(['success'=>false,'message'=>$e instanceof PDOException?'Invoice could not be saved. Check whether this vendor and invoice number already exist.':$e->getMessage()]);
}
