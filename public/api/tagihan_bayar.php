<?php
// ============================================================
// public/api/tagihan_bayar.php – POST: tandai tagihan lunas (admin)
// POST: los_id, tagihan_id, csrf_token
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__, 2) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';
require_once $appDir . '/billing.php';

session_bootstrap();
require_admin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
}

csrf_verify();

$body = file_get_contents('php://input');
$data = json_decode($body, true) ?? $_POST;

$los_id     = (int) ($data['los_id']     ?? 0);
$tagihan_id = (int) ($data['tagihan_id'] ?? 0);

if ($los_id <= 0 || $tagihan_id <= 0) {
    json_out(['ok' => false, 'error' => 'Parameter tidak valid'], 422);
}

// Verifikasi tagihan ada dan milik los_id yang benar
$stmt = db()->prepare(
    "SELECT id, status FROM tagihan WHERE id = ? AND los_id = ? LIMIT 1"
);
$stmt->execute([$tagihan_id, $los_id]);
$tagihan = $stmt->fetch();

if ($tagihan === false) {
    json_out(['ok' => false, 'error' => 'Tagihan tidak ditemukan'], 404);
}

if ($tagihan['status'] === 'lunas') {
    json_out(['ok' => false, 'error' => 'Tagihan sudah lunas'], 400);
}

tandai_lunas($los_id, $tagihan_id);

// Cek apakah masih ada tunggakan setelah pembayaran ini
$masih_tunggakan = punya_tunggakan($los_id);

json_out([
    'ok'               => true,
    'pesan'            => 'Tagihan berhasil ditandai lunas.',
    'masih_tunggakan'  => $masih_tunggakan,
]);
