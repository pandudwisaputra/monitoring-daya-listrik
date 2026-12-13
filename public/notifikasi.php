<?php
// ============================================================
// public/notifikasi.php – Halaman Riwayat Notifikasi Telegram & Sistem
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

// Filter params
$filterJenis  = trim($_GET['jenis'] ?? '');
$filterLos    = (int) ($_GET['los_id'] ?? 0);
$filterStatus = trim($_GET['status'] ?? '');
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 20;

// Query conditions
$where = [];
$params = [];

if ($role === 'pedagang') {
    $where[] = 'n.los_id = ?';
    $params[] = $userLosId;
} elseif ($filterLos > 0) {
    $where[] = 'n.los_id = ?';
    $params[] = $filterLos;
}

if (in_array($filterJenis, ['overload', 'tunggakan', 'info'], true)) {
    $where[] = 'n.jenis = ?';
    $params[] = $filterJenis;
}

if ($filterStatus === 'terkirim') {
    $where[] = 'n.terkirim = 1';
} elseif ($filterStatus === 'gagal') {
    $where[] = 'n.terkirim = 0';
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Count total for pagination
$countSql = "SELECT COUNT(*) FROM notifikasi n {$whereClause}";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Ambil notifikasi
$sql = "SELECT n.*, l.nama_los, l.nama_pedagang, l.device_id
        FROM notifikasi n
        JOIN los l ON l.id = n.los_id
        {$whereClause}
        ORDER BY n.waktu DESC
        LIMIT {$perPage} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$notifs = $stmt->fetchAll();

// Statistik ringkasan (KPI)
$statWhere = $role === 'pedagang' ? 'WHERE los_id = ' . $userLosId : '';
$statRow = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN jenis = 'overload' THEN 1 ELSE 0 END) as total_overload,
        SUM(CASE WHEN jenis = 'tunggakan' THEN 1 ELSE 0 END) as total_tunggakan,
        SUM(CASE WHEN jenis = 'info' THEN 1 ELSE 0 END) as total_info,
        SUM(CASE WHEN terkirim = 1 THEN 1 ELSE 0 END) as total_terkirim
    FROM notifikasi
    {$statWhere}
")->fetch() ?: ['total' => 0, 'total_overload' => 0, 'total_tunggakan' => 0, 'total_info' => 0, 'total_terkirim' => 0];

// Daftar Los untuk filter admin
$losList = [];
if ($role === 'admin') {
    $losList = $pdo->query('SELECT id, nama_los FROM los WHERE aktif = 1 ORDER BY id ASC')->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Notifikasi – Monitoring Daya Listrik</title>
  <meta name="description" content="Riwayat dan log notifikasi pemakaian daya listrik dan pemutus relay via Telegram.">
  <link rel="icon" type="image/svg+xml" href="assets/img/madiun-city-emblem.svg">
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    .notif-badge-overload { background: var(--clr-danger-bg); color: var(--clr-danger); border: 1px solid var(--clr-danger); }
    .notif-badge-tunggakan { background: var(--clr-warning-bg); color: var(--clr-warning); border: 1px solid var(--clr-warning); }
    .notif-badge-info { background: var(--clr-info-bg); color: var(--clr-info); border: 1px solid var(--clr-info); }
    .filter-card {
      background: var(--clr-bg-card);
      border: 1px solid var(--clr-border);
      border-radius: var(--radius-md);
      padding: var(--sp-md);
      margin-bottom: var(--sp-lg);
    }
    .filter-row {
      display: flex;
      flex-wrap: wrap;
      gap: var(--sp-md);
      align-items: flex-end;
    }
    .filter-col {
      flex: 1;
      min-width: 150px;
    }
    .filter-col label {
      display: block;
      font-size: var(--fz-xs);
      color: var(--clr-text-muted);
      margin-bottom: var(--sp-xs);
      font-weight: 500;
    }
  </style>
</head>
<body>
<div class="overlay" id="overlay"></div>
<div class="layout">

  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="main-content">
    <header class="topbar">
      <div class="flex gap-sm" style="align-items:center">
        <button class="hamburger" id="hamburger" aria-label="Toggle menu"><span></span><span></span><span></span></button>
        <span class="topbar-title">Notifikasi</span>
      </div>
    </header>

    <main class="page-body">
      <div class="page-header">
        <div>
          <h1>Riwayat Notifikasi</h1>
          <div class="subtitle">Notifikasi overload, tunggakan tagihan, dan pesan sistem via Telegram</div>
        </div>
      </div>

      <!-- Kartu Ringkasan (KPIs) -->
      <div class="stats-grid mb-lg">
        <div class="stat-card stat-primary">
          <div class="stat-label">Total Notifikasi</div>
          <div class="stat-value"><?= number_format((int)$statRow['total']) ?></div>
          <div class="stat-sub">Semua riwayat tercatat</div>
        </div>
        <div class="stat-card stat-danger">
          <div class="stat-label" style="color:var(--clr-danger)">Overload (Arus Lebih)</div>
          <div class="stat-value" style="color:var(--clr-danger)">
            <?= number_format((int)$statRow['total_overload']) ?>
          </div>
          <div class="stat-sub">Arus melebihi batas setpoint</div>
        </div>
        <div class="stat-card stat-warning">
          <div class="stat-label" style="color:var(--clr-warning)">Peringatan Tunggakan</div>
          <div class="stat-value" style="color:var(--clr-warning)">
            <?= number_format((int)$statRow['total_tunggakan']) ?>
          </div>
          <div class="stat-sub">Melewati jatuh tempo</div>
        </div>
        <div class="stat-card stat-success">
          <div class="stat-label" style="color:var(--clr-success)">Terkirim Telegram</div>
          <div class="stat-value" style="color:var(--clr-success)">
            <?= number_format((int)$statRow['total_terkirim']) ?>
          </div>
          <div class="stat-sub">Berhasil diteruskan ke Bot</div>
        </div>
      </div>

      <!-- Filter Form -->
      <div class="filter-card">
        <form method="GET" action="notifikasi.php" class="filter-row">
          <?php if ($role === 'admin'): ?>
          <div class="filter-col">
            <label for="filter-los">Filter Los</label>
            <select name="los_id" id="filter-los" class="form-control">
              <option value="">Semua Los</option>
              <?php foreach ($losList as $l): ?>
              <option value="<?= $l['id'] ?>" <?= $filterLos === (int)$l['id'] ? 'selected' : '' ?>>
                <?= e($l['nama_los']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>

          <div class="filter-col">
            <label for="filter-jenis">Kategori</label>
            <select name="jenis" id="filter-jenis" class="form-control">
              <option value="">Semua Kategori</option>
              <option value="overload" <?= $filterJenis === 'overload' ? 'selected' : '' ?>>Overload</option>
              <option value="tunggakan" <?= $filterJenis === 'tunggakan' ? 'selected' : '' ?>>Tunggakan</option>
              <option value="info" <?= $filterJenis === 'info' ? 'selected' : '' ?>>Informasi</option>
            </select>
          </div>

          <div class="filter-col">
            <label for="filter-status">Status Telegram</label>
            <select name="status" id="filter-status" class="form-control">
              <option value="">Semua Status</option>
              <option value="terkirim" <?= $filterStatus === 'terkirim' ? 'selected' : '' ?>>Terkirim</option>
              <option value="gagal" <?= $filterStatus === 'gagal' ? 'selected' : '' ?>>Gagal</option>
            </select>
          </div>

          <div style="display:flex;gap:var(--sp-sm)">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="notifikasi.php" class="btn btn-secondary">Reset</a>
          </div>
        </form>
      </div>

      <!-- Daftar Notifikasi -->
      <div class="card">
        <div class="card-header">
          <h2 class="card-title">Daftar Notifikasi (<?= number_format($totalRows) ?> data)</h2>
        </div>
        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th style="width:170px">Waktu</th>
                <?php if ($role === 'admin'): ?>
                <th style="width:160px">Los / Pedagang</th>
                <?php endif; ?>
                <th style="width:130px">Kategori</th>
                <th>Pesan Notifikasi</th>
                <th style="width:140px;text-align:center">Telegram</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($notifs)): ?>
              <tr>
                <td colspan="<?= $role === 'admin' ? 5 : 4 ?>" class="text-center text-muted" style="padding:3rem">
                  <p>Tidak ada notifikasi yang sesuai filter.</p>
                </td>
              </tr>
              <?php else: ?>
              <?php foreach ($notifs as $n): ?>
              <tr>
                <td class="text-sm">
                  <strong><?= date('d M Y', strtotime($n['waktu'])) ?></strong><br>
                  <span class="text-dim"><?= date('H:i:s', strtotime($n['waktu'])) ?> WIB</span>
                </td>
                <?php if ($role === 'admin'): ?>
                <td>
                  <strong><?= e($n['nama_los']) ?></strong><br>
                  <span class="text-dim text-xs"><?= e($n['nama_pedagang']) ?></span>
                </td>
                <?php endif; ?>
                <td>
                  <?php if ($n['jenis'] === 'overload'): ?>
                    <span class="badge notif-badge-overload">Overload</span>
                  <?php elseif ($n['jenis'] === 'tunggakan'): ?>
                    <span class="badge notif-badge-tunggakan">Tunggakan</span>
                  <?php else: ?>
                    <span class="badge notif-badge-info">Info</span>
                  <?php endif; ?>
                </td>
                <td style="line-height:1.5">
                  <?= nl2br(e($n['pesan'])) ?>
                </td>
                <td style="text-align:center">
                  <?php if ($n['terkirim']): ?>
                    <span class="badge badge-success" title="Notifikasi berhasil terkirim ke Telegram">
                      Terkirim
                    </span>
                  <?php else: ?>
                    <span class="badge badge-danger" title="Gagal mengirim ke Telegram (cek token/chat_id di Pengaturan)">
                      Gagal
                    </span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Paginasi -->
        <?php if ($totalPages > 1): ?>
        <div class="card-footer flex" style="justify-content:space-between;align-items:center;padding:var(--sp-md)">
          <div class="text-sm text-dim">
            Halaman <?= $page ?> dari <?= $totalPages ?> (Total <?= $totalRows ?> data)
          </div>
          <div class="pagination flex gap-xs">
            <?php
            $queryBase = http_build_query(array_filter([
                'los_id' => $filterLos ?: null,
                'jenis'  => $filterJenis ?: null,
                'status' => $filterStatus ?: null,
            ]));
            $prefix = $queryBase ? 'notifikasi.php?' . $queryBase . '&page=' : 'notifikasi.php?page=';
            ?>
            <?php if ($page > 1): ?>
              <a href="<?= $prefix . ($page - 1) ?>" class="btn btn-sm btn-secondary">« Sebelumnya</a>
            <?php endif; ?>
            <?php if ($page < $totalPages): ?>
              <a href="<?= $prefix . ($page + 1) ?>" class="btn btn-sm btn-secondary">Berikutnya »</a>
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </main>
  </div>
</div>

<script>
  // Mobile hamburger toggle
  const hamburger = document.getElementById('hamburger');
  const sidebar   = document.getElementById('sidebar');
  const overlay   = document.getElementById('overlay');
  if (hamburger && sidebar && overlay) {
    hamburger.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      overlay.classList.toggle('active');
    });
    overlay.addEventListener('click', () => {
      sidebar.classList.remove('open');
      overlay.classList.remove('active');
    });
  }
</script>
</body>
</html>
