<?php require "config.php"; $stmt = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? AND password = ?"); $stmt->execute(["2026", "123456"]); var_dump($stmt->fetch(PDO::FETCH_ASSOC)); ?>
