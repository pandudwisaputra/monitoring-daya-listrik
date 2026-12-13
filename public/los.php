<?php
// ============================================================
// public/los.php – Detail los: riwayat pengukuran, grafik, ekspor CSV
// GET: ?id=1[&page=1][&dari=YYYY-MM-DD][&sampai=YYYY-MM-DD]
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();
require_login();

$los_id = (int) ($_GET['id'] ?? 0);
if ($los_id <= 0) { redirect(BASE_URL . '/dashboard.php'); }

// Guard akses
if (!can_access_los($los_id)) {
    http_response_code(403);
    echo '<h1>403 – Akses ditolak</h1>';
    exit;
}

$pdo = db();

// Ambil info los
$stmt = $pdo->prepare('SELECT * FROM los WHERE id = ? AND aktif = 1 LIMIT 1');
$stmt->execute([$los_id]);
$los = $stmt->fetch();
if (!$los) { redirect(BASE_URL . '/dashboard.php'); }

// Filter tanggal
$dari   = $_GET['dari']   ?? date('Y-m-01');
$sampai = $_GET['sampai'] ?? date('Y-m-d');

// Ekspor CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    ini_set('display_errors', '0');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="los_' . $los_id . '_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM UTF-8
    $fp = fopen('php://output', 'w');
    csv_put($fp, ['Waktu', 'Tegangan (V)', 'Arus (A)', 'Daya (W)', 'Energi kWh', 'Delta kWh']);
    $stmt2 = $pdo->prepare(
        'SELECT waktu, tegangan, arus, daya, energi_kwh, delta_kwh
         FROM pengukuran WHERE los_id = ? AND DATE(waktu) BETWEEN ? AND ?
         ORDER BY waktu ASC'
    );
    $stmt2->execute([$los_id, $dari, $sampai]);
    while ($row = $stmt2->fetch()) {
        csv_put($fp, $row);
    }
    fclose($fp);
    exit;
}

// Ambil data pengukuran terakhir (20 data terbaru)
$limit = 20;
$query = 'SELECT waktu, tegangan, arus, daya, energi_kwh, delta_kwh FROM pengukuran WHERE los_id = ?';
$params = [$los_id];

if (!empty($dari) && !empty($sampai)) {
    $query .= ' AND DATE(waktu) BETWEEN ? AND ?';
    $params[] = $dari;
    $params[] = $sampai;
}

$query .= ' ORDER BY waktu DESC LIMIT ' . $limit;
$rows_stmt = $pdo->prepare($query);
$rows_stmt->execute($params);
$rows = $rows_stmt->fetchAll();

// Helper URL
function buildUrl(array $params): string {
    $base = $_SERVER['PHP_SELF'] ?? 'los.php';
    return $base . '?' . http_build_query(array_merge($_GET, $params));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($los['nama_los']) ?> – Detail Los</title>
  <meta name="description" content="Riwayat pengukuran daya listrik <?= e($los['nama_los']) ?>.">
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
        <span class="topbar-title"><?= e($los['nama_los']) ?></span>
      </div>
    </header>

    <main class="page-body">
      <div class="page-header">
        <div>
          <h1><?= e($los['nama_los']) ?></h1>
          <div class="subtitle"><?= e($los['nama_pedagang']) ?> – <?= e($los['device_id']) ?></div>
        </div>
        <div class="flex gap-sm">
          <a href="<?= e(buildUrl(['export'=>'csv'])) ?>" class="btn btn-secondary btn-sm" id="btn-export-csv">Ekspor CSV</a>
        </div>
      </div>

      <!-- Grafik daya rentang bebas -->
      <div class="card mb-lg">
        <div class="card-header">
          <h2 class="card-title">Grafik Daya</h2>
        </div>
        <div class="chart-container" style="height:220px">
          <canvas id="chart-los" aria-label="Grafik daya <?= e($los['nama_los']) ?>"></canvas>
        </div>
      </div>

      <!-- Filter tanggal -->
      <div class="card mb-lg">
        <form method="GET" action="los.php" id="form-filter">
          <input type="hidden" name="id" value="<?= $los_id ?>">
          <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="margin:0;flex:1;min-width:140px">
              <label for="dari">Dari</label>
              <input type="date" id="dari" name="dari" value="<?= e($dari) ?>">
            </div>
            <div class="form-group" style="margin:0;flex:1;min-width:140px">
              <label for="sampai">Sampai</label>
              <input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm" id="btn-filter">Filter</button>
          </div>
        </form>
      </div>

      <!-- Tabel riwayat pengukuran terakhir -->
      <div class="card">
        <div class="card-header" style="flex-wrap:wrap;gap:0.5rem">
          <div>
            <h2 class="card-title">Riwayat Pengukuran Terakhir</h2>
            <div class="text-sm text-muted">Menampilkan <?= count($rows) ?> data pengukuran terbaru. Untuk riwayat selengkapnya, silakan unduh via tombol <strong>Ekspor CSV</strong> di atas.</div>
          </div>
        </div>

        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Tegangan (V)</th>
                <th>Arus (A)</th>
                <th>Daya (W)</th>
                <th>Energi kWh</th>
                <th>Delta kWh</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($rows)): ?>
              <tr><td colspan="6" class="text-center text-muted" style="padding:2rem">Tidak ada data pada rentang ini.</td></tr>
              <?php else: ?>
              <?php foreach ($rows as $r): ?>
              <tr>
                <td><?= e($r['waktu']) ?></td>
                <td><?= e(number_format((float)$r['tegangan'], 1)) ?></td>
                <td><?= e(number_format((float)$r['arus'], 3)) ?></td>
                <td><?= e(number_format((float)$r['daya'], 1)) ?></td>
                <td><?= e(number_format((float)$r['energi_kwh'], 3)) ?></td>
                <td><?= e(number_format((float)$r['delta_kwh'], 4)) ?></td>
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

<div class="chart-tooltip" id="chart-tooltip" aria-hidden="true"></div>

<script src="assets/js/api.js"></script>
<script src="assets/js/chart.js"></script>
<script>window.LOS_ID = <?= $los_id ?>;</script>
<script src="assets/js/los.js"></script>
</body>
</html>
