<?php
// ============================================================
// public/riwayat.php – Log kontrol & notifikasi dengan ekspor CSV
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();
require_login();

$pdo  = db();
$role = current_role();
$userLosId = (int) ($_SESSION['los_id'] ?? 0);

// Ekspor CSV log kontrol
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    ini_set('display_errors', '0');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="log_kontrol_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $fp = fopen('php://output', 'w');
    csv_put($fp, ['ID', 'Los', 'Aksi', 'Sumber', 'Perintah At', 'Ack At', 'Respon ms', 'Kondisi Bayar', 'Arus saat itu']);
    if ($role === 'pedagang') {
        $stmt = $pdo->prepare(
            'SELECT lk.id, l.nama_los, lk.aksi, lk.sumber, lk.perintah_at,
                    lk.ack_at, lk.respon_ms, lk.kondisi_bayar, lk.arus_saat_itu
             FROM log_kontrol lk JOIN los l ON l.id = lk.los_id
             WHERE lk.los_id = ?
             ORDER BY lk.perintah_at DESC'
        );
        $stmt->execute([$userLosId]);
    } else {
        $stmt = $pdo->query(
            'SELECT lk.id, l.nama_los, lk.aksi, lk.sumber, lk.perintah_at,
                    lk.ack_at, lk.respon_ms, lk.kondisi_bayar, lk.arus_saat_itu
             FROM log_kontrol lk JOIN los l ON l.id = lk.los_id
             ORDER BY lk.perintah_at DESC'
        );
    }
    while ($row = $stmt->fetch()) {
        csv_put($fp, $row);
    }
    fclose($fp);
    exit;
}

// Log kontrol (100 terbaru) - pedagang hanya melihat riwayat los miliknya
if ($role === 'pedagang') {
    $log_stmt = $pdo->prepare(
        'SELECT lk.*, l.nama_los, u.username
         FROM log_kontrol lk
         JOIN los l ON l.id = lk.los_id
         LEFT JOIN users u ON u.id = lk.user_id
         WHERE lk.los_id = ?
         ORDER BY lk.perintah_at DESC LIMIT 100'
    );
    $log_stmt->execute([$userLosId]);
} else {
    $log_stmt = $pdo->query(
        'SELECT lk.*, l.nama_los, u.username
         FROM log_kontrol lk
         JOIN los l ON l.id = lk.los_id
         LEFT JOIN users u ON u.id = lk.user_id
         ORDER BY lk.perintah_at DESC LIMIT 100'
    );
}
$logs = $log_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Riwayat – Monitoring Daya Listrik</title>
  <meta name="description" content="Riwayat log kontrol dan notifikasi sistem monitoring daya listrik.">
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
        <span class="topbar-title">Riwayat</span>
      </div>
      <div class="topbar-actions">
        <a href="riwayat.php?export=csv" class="btn btn-secondary btn-sm" id="btn-export-log">Ekspor Log CSV</a>
      </div>
    </header>

    <main class="page-body">
      <div class="page-header">
        <div>
          <h1>Riwayat <?= $role === 'pedagang' ? 'Kontrol Los' : 'Sistem' ?></h1>
          <div class="subtitle"><?= $role === 'pedagang' ? 'Log kontrol relay beban dan status perintah untuk los Anda' : 'Log kontrol relay beban dan status perintah ESP32' ?></div>
        </div>
      </div>

      <div class="card">
        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>Waktu Perintah</th>
                <th>Los</th>
                <th>Aksi</th>
                <th>Sumber</th>
                <th>Oleh</th>
                <th>Ack At</th>
                <th>Respon (ms)</th>
                <th>Kondisi Bayar</th>
                <th>Arus (A)</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($logs)): ?>
              <tr><td colspan="9" class="text-center text-muted" style="padding:2rem">Belum ada log.</td></tr>
              <?php else: ?>
              <?php foreach ($logs as $log): ?>
              <tr>
                <td><?= e($log['perintah_at']) ?></td>
                <td><?= e($log['nama_los']) ?></td>
                <td>
                  <?php if ($log['aksi'] === 'ON'): ?>
                    <span class="badge badge-success">ON</span>
                  <?php else: ?>
                    <span class="badge badge-danger">OFF</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php
                  $sumberBadge = [
                    'manual'   => 'badge-info',
                    'tenggat'  => 'badge-warning',
                    'overload' => 'badge-danger',
                    'reset'    => 'badge-success',
                  ];
                  $bc = $sumberBadge[$log['sumber']] ?? 'badge-primary';
                  ?>
                  <span class="badge <?= $bc ?>"><?= e(ucfirst($log['sumber'])) ?></span>
                </td>
                <td><?= $log['username'] ? e($log['username']) : '<span class="text-dim">sistem</span>' ?></td>
                <td><?= $log['ack_at'] ? e($log['ack_at']) : '<span class="text-dim">–</span>' ?></td>
                <td><?= $log['respon_ms'] !== null ? e($log['respon_ms']) . ' ms' : '<span class="text-dim">–</span>' ?></td>
                <td>
                  <?php if ($log['kondisi_bayar']): ?>
                    <span class="badge <?= $log['kondisi_bayar'] === 'lunas' ? 'badge-success' : 'badge-warning' ?>">
                      <?= e(ucfirst($log['kondisi_bayar'])) ?>
                    </span>
                  <?php else: ?>
                    <span class="text-dim">–</span>
                  <?php endif; ?>
                </td>
                <td><?= $log['arus_saat_itu'] !== null ? e(number_format((float)$log['arus_saat_itu'], 3)) : '–' ?></td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>
</div>

<script src="assets/js/riwayat.js"></script>
</body>
</html>
