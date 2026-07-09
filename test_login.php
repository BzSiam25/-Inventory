<?php require "config.php"; $stmt = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? AND password = ?"); $stmt->execute(["12000130", "123"]); var_dump($stmt->rowCount()); ?>
