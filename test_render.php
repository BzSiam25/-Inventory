<?php
session_start();
$_SESSION['emp_id'] = 1; // mock login
$_GET['company'] = 'HO';
$_GET['action'] = 'view';
$_GET['category'] = 'server';
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
include('server.php');
$html = ob_get_clean();
echo $html;
