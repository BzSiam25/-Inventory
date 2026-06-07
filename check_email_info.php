<?php
include 'C:/Users/user/inventory/inventory/config.php';
try {
    $stmt = $pdo->query("SELECT * FROM email_info LIMIT 5");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        print_r($row);
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
