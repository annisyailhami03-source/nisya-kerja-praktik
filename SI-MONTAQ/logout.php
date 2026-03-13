<?php
session_start();

// Log activity sebelum logout
if (isset($_SESSION['user_id'])) {
    require_once 'includes/functions.php';
    log_activity($_SESSION['user_id'], 'Logout', 'User melakukan logout dari sistem');
}

// Hapus semua session
session_unset();
session_destroy();

// Redirect ke halaman login
header('Location: index.php');
exit();
?>
