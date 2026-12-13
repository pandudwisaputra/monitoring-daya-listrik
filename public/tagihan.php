<?php
// ============================================================
// public/tagihan.php – Daftar tagihan
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';
require_once $appDir . '/billing.php';
require_once $appDir . '/rules.php';

session_bootstrap();
require_login();

$pdo     = db();
$role    = current_role();
$userLos = (int) ($_SESSION['los_id'] ?? 0);
$success = '';
$error   = '';

// Admin: Ubah tanggal jatuh tempo (dan status) per tagihan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'admin') {
    csrf_verify();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'ubah_jatuh_tempo') {
        $tagihan_id  = (int) ($_POST['tagihan_id'] ?? 0);
        $jatuh_tempo = trim($_POST['jatuh_tempo'] ?? '');
        $status_baru = $_POST['status'] ?? 'belum';
        if (!in_array($status_baru, ['belum', 'lunas'], true)) {
            $status_baru = 'belum';
        }

        $dt = DateTime::createFromFormat('Y-m-d', $jatuh_tempo);
        $validDate = $dt && $dt->format('Y-m-d') === $jatuh_tempo;

        if ($tagihan_id <= 0 || !$validDate) {
            $error = 'Format tanggal jatuh tempo tidak valid.';
        } else {
            $stTag = $pdo->prepare('SELECT t.*, l.nama_los FROM tagihan t JOIN los l ON l.id = t.los_id WHERE t.id = ? LIMIT 1');
            $stTag->execute([$tagihan_id]);
            $rowTag = $stTag->fetch();

            if (!$rowTag) {
                $error = 'Data tagihan tidak ditemukan.';
            } else {
                $los_id = (int) $rowTag['los_id'];
                if ($status_baru === 'lunas') {
                    $pdo->prepare(
                        "UPDATE tagihan SET jatuh_tempo = ?, status = 'lunas', tanggal_bayar = COALESCE(tanggal_bayar, NOW()) WHERE id = ?"
                    )->execute([$jatuh_tempo, $tagihan_id]);
                } else {
                    $pdo->prepare(
                        "UPDATE tagihan SET jatuh_tempo = ?, status = 'belum', tanggal_bayar = NULL WHERE id = ?"
                    )->execute([$jatuh_tempo, $tagihan_id]);
                }

                // Evaluasi aturan relay & kirim notifikasi Telegram segera jika melewati jatuh tempo
                $stLos = $pdo->prepare('SELECT * FROM los WHERE id = ? AND aktif = 1 LIMIT 1');
                $stLos->execute([$los_id]);
                $losRow = $stLos->fetch();
                $adaTunggakanLos = punya_tunggakan($los_id);

                if ($losRow) {
                    $stUkur = $pdo->prepare('SELECT arus, tegangan, daya FROM pengukuran WHERE los_id = ? ORDER BY waktu DESC LIMIT 1');
                    $stUkur->execute([$los_id]);
                    $lastUkur = $stUkur->fetch();
                    $arus     = $lastUkur ? (float) $lastUkur['arus'] : 0.0;
                    $tegangan = $lastUkur ? (float) $lastUkur['tegangan'] : 0.0;
                    $daya     = $lastUkur ? (float) $lastUkur['daya'] : 0.0;

                    tentukan_relay($losRow, $arus, $adaTunggakanLos, $tegangan, $daya);
                }

                if ($adaTunggakanLos) {
                    $success = "Jatuh tempo {$rowTag['nama_los']} diubah ke {$jatuh_tempo}. Tagihan melewati jatuh tempo: relay diperintahkan OFF dan notifikasi Telegram dikirim.";
                } else {
                    $success = "Jatuh tempo {$rowTag['nama_los']} berhasil diperbarui ke {$jatuh_tempo}.";
                }
            }
        }
    }
}

// Ambil semua tagihan (admin: semua los; pedagang: hanya miliknya)
if ($role === 'admin') {
    $stmt = $pdo->prepare(
        'SELECT t.*, l.nama_los, l.nama_pedagang
         FROM tagihan t JOIN los l ON l.id = t.los_id
         ORDER BY t.periode DESC, l.id ASC'
    );
    $stmt->execute();
} else {
    $stmt = $pdo->prepare(
        'SELECT t.*, l.nama_los, l.nama_pedagang
         FROM tagihan t JOIN los l ON l.id = t.los_id
         WHERE t.los_id = ?
         ORDER BY t.periode DESC'
    );
    $stmt->execute([$userLos]);
}
$tagihans = $stmt->fetchAll();

$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Tagihan – Monitoring Daya Listrik</title>
  <meta name="description" content="Daftar tagihan listrik per periode untuk seluruh los foodcourt.">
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
        <span class="topbar-title">Tagihan</span>
      </div>
    </header>

    <main class="page-body">
      <div class="page-header">
        <div>
          <h1>Tagihan Listrik</h1>
          <div class="subtitle">Rekap per periode dan los</div>
        </div>
      </div>

      <?php if ($success): ?>
      <div class="alert alert-success mb-lg"><?= e($success) ?></div>
      <?php endif; ?>
      <?php if ($error): ?>
      <div class="alert alert-error mb-lg"><?= e($error) ?></div>
      <?php endif; ?>

      <!-- Alert jika ada tunggakan -->
      <?php
      $ada_tunggakan = array_filter($tagihans, fn($t) => $t['status'] === 'belum' && $t['jatuh_tempo'] < $today);
      if ($ada_tunggakan):
      ?>
      <div class="alert alert-warning mb-lg">
        Terdapat <?= count($ada_tunggakan) ?> tagihan yang sudah melewati jatuh tempo!
      </div>
      <?php endif; ?>

      <!-- Ringkasan Statistik Tagihan -->
      <?php
      $totalTagihan  = count($tagihans);
      $totalLunas    = count(array_filter($tagihans, fn($t) => $t['status'] === 'lunas'));
      $totalTertunda = count(array_filter($tagihans, fn($t) => $t['status'] === 'belum'));
      $totalBiaya    = array_sum(array_column($tagihans, 'biaya'));
      ?>
      <div class="stats-grid mb-lg">
        <div class="stat-card stat-primary">
          <div class="stat-label">Total Tagihan</div>
          <div class="stat-value"><?= $totalTagihan ?></div>
          <div class="stat-sub">Seluruh tagihan tercatat</div>
        </div>
        <div class="stat-card stat-success">
          <div class="stat-label" style="color:var(--clr-success)">Sudah Lunas</div>
          <div class="stat-value" style="color:var(--clr-success)"><?= $totalLunas ?></div>
          <div class="stat-sub">Pembayaran terverifikasi</div>
        </div>
        <div class="stat-card <?= $totalTertunda > 0 ? 'stat-danger' : 'stat-warning' ?>">
          <div class="stat-label" style="color:<?= $totalTertunda > 0 ? 'var(--clr-danger)' : 'var(--clr-warning)' ?>">Belum Dibayar</div>
          <div class="stat-value" style="color:<?= $totalTertunda > 0 ? 'var(--clr-danger)' : 'var(--clr-warning)' ?>"><?= $totalTertunda ?></div>
          <div class="stat-sub"><?= count($ada_tunggakan) > 0 ? count($ada_tunggakan) . ' melewati tempo' : 'Menunggu pembayaran' ?></div>
        </div>
        <div class="stat-card stat-primary">
          <div class="stat-label">Total Akumulasi</div>
          <div class="stat-value" style="font-size:var(--fz-xl);color:var(--clr-primary)"><?= rupiah($totalBiaya) ?></div>
          <div class="stat-sub">Nilai rupiah keseluruhan</div>
        </div>
      </div>

      <div class="card">
        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <?php if ($role === 'admin'): ?>
                <th>Los</th>
                <th>Pedagang</th>
                <?php endif; ?>
                <th>Periode</th>
                <th>kWh Terpakai</th>
                <th>Tarif/kWh</th>
                <th>Total Biaya</th>
                <th>Jatuh Tempo</th>
                <th>Status</th>
                <th>Tgl Bayar</th>
                <?php if ($role === 'admin'): ?>
                <th>Aksi</th>
                <?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($tagihans)): ?>
              <tr><td colspan="10" class="text-center text-muted" style="padding:2rem">Belum ada tagihan.</td></tr>
              <?php else: ?>
              <?php foreach ($tagihans as $t):
                $terlambat = ($t['status'] === 'belum' && $t['jatuh_tempo'] < $today);
              ?>
              <tr id="row-tagihan-<?= $t['id'] ?>">
                <?php if ($role === 'admin'): ?>
                <td><a href="los.php?id=<?= $t['los_id'] ?>"><?= e($t['nama_los']) ?></a></td>
                <td><?= e($t['nama_pedagang']) ?></td>
                <?php endif; ?>
                <td><?= e($t['periode']) ?></td>
                <td><?= e(number_format((float)$t['kwh_terpakai'], 3)) ?></td>
                <td><?= rupiah((float)$t['tarif_per_kwh'], 2) ?></td>
                <td class="fw-bold"><?= rupiah((float)$t['biaya']) ?></td>
                <td><?= e($t['jatuh_tempo']) ?></td>
                <td>
                  <?php if ($t['status'] === 'lunas'): ?>
                    <span class="badge badge-success">Lunas</span>
                  <?php elseif ($terlambat): ?>
                    <span class="badge badge-danger">Terlambat</span>
                  <?php else: ?>
                    <span class="badge badge-warning">Belum</span>
                  <?php endif; ?>
                </td>
                <td><?= $t['tanggal_bayar'] ? e(date('d/m/Y', strtotime($t['tanggal_bayar']))) : '–' ?></td>
                <?php if ($role === 'admin'): ?>
                <td style="white-space:nowrap">
                  <button type="button" class="btn btn-sm btn-secondary"
                          onclick="openJatuhTempoModal(<?= (int)$t['id'] ?>, '<?= e(addslashes($t['nama_los'])) ?>', '<?= e($t['periode']) ?>', '<?= e($t['jatuh_tempo']) ?>', '<?= e($t['status']) ?>')"
                          title="Ubah tanggal jatuh tempo atau status tagihan">
                    Ubah Jatuh Tempo
                  </button>
                </td>
                <?php endif; ?>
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

<?php if ($role === 'admin'): ?>
<!-- Modal Dialog Ubah Jatuh Tempo Tagihan -->
<dialog id="modal-jatuh-tempo" style="background:var(--clr-bg-card);color:var(--clr-text);border:1px solid var(--clr-border);border-radius:var(--radius-md);padding:1.5rem;max-width:440px;width:92%;box-shadow:var(--shadow-lg);margin:auto">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem;border-bottom:1px solid var(--clr-border);padding-bottom:0.75rem">
    <h3 style="margin:0;font-size:1.1rem" id="modal-jt-title">Ubah Jatuh Tempo</h3>
    <button type="button" onclick="document.getElementById('modal-jatuh-tempo').close()" class="btn btn-sm btn-secondary" style="padding:2px 8px;border-radius:50%">&times;</button>
  </div>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="ubah_jatuh_tempo">
    <input type="hidden" name="tagihan_id" id="jt_tagihan_id">

    <div class="form-group mb-md">
      <label for="jt_tanggal">Tanggal Jatuh Tempo</label>
      <input type="date" id="jt_tanggal" name="jatuh_tempo" required>
      <span class="text-dim text-sm" style="display:block;margin-top:4px">Jika diisi tanggal yang sudah lewat dan status Belum, relay otomatis OFF dan notifikasi Telegram langsung terkirim.</span>
    </div>

    <div class="form-group mb-lg">
      <label for="jt_status">Status Pembayaran</label>
      <select id="jt_status" name="status">
        <option value="belum">Belum Dibayar</option>
        <option value="lunas">Lunas</option>
      </select>
    </div>

    <div style="display:flex;justify-content:flex-end;gap:0.75rem">
      <button type="button" onclick="document.getElementById('modal-jatuh-tempo').close()" class="btn btn-secondary">Batal</button>
      <button type="submit" class="btn btn-primary">Simpan</button>
    </div>
  </form>
</dialog>

<script>
function openJatuhTempoModal(id, namaLos, periode, jatuhTempo, status) {
  document.getElementById('jt_tagihan_id').value = id;
  document.getElementById('jt_tanggal').value = jatuhTempo;
  document.getElementById('jt_status').value = status || 'belum';
  document.getElementById('modal-jt-title').textContent = 'Ubah Jatuh Tempo - ' + namaLos + ' (' + periode + ')';
  const modal = document.getElementById('modal-jatuh-tempo');
  if (typeof modal.showModal === 'function') {
    modal.showModal();
  } else {
    modal.setAttribute('open', '');
  }
}
</script>
<?php endif; ?>

<script src="assets/js/api.js"></script>
<script src="assets/js/tagihan.js?v=2"></script>
</body>
</html>
