<?php
// ============================================================
// public/index.php – Redirect ke dashboard atau login
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();

if (!empty($_SESSION['user_id'])) {
    redirect(BASE_URL . '/dashboard.php');
} else {
    redirect(BASE_URL . '/login.php');
}
