<?php
require 'config.php';

$sql1 = "CREATE TABLE IF NOT EXISTS `product_requisition` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, `requisition_id` varchar(50) NOT NULL, `req_date` date, `emp_join_date` date, `emp_status` varchar(50), `designation` varchar(100), `dept` varchar(100), `emp_id` varchar(50), `required_type` varchar(50) DEFAULT 'IT Product', `serial_no` varchar(50), `item_name` varchar(150), `specification` text, `quantity` int(11) DEFAULT 1, `required_for` varchar(150), `purpose_reason` text, `product_status` varchar(50), `company_name` varchar(100), `created_at` timestamp DEFAULT CURRENT_TIMESTAMP)";
$sql2 = "CREATE TABLE IF NOT EXISTS `email_requisition` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, `requisition_id` varchar(50) NOT NULL, `req_date` date, `emp_join_date` date, `emp_status` varchar(50), `designation` varchar(100), `dept` varchar(100), `emp_id` varchar(50), `required_type` varchar(50) DEFAULT 'Email', `serial_no` varchar(50), `user_name` varchar(100), `user_id` varchar(50), `email_id` varchar(100), `company_name` varchar(100), `created_at` timestamp DEFAULT CURRENT_TIMESTAMP)";

try {
    $pdo->query($sql1);
    $pdo->query($sql2);
    echo "Tables created successfully! You can delete this file now.";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
