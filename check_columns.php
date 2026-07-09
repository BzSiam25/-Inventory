<?php
include 'C:/Users/user/inventory/config.php';

try {
    $stmt = $pdo->query("DESCRIBE laptop");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo $row['Field'] . " - " . $row['Type'] . "\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>

