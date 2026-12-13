<?php
// ============================================================
// public/logout.php
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();
logout();
redirect(BASE_URL . '/login.php');
