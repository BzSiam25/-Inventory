<?php
// Retired endpoints accept no reads or writes; inventory records remain intact.
if(session_status()===PHP_SESSION_NONE)session_start();
if(empty($_SESSION['logged_in'])){header('Location: login.php',true,303);exit;}
require_once __DIR__.'/config.php';
$company=is_super_admin()?trim((string)($_GET['company']??$_POST['company']??'HO')):get_user_company();
$companies=get_factory_names();
if(!isset($companies[$company])||!check_company_access($company)){http_response_code(403);exit('Company access denied.');}
header('Cache-Control: no-store');
header('Location: view_details.php?company='.urlencode($company),true,303);exit;
