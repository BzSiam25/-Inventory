<?php
/**
 * setup_dynamic_req_items.php
 * Script to create a relational table for dynamic requisition items.
 * Designed with proper indexing, data types, and foreign key constraints.
 */

require 'config.php';

try {
    // Start transaction if needed, but DDL statements typically commit implicitly.
    // Ensure requisition_id in the parent table is a unique key so we can reference it.
    
    // We first attempt to add an index on requisition_id in product_requisition if it doesn't exist
    // to ensure the foreign key constraint can be established.
    try {
        $pdo->exec("ALTER TABLE `product_requisition` ADD INDEX `idx_req_id` (`requisition_id`)");
    } catch (PDOException $e) {
        // Index might already exist, safe to ignore
    }

    // Define the schema for the dynamic requisition items table
    $createTableSql = "
    CREATE TABLE IF NOT EXISTS `dynamic_requisition_items` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `requisition_id` VARCHAR(50) NOT NULL COMMENT 'References product_requisition.requisition_id',
        `item_category` VARCHAR(100) DEFAULT NULL COMMENT 'Category of the item',
        `item_name` VARCHAR(150) NOT NULL,
        `specification` TEXT DEFAULT NULL,
        `quantity` INT(11) NOT NULL DEFAULT 1,
        `unit` VARCHAR(20) DEFAULT 'pcs' COMMENT 'Unit of measurement (e.g., pcs, kg, box)',
        `estimated_cost` DECIMAL(10,2) DEFAULT NULL COMMENT 'Estimated cost per unit',
        `purpose_reason` TEXT DEFAULT NULL,
        `status` ENUM('Pending', 'Approved', 'Rejected', 'Procured') DEFAULT 'Pending',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        
        PRIMARY KEY (`id`),
        KEY `idx_requisition_id` (`requisition_id`),
        KEY `idx_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores multiple items for a single product requisition';
    ";

    $pdo->exec($createTableSql);
    $status_msg = "Table `dynamic_requisition_items` created successfully.";

    // Attempt to add Foreign Key Constraint
    try {
        $pdo->exec("
            ALTER TABLE `dynamic_requisition_items` 
            ADD CONSTRAINT `fk_dynamic_req_id` 
            FOREIGN KEY (`requisition_id`) 
            REFERENCES `product_requisition`(`requisition_id`) 
            ON DELETE CASCADE 
            ON UPDATE CASCADE
        ");
        $fk_status = "Foreign Key constraint (ON DELETE CASCADE) applied successfully.";
    } catch (PDOException $e) {
        $fk_status = "Notice: Foreign key could not be applied automatically. The table was created, but without strict FK enforcement. Details: " . $e->getMessage();
    }

    echo "<div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #c3e6cb; background-color: #d4edda; color: #155724; border-radius: 5px; max-width: 600px; margin: 20px auto;'>";
    echo "<h3 style='margin-top:0;'>✅ Database Setup Successful</h3>";
    echo "<p><strong>Result:</strong> $status_msg</p>";
    echo "<p><strong>Constraint:</strong> $fk_status</p>";
    echo "</div>";

} catch (PDOException $e) {
    echo "<div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #f5c6cb; background-color: #f8d7da; color: #721c24; border-radius: 5px; max-width: 600px; margin: 20px auto;'>";
    echo "<h3 style='margin-top:0;'>❌ Database Error</h3>";
    echo "<p>Failed to execute database setup.</p>";
    echo "<pre style='background: #fff; padding: 10px; border: 1px solid #ccc;'>" . htmlspecialchars($e->getMessage()) . "</pre>";
    echo "</div>";
}
?>
