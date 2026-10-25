<?php
require 'config.php';
try {
    $pdo->exec("ALTER TABLE email_requisition CHANGE access_requirements group_access text");
    echo "Successfully renamed access_requirements to group_access";
} catch (PDOException $e) {
    echo "Error renaming column (maybe it doesn't exist or already renamed): " . $e->getMessage();
}
