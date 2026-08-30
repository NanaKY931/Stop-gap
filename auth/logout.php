<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (isset($_SESSION['user_id'])) {
    log_activity($pdo, 'LOGOUT', 'user', $_SESSION['user_id'], 'User logged out');
}

session_unset();
session_destroy();
header('Location: ' . BASE_URL . '/index.php?msg=logged_out');
exit();
