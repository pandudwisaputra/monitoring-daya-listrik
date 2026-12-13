<?php
// ============================================================
// public/login.php – Halaman login dengan proteksi CSRF
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();

// Jika sudah login, redirect ke dashboard
if (!empty($_SESSION['user_id'])) {
    redirect(BASE_URL . '/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Username dan password wajib diisi.';
    } elseif (!login($username, $password)) {
        $error = 'Username atau password salah.';
    } else {
        redirect(BASE_URL . '/dashboard.php');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login – Monitoring Daya Listrik</title>
  <meta name="description" content="Login ke sistem monitoring pemakaian daya listrik dan pemutus daya otomatis berbasis IoT.">
  <link rel="icon" type="image/svg+xml" href="assets/img/madiun-city-emblem.svg">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="page-login">
  <div class="login-container">
    <div class="login-card">
      <div class="login-header">
        <img src="assets/img/madiun-city-emblem.svg" alt="Lambang Kota Madiun" style="width:64px;height:auto;margin:0 auto 1rem;display:block" width="64" height="78">
        <h1>Monitoring <span style="color:var(--clr-primary)">Daya Listrik</span></h1>
        <p>Sistem IoT Foodcourt Pasar Sleko Kota Madiun</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-error" role="alert">
          <?= e($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" id="form-login" novalidate>
        <?= csrf_field() ?>

        <div class="form-group">
          <label for="username">Username</label>
          <input
            type="text"
            id="username"
            name="username"
            value="<?= e($_POST['username'] ?? '') ?>"
            autocomplete="username"
            required
            placeholder="Masukkan username"
          >
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            autocomplete="current-password"
            required
            placeholder="Masukkan password"
          >
        </div>

        <button type="submit" class="btn btn-primary btn-full" id="btn-login">
          Masuk
        </button>
      </form>
    </div>
  </div>
</body>
</html>
