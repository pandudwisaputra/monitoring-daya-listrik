<?php
// ============================================================
// public/api/kirim_data.php – POST endpoint dari ESP32
// POST: header X-API-Key + JSON body
// ============================================================

declare(strict_types=1);

// Bootstrap
$appDir = dirname(__DIR__, 2) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/billing.php';
require_once $appDir . '/rules.php';      // rules.php sudah require telegram.php

header('Content-Type: application/json; charset=utf-8');

// -------------------------------------------------------
// 1. Hanya terima POST
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
}

// -------------------------------------------------------
// 2. Ambil API Key dari header
// -------------------------------------------------------
$api_key = $_SERVER['HTTP_X_API_KEY'] ?? '';
if (empty($api_key)) {
    json_out(['ok' => false, 'error' => 'Unauthorized'], 401);
}

// -------------------------------------------------------
// 3. Parse body (JSON atau form)
// -------------------------------------------------------
$body = file_get_contents('php://input');
$data = json_decode($body, true);
if ($data === null) {
    // Coba form POST
    $data = $_POST;
}

// -------------------------------------------------------
// 4. Validasi field wajib
// -------------------------------------------------------
$required = ['device_id', 'tegangan', 'arus', 'daya', 'energi', 'relay'];
foreach ($required as $field) {
    if (!isset($data[$field])) {
        json_out(['ok' => false, 'error' => "Field '{$field}' wajib ada"], 422);
    }
}

$device_id = (string) $data['device_id'];
$tegangan  = (float)  $data['tegangan'];
$arus      = (float)  $data['arus'];
$daya      = (float)  $data['daya'];
$energi    = (float)  $data['energi'];
$relay_esp    = strtoupper((string) $data['relay']); // 'ON' | 'OFF'
$overload_esp = !empty($data['overload']);

// Validasi rentang angka (NaN / out-of-range → tolak)
if (
    $tegangan < 0   || $tegangan > 300  ||
    $arus     < 0   || $arus     > 100  ||
    $daya     < 0   || $daya     > 30000 ||
    $energi   < 0   || $energi   > 999999 ||
    !in_array($relay_esp, ['ON', 'OFF'], true) ||
    is_nan($tegangan) || is_nan($arus) || is_nan($daya) || is_nan($energi)
) {
    json_out(['ok' => false, 'error' => 'Data di luar rentang yang valid'], 422);
}

// -------------------------------------------------------
// 5. Validasi API Key & device_id di database
// -------------------------------------------------------
$pdo = db();
$stmt = $pdo->prepare(
    'SELECT * FROM los WHERE device_id = ? AND api_key = ? AND aktif = 1 LIMIT 1'
);
$stmt->execute([$device_id, $api_key]);
$los = $stmt->fetch();

if ($los === false) {
    json_out(['ok' => false, 'error' => 'Unauthorized'], 401);
}

$los_id = (int) $los['id'];

// -------------------------------------------------------
// 6. Hitung delta_kwh (tahan reset PZEM)
// -------------------------------------------------------
$stmt_prev = $pdo->prepare(
    'SELECT energi_kwh FROM pengukuran WHERE los_id = ? ORDER BY waktu DESC LIMIT 1'
);
$stmt_prev->execute([$los_id]);
$prev_row  = $stmt_prev->fetch();
$prev_kwh  = $prev_row ? (float) $prev_row['energi_kwh'] : 0.0;
$delta_kwh = hitung_delta_kwh($prev_kwh, $energi);

// -------------------------------------------------------
// 7. Insert ke tabel pengukuran
// -------------------------------------------------------
$ins_ukur = $pdo->prepare(
    'INSERT INTO pengukuran (los_id, waktu, tegangan, arus, daya, energi_kwh, delta_kwh)
     VALUES (?, NOW(), ?, ?, ?, ?, ?)'
);
$ins_ukur->execute([$los_id, $tegangan, $arus, $daya, $energi, $delta_kwh]);

// -------------------------------------------------------
// 8. Update los.last_seen & relay_state; cari log_kontrol terbuka
// -------------------------------------------------------
$relay_sebelumnya = $los['relay_state'];

$upd_los = $pdo->prepare(
    'UPDATE los SET last_seen = NOW(), relay_state = ? WHERE id = ?'
);
$upd_los->execute([$relay_esp, $los_id]);

// Jika relay_state berubah → isi ack_at & respon_ms pada log_kontrol terbuka
if ($relay_sebelumnya !== $relay_esp) {
    $upd_log = $pdo->prepare(
        "UPDATE log_kontrol
         SET ack_at     = NOW(3),
             respon_ms  = TIMESTAMPDIFF(MICROSECOND, perintah_at, NOW(3)) DIV 1000
         WHERE los_id   = ?
           AND aksi     = ?
           AND ack_at  IS NULL
         ORDER BY perintah_at DESC
         LIMIT 1"
    );
    $upd_log->execute([$los_id, $relay_esp]);
}

// -------------------------------------------------------
// 9. Update tagihan bulan berjalan
// -------------------------------------------------------
$periode = date('Y-m');
hitung_biaya($los_id, $periode);

// -------------------------------------------------------
// 10. Tentukan perintah relay
// -------------------------------------------------------
// Reload los setelah update
$stmt_los = $pdo->prepare('SELECT * FROM los WHERE id = ? LIMIT 1');
$stmt_los->execute([$los_id]);
$los = $stmt_los->fetch();

$ada_tunggakan = punya_tunggakan($los_id);
$keputusan     = tentukan_relay($los, $arus, $ada_tunggakan, $tegangan, $daya, $overload_esp);

// -------------------------------------------------------
// 11. Kirim respons
// -------------------------------------------------------
$interval         = (int) setting('interval_kirim_detik', 5);
$setpoint         = (float) $los['setpoint_arus'];
$overload_latched = ($keputusan['alasan'] === 'overload' || (int) $los['overload_latched'] === 1);

json_out([
    'ok'               => true,
    'relay'            => $keputusan['perintah'],
    'alasan'           => $keputusan['alasan'],
    'setpoint'         => $setpoint,
    'interval'         => $interval,
    'overload_latched' => $overload_latched,
]);
