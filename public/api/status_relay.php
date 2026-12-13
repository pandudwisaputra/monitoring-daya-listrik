<?php
// ============================================================
// public/api/status_relay.php – GET: polling status relay (ESP32)
// GET ?device_id=LOS-01  +  Header X-API-Key
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__, 2) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/billing.php';

header('Content-Type: application/json; charset=utf-8');

// Hanya GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$api_key   = $_SERVER['HTTP_X_API_KEY'] ?? '';
$device_id = trim($_GET['device_id'] ?? '');

if (empty($api_key) || empty($device_id)) {
    json_out(['ok' => false, 'error' => 'Unauthorized'], 401);
}

$stmt = db()->prepare(
    'SELECT id, relay_state, mode, perintah_manual, overload_latched, setpoint_arus
     FROM los
     WHERE device_id = ? AND api_key = ? AND aktif = 1
     LIMIT 1'
);
$stmt->execute([$device_id, $api_key]);
$los = $stmt->fetch();

if ($los === false) {
    json_out(['ok' => false, 'error' => 'Unauthorized'], 401);
}

// Tentukan perintah relay konsisten dengan rules.php:tentukan_relay()
// Prioritas: tunggakan -> overload_latched -> mode manual -> otomatis ON
$los_id = (int) $los['id'];
if (punya_tunggakan($los_id)) {
    $perintah = 'OFF';
} elseif ((int) $los['overload_latched'] === 1) {
    $perintah = 'OFF';
} elseif ($los['mode'] === 'manual') {
    $perintah = strtoupper((string) ($los['perintah_manual'] ?? 'ON'));
} else {
    $perintah = 'ON';
}

$interval = (int) setting('interval_kirim_detik', 5);

json_out([
    'ok'               => true,
    'relay'            => $perintah,
    'setpoint'         => (float) $los['setpoint_arus'],
    'interval'         => $interval,
    'overload_latched' => ((int) $los['overload_latched'] === 1),
]);
