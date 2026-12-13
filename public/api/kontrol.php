<?php
// ============================================================
// public/api/kontrol.php – POST: kontrol relay dari web (admin)
// POST body (JSON atau form): aksi, los_id, csrf_token
// Aksi: 'on' | 'off' | 'mode_otomatis' | 'reset_overload'
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__, 2) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';
require_once $appDir . '/rules.php';

session_bootstrap();
require_admin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
}

csrf_verify();

// Support JSON body
$body = file_get_contents('php://input');
$data = json_decode($body, true) ?? $_POST;

$los_id = (int) ($data['los_id'] ?? 0);
$aksi   = strtolower(trim($data['aksi'] ?? ''));

if ($los_id <= 0 || !in_array($aksi, ['on', 'off', 'mode_otomatis', 'reset_overload'], true)) {
    json_out(['ok' => false, 'error' => 'Parameter tidak valid'], 422);
}

$pdo     = db();
$user_id = current_user_id();

// Ambil los
$stmt = $pdo->prepare('SELECT * FROM los WHERE id = ? AND aktif = 1 LIMIT 1');
$stmt->execute([$los_id]);
$los = $stmt->fetch();
if ($los === false) {
    json_out(['ok' => false, 'error' => 'Los tidak ditemukan'], 404);
}

switch ($aksi) {
    case 'on':
    case 'off':
        $perintah = strtoupper($aksi);
        // Update mode manual dan perintah
        $pdo->prepare(
            "UPDATE los SET mode = 'manual', perintah_manual = ? WHERE id = ?"
        )->execute([$perintah, $los_id]);

        // Catat log_kontrol
        $pdo->prepare(
            'INSERT INTO log_kontrol (los_id, aksi, sumber, user_id, perintah_at)
             VALUES (?, ?, \'manual\', ?, ?)'
        )->execute([$los_id, $perintah, $user_id, now_ms()]);

        json_out(['ok' => true, 'pesan' => "Perintah {$perintah} dikirim"]);
        break;

    case 'mode_otomatis':
        $pdo->prepare(
            "UPDATE los SET mode = 'otomatis' WHERE id = ?"
        )->execute([$los_id]);

        json_out(['ok' => true, 'pesan' => 'Mode otomatis diaktifkan']);
        break;

    case 'reset_overload':
        reset_overload($los_id, $user_id);
        json_out(['ok' => true, 'pesan' => 'Overload direset, relay akan ON otomatis']);
        break;
}
