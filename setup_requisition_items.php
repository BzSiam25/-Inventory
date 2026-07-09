<?php
// setup_requisition_items.php
require 'config.php';

try {
    // Check if requisition_id in product_requisition is a Primary or Unique key first
    // If we want to add a foreign key, it must reference a key. We'll just create a normal index to be safe.
    $sql = "
    CREATE TABLE IF NOT EXISTS `requisition_items` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `requisition_id` varchar(150) NOT NULL,
      `item_name` varchar(255) DEFAULT NULL,
      `specification` text DEFAULT NULL,
      `quantity` varchar(50) DEFAULT NULL,
      `required_for` varchar(255) DEFAULT NULL,
      `purpose_reason` text DEFAULT NULL,
      `product_status` varchar(100) DEFAULT NULL,
      `company_name` varchar(255) DEFAULT NULL,
      `serial_no` varchar(150) DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_req_id` (`requisition_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $pdo->exec($sql);

    // Try to add a foreign key constraint if possible
    try {
        $pdo->exec("ALTER TABLE `requisition_items` ADD CONSTRAINT `fk_req_item` FOREIGN KEY (`requisition_id`) REFERENCES `product_requisition`(`requisition_id`) ON DELETE CASCADE ON UPDATE CASCADE");
        $fk_status = "Foreign key constraint (ON DELETE CASCADE) applied successfully.";
    } catch (PDOException $e) {
        $fk_status = "Notice: Foreign key could not be applied automatically (perhaps `requisition_id` is not uniquely indexed in `product_requisition`). The table was still created successfully with a standard index.";
    }

    echo "<div style='font-family: Arial, sans-serif; padding: 30px; max-width: 800px; margin: 0 auto; line-height: 1.6;'>";
    echo "<h2 style='color: #28a745;'>✅ Database Update Successful</h2>";
    echo "<p>The relational table <strong>`requisition_items`</strong> has been created to support dynamic, multi-item requisitions.</p>";
    echo "<p style='background: #f8f9fa; padding: 15px; border-left: 4px solid #17a2b8;'><strong>Status:</strong> " . htmlspecialchars($fk_status) . "</p>";
    echo "<a href='product_requisition.php' style='display: inline-block; margin-top: 15px; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>Back to Requisition Form</a>";
    echo "</div>";

} catch (PDOException $e) {
    echo "<div style='font-family: Arial, sans-serif; padding: 30px; max-width: 800px; margin: 0 auto; line-height: 1.6;'>";
    echo "<h2 style='color: #dc3545;'>❌ Database Error</h2>";
    echo "<p>Failed to create the table.</p>";
    echo "<div style='background: #fff3f3; padding: 15px; border: 1px solid #ffcaca; color: #d00;'><strong>Error Details:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "</div>";
}
?>
