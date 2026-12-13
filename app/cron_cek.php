<?php
// ============================================================
// app/cron_cek.php – Cron job pengecekan tunggakan & status relay
//
// Dijalankan secara periodik (misal tiap jam):
//   php app/cron_cek.php
//
// Berfungsi mengevaluasi tunggakan jatuh tempo untuk semua los aktif,
// mematikan relay dan mengirim notifikasi bila ada keterlambatan bayar,
// bahkan saat perangkat ESP32 sedang offline/idle.
// ============================================================

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "Hanya dapat dijalankan via CLI.\n";
    exit(1);
}

$appDir = __DIR__;
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/billing.php';
require_once $appDir . '/rules.php';

echo "[" . date('Y-m-d H:i:s') . "] Memulai pengecekan berkala tagihan & status relay...\n";

try {
    $pdo = db();
    $stmt = $pdo->query('SELECT * FROM los WHERE aktif = 1 ORDER BY id ASC');
    $semua_los = $stmt->fetchAll();
} catch (\Throwable $e) {
    echo "[ERROR] Gagal membaca data los: " . $e->getMessage() . "\n";
    exit(1);
}

$total_dicek   = count($semua_los);
$total_tenggat = 0;
$total_diubah  = 0;

foreach ($semua_los as $los) {
    $los_id   = (int) $los['id'];
    $nama_los = $los['nama_los'];

    // Update tagihan bulan berjalan terlebih dahulu
    hitung_biaya($los_id, date('Y-m-d'));

    $ada_tunggakan = punya_tunggakan($los_id);
    if ($ada_tunggakan) {
        $total_tenggat++;
    }

    // Ambil pembacaan terakhir dari pengukuran
    $stmt_ukur = $pdo->prepare('SELECT arus, tegangan, daya FROM pengukuran WHERE los_id = ? ORDER BY waktu DESC LIMIT 1');
    $stmt_ukur->execute([$los_id]);
    $ukur_terakhir = $stmt_ukur->fetch();
    $arus_terakhir     = $ukur_terakhir ? (float) $ukur_terakhir['arus'] : 0.0;
    $tegangan_terakhir = $ukur_terakhir ? (float) $ukur_terakhir['tegangan'] : 0.0;
    $daya_terakhir     = $ukur_terakhir ? (float) $ukur_terakhir['daya'] : 0.0;

    // Evaluasi aturan relay
    $keputusan = tentukan_relay($los, $arus_terakhir, $ada_tunggakan, $tegangan_terakhir, $daya_terakhir);

    echo sprintf(
        "  - Los #%d (%s): Arus=%.2fA, Tunggakan=%s -> Perintah=%s (%s)\n",
        $los_id,
        $nama_los,
        $arus_terakhir,
        $ada_tunggakan ? 'YA' : 'TIDAK',
        $keputusan['perintah'],
        $keputusan['alasan']
    );
}

echo "[" . date('Y-m-d H:i:s') . "] Selesai. Total los: {$total_dicek}, Menunggak: {$total_tenggat}.\n";
exit(0);
