<?php
require 'config.php';

// Table for Product Master List
$sql1 = "CREATE TABLE IF NOT EXISTS `products` (
`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
`product_name` varchar(150) NOT NULL,
`category` varchar(100),
`current_stock` int(11) DEFAULT 0,
`created_at` timestamp DEFAULT CURRENT_TIMESTAMP
)";

// Table for Stock In (Additions)
$sql2 = "CREATE TABLE IF NOT EXISTS `stock_in` (
`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
`product_id` int(11) NOT NULL,
`quantity` int(11) NOT NULL,
`in_date` date NOT NULL,
`supplier` varchar(150),
`invoice_no` varchar(100),
`remarks` text,
`created_at` timestamp DEFAULT CURRENT_TIMESTAMP
)";

// Table for Stock Out (Deductions/Issues)
$sql3 = "CREATE TABLE IF NOT EXISTS `stock_out` (
`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
`product_id` int(11) NOT NULL,
`quantity` int(11) NOT NULL,
`out_date` date NOT NULL,
`emp_id` varchar(100) NOT NULL,
`requisition_id` varchar(100),
`remarks` text,
`created_at` timestamp DEFAULT CURRENT_TIMESTAMP
)";

try {
    $pdo->exec($sql1);
    $pdo->exec($sql2);
    $pdo->exec($sql3);
    echo "<h2>Product Tracking Tables Created Successfully!</h2><p>You can now close this tab.</p>";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
