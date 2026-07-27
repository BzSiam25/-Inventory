<?php
require 'config.php';
print_r($pdo->query('SHOW COLUMNS FROM desktop_pc')->fetchAll(PDO::FETCH_ASSOC));
?>
