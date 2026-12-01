<?php
// admin/index.php - This should redirect to dashboard
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/security.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to dashboard if logged in as an administrative user
if (Security::isLoggedIn() && Security::hasRole(['super_admin', 'admin', 'head_teacher'])) {
    header('Location: dashboard');
    exit;
}

// Otherwise redirect to main login
header('Location: ' . BASE_URL . '/login');
exit;
?>