<?php
// ============================================================
// public/dashboard.php – Halaman utama dashboard
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();
require_login();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Dashboard – Monitoring Daya Listrik</title>
  <meta name="description" content="Dashboard monitoring pemakaian daya listrik real-time untuk 3 los foodcourt Pasar Sleko Madiun.">
  <link rel="icon" type="image/svg+xml" href="assets/img/madiun-city-emblem.svg">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>

<!-- Mobile overlay -->
<div class="overlay" id="overlay"></div>

<div class="layout">
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- ====== Main Content ====== -->
  <div class="main-content">
    <header class="topbar">
      <div class="flex gap-sm" style="align-items:center">
        <button class="hamburger" id="hamburger" aria-label="Toggle menu">
          <span></span><span></span><span></span>
        </button>
        <span class="topbar-title">Dashboard</span>
      </div>
      <div class="topbar-actions">
        <span id="last-update" class="text-sm text-muted"></span>
      </div>
    </header>

    <main class="page-body">
      <!-- Page Header -->
      <div class="page-header">
        <div>
          <h1>Monitoring Real-time</h1>
          <div class="subtitle">Pasar Sleko Madiun – <?= date('l, d F Y') ?></div>
        </div>
      </div>

      <!-- Los Cards -->
      <div class="los-grid" id="los-container">
        <!-- Diisi oleh dashboard.js -->
        <div class="card" id="los-loading" style="grid-column:1/-1;text-align:center;padding:3rem">
          <div class="spinner" style="margin:0 auto;width:32px;height:32px"></div>
          <p class="text-muted mt-md">Memuat data...</p>
        </div>
      </div>
    </main>
  </div>
</div>

<!-- Tooltip chart -->
<div class="chart-tooltip" id="chart-tooltip" aria-hidden="true"></div>

<script>
  window.IS_ADMIN = <?= is_admin() ? 'true' : 'false' ?>;
</script>
<script src="assets/js/api.js"></script>
<script src="assets/js/chart.js"></script>
<script src="assets/js/dashboard.js?v=3"></script>
</body>
</html>
