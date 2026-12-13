<?php
// ============================================================
// public/api/live.php – Snapshot data terbaru semua los
// GET  (session required)
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__, 2) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

session_bootstrap();
require_login();

header('Content-Type: application/json; charset=utf-8');

$pdo     = db();
$role    = current_role();
$user_los = (int) ($_SESSION['los_id'] ?? 0);

$offline_timeout = (int) setting('offline_timeout_detik', 30);
$periode = date('Y-m');

// -------------------------------------------------------
// Ambil semua los (pedagang hanya melihat losnya)
// -------------------------------------------------------
if ($role === 'admin') {
    $stmt = $pdo->prepare('SELECT * FROM los WHERE aktif = 1 ORDER BY id');
    $stmt->execute();
} else {
    $stmt = $pdo->prepare('SELECT * FROM los WHERE id = ? AND aktif = 1');
    $stmt->execute([$user_los]);
}
$los_list = $stmt->fetchAll();

$result = [];

foreach ($los_list as $los) {
    $los_id = (int) $los['id'];

    // Pengukuran terakhir
    $ukur = $pdo->prepare(
        'SELECT tegangan, arus, daya, energi_kwh, waktu
         FROM pengukuran WHERE los_id = ? ORDER BY waktu DESC LIMIT 1'
    );
    $ukur->execute([$los_id]);
    $last_ukur = $ukur->fetch() ?: [];

    // Tagihan bulan berjalan
    $t = $pdo->prepare(
        "SELECT kwh_terpakai, biaya, status, jatuh_tempo
         FROM tagihan WHERE los_id = ? AND periode = ? LIMIT 1"
    );
    $t->execute([$los_id, $periode]);
    $tagihan = $t->fetch() ?: ['kwh_terpakai' => 0, 'biaya' => 0, 'status' => 'belum', 'jatuh_tempo' => null];

    // Status online/offline berdasar last_seen
    $online = false;
    if (!empty($los['last_seen'])) {
        $diff = time() - strtotime($los['last_seen']);
        $online = ($diff <= $offline_timeout);
    }

    // Tegangan abnormal (di luar 180-250 V)
    $tegangan = isset($last_ukur['tegangan']) ? (float) $last_ukur['tegangan'] : null;
    $tegangan_abnormal = ($tegangan !== null && ($tegangan < 180 || $tegangan > 250));

    $result[] = [
        'id'                => $los_id,
        'nama_los'          => $los['nama_los'],
        'nama_pedagang'     => $los['nama_pedagang'],
        'device_id'         => $los['device_id'],
        'tegangan'          => $tegangan,
        'arus'              => isset($last_ukur['arus'])     ? (float) $last_ukur['arus']     : null,
        'daya'              => isset($last_ukur['daya'])     ? (float) $last_ukur['daya']     : null,
        'energi_kwh'        => isset($last_ukur['energi_kwh']) ? (float) $last_ukur['energi_kwh'] : null,
        'kwh_bulan_ini'     => (float) $tagihan['kwh_terpakai'],
        'biaya_berjalan'    => (float) $tagihan['biaya'],
        'relay_state'       => $los['relay_state'],
        'mode'              => $los['mode'],
        'overload_latched'  => (bool) $los['overload_latched'],
        'setpoint_arus'     => (float) $los['setpoint_arus'],
        'status_bayar'      => $tagihan['status'],
        'jatuh_tempo'       => $tagihan['jatuh_tempo'],
        'online'            => $online,
        'last_seen'         => $los['last_seen'],
        'tegangan_abnormal' => $tegangan_abnormal,
    ];
}

// -------------------------------------------------------
// 10 notifikasi terakhir
// -------------------------------------------------------
if ($role === 'admin') {
    $notif_stmt = $pdo->prepare(
        'SELECT n.*, l.nama_los FROM notifikasi n
         JOIN los l ON l.id = n.los_id
         ORDER BY n.waktu DESC LIMIT 10'
    );
    $notif_stmt->execute();
} else {
    $notif_stmt = $pdo->prepare(
        'SELECT n.*, l.nama_los FROM notifikasi n
         JOIN los l ON l.id = n.los_id
         WHERE n.los_id = ?
         ORDER BY n.waktu DESC LIMIT 10'
    );
    $notif_stmt->execute([$user_los]);
}
$notifikasi = $notif_stmt->fetchAll();

json_out([
    'ok'         => true,
    'los'        => $result,
    'notifikasi' => $notifikasi,
    'ts'         => date('Y-m-d H:i:s'),
]);
