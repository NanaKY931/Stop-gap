<?php
session_start();
require 'config/db.php';
require_role(['admin']); // Prevent public exposure of DB table names
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo implode("\n", $tables);
