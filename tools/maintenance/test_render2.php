<?php
session_start();
$_SESSION['emp_id'] = 1;
$_GET['company'] = 'HO';
$_GET['action'] = 'view';
$_GET['category'] = 'server';
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
include('item.php');
$html = ob_get_clean();
preg_match('/<iframe[^>]+src="([^"]+)"/', $html, $matches);
echo "IFRAME SRC: " . ($matches[1] ?? 'NOT FOUND') . "\n";
