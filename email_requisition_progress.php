<?php
if(session_status()===PHP_SESSION_NONE)session_start();
if(empty($_SESSION['logged_in'])){require_once __DIR__ . '/login_required.php'; inventory_login_required();}
require_once __DIR__.'/config.php';require_once __DIR__.'/email_progress_helper.php';
header('Cache-Control: no-store');$req=trim($_GET['req_id']??'');ensure_email_progress_schema($pdo);
if($_SERVER['REQUEST_METHOD']==='POST'){http_response_code(405);header('Allow: GET');exit('This page displays progress only. Update email records in Email Info.');}
try{$snapshot=get_email_progress_snapshot($pdo,$req);}catch(Throwable $e){http_response_code(403);exit('Email requisition unavailable or company access denied.');}
$snapshot['can_edit']=false;
$snapshot['accounts']=[];
$snapshot['owners']=[];
if(($_GET['action']??'')==='live'){header('Content-Type: application/json');echo json_encode($snapshot,JSON_HEX_TAG|JSON_HEX_AMP);exit;}
function ep_h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email Request Progress</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"><link rel="stylesheet" href="css/email_progress.css?v=20261101-3"></head><body><div class="container-fluid p-0"><div class="row g-0"><?php include 'sidebar.php';?><main class="col-md-9 col-lg-10 email-progress-page"><header class="ep-header ep-progress-header">
<div class="ep-heading-group"><span class="ep-heading-icon" aria-hidden="true"><i class="fas fa-envelope-circle-check"></i></span><div><h1>Email Request Progress</h1><div class="ep-request-meta"><span class="ep-request-number"><?=ep_h($req)?></span><span><?=ep_h(get_factory_names()[$snapshot['company']]??$snapshot['company'])?></span></div></div></div>
<div class="ep-header-tools"><a class="btn btn-sm ep-print-link" href="requisition_history.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Requisition History</a><span class="ep-view-label"><i class="fas fa-eye" aria-hidden="true"></i> Progress overview</span><a class="btn btn-sm ep-print-link" href="print_email_req.php?req_id=<?=urlencode($req)?>"><i class="fas fa-print" aria-hidden="true"></i> Print Request</a></div></header>
<div class="ep-summary"><div><small>REQUEST STATUS</small><strong id="epOverall"></strong></div><div><small>EMAIL REQUESTS</small><strong id="epTotal"></strong></div><div><small>ACCOUNTS CREATED</small><strong id="epCreated"></strong></div><div><small title="Email account access has been given to the beneficiary">HANDED OVER</small><strong id="epCompleted"></strong></div></div>
<p class="ep-help">Track account creation and handover here. Actual accounts are linked from Email Info; this page does not create mailboxes or send emails.</p>
<div class="ep-toolbar"><h2>Requested Accounts</h2><span id="epLive" role="status">Live updates every 10 seconds</span><button type="button" id="epRefresh" class="btn btn-sm btn-outline-secondary">Refresh</button></div><div class="ep-ledger"><table class="ep-request-table"><thead><tr><th>Requested Email</th><th>Beneficiary</th><th>Progress</th><th>Created Account</th></tr></thead><tbody id="epRows"></tbody></table></div>
<h2 class="mt-4">Update History</h2><div class="ep-ledger"><table><thead><tr><th>When / Who</th><th>Requested Email</th><th>Change</th><th>Note</th></tr></thead><tbody id="epHistory"></tbody></table></div><p class="ep-help mt-2">Latest 100 recorded updates. Unique company, email and beneficiary matches from Email Info are marked Created automatically. Manage pending email requests in Email Info. Handover is recorded separately.</p></main></div></div>
<script>window.emailProgressConfig=<?=json_encode($snapshot,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script><script src="js/email_progress.js?v=20261101-3"></script></body></html>
