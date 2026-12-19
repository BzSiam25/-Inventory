<?php
if(session_status()===PHP_SESSION_NONE)session_start();
if(empty($_SESSION['logged_in'])){require_once __DIR__ . '/login_required.php'; inventory_login_required();}
require __DIR__.'/config.php';
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit('Old Stock In contains office-to-office transfers only. Use Internal Device Transfer for employee returns.');}
$params=[];if(isset($_GET['company']))$params['company']=(string)$_GET['company'];
header('Location: old_stock_in.php'.($params?'?'.http_build_query($params):''),true,302);exit;
