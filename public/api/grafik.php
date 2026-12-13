<?php
// ============================================================
// public/api/grafik.php – Data daya 24 jam (bucket 5 menit)
// GET ?los_id=1&jam=24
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

$los_id = (int) ($_GET['los_id'] ?? 0);
$dari   = trim($_GET['dari'] ?? '');
$sampai = trim($_GET['sampai'] ?? '');
$jam    = min(max((int) ($_GET['jam'] ?? 24), 1), 720); // 1–720 jam

if ($los_id <= 0) {
    json_out(['ok' => false, 'error' => 'los_id tidak valid'], 422);
}

// Role guard
if (!can_access_los($los_id)) {
    json_out(['ok' => false, 'error' => 'Akses ditolak'], 403);
}

$isDateRange = false;
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
    $isDateRange = true;
}

if ($isDateRange) {
    $timeDari   = strtotime($dari);
    $timeSampai = strtotime($sampai);
    $diffDays   = max(0, ($timeSampai - $timeDari) / 86400);

    // Jika rentang lebih dari 2 hari, kelompokkan per 1 jam agar data grafik proporsional
    if ($diffDays > 2) {
        $groupExpr = "DATE_FORMAT(waktu, '%Y-%m-%d %H:00:00')";
    } else {
        $groupExpr = "DATE_FORMAT(DATE_SUB(waktu, INTERVAL MOD(MINUTE(waktu), 5) MINUTE), '%Y-%m-%d %H:%i:00')";
    }

    $stmt = db()->prepare(
        "SELECT
            {$groupExpr} AS bucket,
            ROUND(AVG(daya), 2)     AS avg_daya,
            ROUND(AVG(tegangan), 2) AS avg_tegangan,
            ROUND(AVG(arus), 4)     AS avg_arus,
            COUNT(*)                AS n
         FROM pengukuran
         WHERE los_id = ?
           AND waktu >= ?
           AND waktu <= ?
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $stmt->execute([$los_id, $dari . ' 00:00:00', $sampai . ' 23:59:59']);
    $rows = $stmt->fetchAll();
} else {
    // Default bucket per 5 menit: rata-rata daya dalam interval jam terakhir
    $stmt = db()->prepare(
        "SELECT
            DATE_FORMAT(
                DATE_SUB(waktu, INTERVAL MOD(MINUTE(waktu), 5) MINUTE),
                '%Y-%m-%d %H:%i:00'
            ) AS bucket,
            ROUND(AVG(daya), 2)     AS avg_daya,
            ROUND(AVG(tegangan), 2) AS avg_tegangan,
            ROUND(AVG(arus), 4)     AS avg_arus,
            COUNT(*)                AS n
         FROM pengukuran
         WHERE los_id = ?
           AND waktu >= DATE_SUB(NOW(), INTERVAL ? HOUR)
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $stmt->execute([$los_id, $jam]);
    $rows = $stmt->fetchAll();
}

json_out([
    'ok'   => true,
    'data' => $rows,
    'jam'  => $jam,
]);
