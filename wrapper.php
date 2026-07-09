<?php
session_start();
$_SESSION['logged_in'] = true;
include 'product_requisition.php';
