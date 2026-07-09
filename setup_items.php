<?php
require 'config.php';
$sql = "CREATE TABLE IF NOT EXISTS `requisition_items` (
`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
`requisition_id` varchar(50) NOT NULL,
`item_name` varchar(150),
`specification` text,
`quantity` int(11) DEFAULT 1,
`company_name` varchar(100),
`required_for` varchar(150),
`purpose_reason` text,
`product_status` varchar(50)
)";
if($pdo->query($sql)) {
$pdo->query("INSERT INTO requisition_items (requisition_id, item_name, specification, quantity, company_name, required_for, purpose_reason, product_status) SELECT requisition_id, item_name, specification, quantity, company_name, required_for, purpose_reason, product_status FROM product_requisition WHERE requisition_id NOT IN (SELECT requisition_id FROM requisition_items)");
echo "Items table created and old data migrated! You can delete this file.";
} else { 
    $errorInfo = $pdo->errorInfo();
    echo "Error: " . $errorInfo[2]; 
}
