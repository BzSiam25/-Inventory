<?php require "config.php"; $stmt = $pdo->query("SELECT id, emp_id FROM admin"); print_r($stmt->fetchAll(PDO::FETCH_ASSOC)); ?>
