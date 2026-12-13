<?php
// ============================================================
// public/pengaturan.php – Halaman pengaturan (admin only)
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';
require_once $appDir . '/telegram.php';
require_once $appDir . '/billing.php';

session_bootstrap();
require_admin();

$pdo = db();
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $aksi = $_POST['aksi'] ?? '';

    // ---- Simpan pengaturan global ----
    if ($aksi === 'simpan_pengaturan') {
        $fields = ['tarif_per_kwh', 'jatuh_tempo_hari', 'telegram_token', 'telegram_chat_id',
                   'interval_kirim_detik', 'offline_timeout_detik'];
        foreach ($fields as $k) {
            if (isset($_POST[$k])) {
                $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = ?')
                    ->execute([$k, $_POST[$k], $_POST[$k]]);
            }
        }
        if (isset($_POST['jatuh_tempo_hari'])) {
            sinkronkan_jatuh_tempo_tagihan((int) $_POST['jatuh_tempo_hari']);
        }
        $success = 'Pengaturan berhasil disimpan.';
    }

    // ---- Tes Telegram ----
    elseif ($aksi === 'tes_telegram') {
        $res = tes_telegram();
        if ($res['ok']) $success = $res['pesan'];
        else $error = $res['pesan'];
    }

    // ---- Ganti password ----
    elseif ($aksi === 'ganti_password') {
        $old = $_POST['password_lama'] ?? '';
        $new = $_POST['password_baru'] ?? '';
        $uid = current_user_id();

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$uid]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($old, $user['password_hash'])) {
            $error = 'Password lama salah.';
        } elseif (strlen($new) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_BCRYPT), $uid]);
            $success = 'Password berhasil diubah.';
        }
    }
}

// Ambil data untuk tampilan
$stmt_peng = $pdo->query('SELECT kunci, nilai FROM pengaturan');
$pengaturan = [];
foreach ($stmt_peng->fetchAll() as $r) { $pengaturan[$r['kunci']] = $r['nilai']; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Pengaturan – Monitoring Daya Listrik</title>
  <meta name="description" content="Pengaturan sistem monitoring daya listrik: tarif, Telegram, konfigurasi global.">
  <link rel="icon" type="image/svg+xml" href="assets/img/madiun-city-emblem.svg">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="overlay" id="overlay"></div>
<div class="layout">

  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="main-content">
    <header class="topbar">
      <div class="flex gap-sm" style="align-items:center">
        <button class="hamburger" id="hamburger" aria-label="Toggle menu"><span></span><span></span><span></span></button>
        <span class="topbar-title">Pengaturan</span>
      </div>
    </header>

    <main class="page-body">
      <div class="page-header">
        <div>
          <h1>Pengaturan Sistem</h1>
          <div class="subtitle">Konfigurasi tarif, notifikasi Telegram, dan akun administrator</div>
        </div>
      </div>

      <?php if ($success): ?>
      <div class="alert alert-success mb-lg"><?= e($success) ?></div>
      <?php endif; ?>
      <?php if ($error): ?>
      <div class="alert alert-error mb-lg"><?= e($error) ?></div>
      <?php endif; ?>

      <!-- Pengaturan Global -->
      <div class="card mb-lg">
        <div class="card-header"><h2 class="card-title">Konfigurasi Global</h2></div>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="simpan_pengaturan">
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem">
            <div class="form-group">
              <label for="tarif_per_kwh">Tarif per kWh (Rp)</label>
              <input type="number" id="tarif_per_kwh" name="tarif_per_kwh" step="0.01"
                     value="<?= e($pengaturan['tarif_per_kwh'] ?? '1444.70') ?>">
            </div>
            <div class="form-group">
              <label for="jatuh_tempo_hari">Hari Jatuh Tempo</label>
              <input type="number" id="jatuh_tempo_hari" name="jatuh_tempo_hari" min="1" max="28"
                     value="<?= e($pengaturan['jatuh_tempo_hari'] ?? '20') ?>">
            </div>
            <div class="form-group">
              <label for="interval_kirim_detik">Interval Kirim ESP32 (detik)</label>
              <input type="number" id="interval_kirim_detik" name="interval_kirim_detik" min="1"
                     value="<?= e($pengaturan['interval_kirim_detik'] ?? '5') ?>">
            </div>
            <div class="form-group">
              <label for="offline_timeout_detik">Timeout Offline (detik)</label>
              <input type="number" id="offline_timeout_detik" name="offline_timeout_detik" min="5"
                     value="<?= e($pengaturan['offline_timeout_detik'] ?? '30') ?>">
            </div>
          </div>
          <button type="submit" class="btn btn-primary" id="btn-simpan-pengaturan">Simpan</button>
        </form>
      </div>

      <!-- Telegram -->
      <div class="card mb-lg">
        <div class="card-header"><h2 class="card-title">Telegram Notifikasi</h2></div>
        <form method="POST" style="display:flex;flex-direction:column;gap:1rem">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="simpan_pengaturan">
          <div class="form-group">
            <label for="telegram_token">Bot Token</label>
            <input type="text" id="telegram_token" name="telegram_token"
                   value="<?= e($pengaturan['telegram_token'] ?? '') ?>" placeholder="123456:ABC...">
          </div>
          <div class="form-group">
            <label for="telegram_chat_id">Chat ID Admin / Pengelola</label>
            <input type="text" id="telegram_chat_id" name="telegram_chat_id"
                   value="<?= e($pengaturan['telegram_chat_id'] ?? '') ?>" placeholder="1359729975 atau -100123456789">
            <span class="text-dim text-sm" style="display:block;margin-top:4px">Notifikasi setiap los otomatis dikirim ke Chat ID masing-masing los (diatur di menu Kelola Los) sekaligus ke Chat ID Admin ini.</span>
          </div>
          <div class="flex gap-sm">
            <button type="submit" class="btn btn-primary" id="btn-simpan-telegram">Simpan</button>
            <button type="submit" name="aksi" value="tes_telegram" formaction="pengaturan.php"
                    class="btn btn-secondary" id="btn-tes-telegram">Kirim Tes</button>
          </div>
        </form>
      </div>

      <!-- Ganti Password -->
      <div class="card">
        <div class="card-header"><h2 class="card-title">Ganti Password</h2></div>
        <form method="POST" style="max-width:400px">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="ganti_password">
          <div class="form-group">
            <label for="password_lama">Password Lama</label>
            <input type="password" id="password_lama" name="password_lama" autocomplete="current-password">
          </div>
          <div class="form-group">
            <label for="password_baru">Password Baru (min 8 karakter)</label>
            <input type="password" id="password_baru" name="password_baru" autocomplete="new-password">
          </div>
          <button type="submit" class="btn btn-primary" id="btn-ganti-password">Ganti Password</button>
        </form>
      </div>
    </main>
  </div>
</div>

<script src="assets/js/riwayat.js"></script><!-- reuse sidebar toggle -->
</body>
</html>
