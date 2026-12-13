<?php
// ============================================================
// tools/simulator.php – CLI simulator 3 ESP32 untuk pengembangan
//
// Penggunaan:
//   php tools/simulator.php [--overload] [--reset-pzem] [--backfill=24h]
//
// HANYA untuk development/demo. Jangan deploy ke server produksi.
// ============================================================

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    die("Jalankan dari CLI: php tools/simulator.php\n");
}

// ---- Parse argumen ----
$overload    = in_array('--overload', $argv, true);
$resetPzem   = in_array('--reset-pzem', $argv, true);
$backfill    = 0;
foreach ($argv as $arg) {
    if (preg_match('/^--backfill[=-](\d+)h$/', $arg, $m)) {
        $backfill = (int) $m[1];
    }
}

// ---- Konfigurasi ----
$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';

$baseUrl = BASE_URL;  // dari config.php

$devices = [
    ['device_id' => 'LOS-01', 'api_key' => '', 'beban' => 'lampu'],
    ['device_id' => 'LOS-02', 'api_key' => '', 'beban' => 'kipas'],
    ['device_id' => 'LOS-03', 'api_key' => '', 'beban' => 'blender'],
];

// Ambil api_key terbaru dari database (mengikuti seed / regenerasi di Pengaturan)
$keyStmt = db()->prepare('SELECT api_key FROM los WHERE device_id = ? LIMIT 1');
foreach ($devices as $i => $dev) {
    $keyStmt->execute([$dev['device_id']]);
    $key = $keyStmt->fetchColumn();
    if ($key === false) {
        fwrite(STDERR, "❌ {$dev['device_id']} tidak ada di tabel los. Impor sql/seed.sql dulu.\n");
        exit(1);
    }
    $devices[$i]['api_key'] = $key;
}

$energyKwh = [0.0, 0.0, 0.0]; // kumulatif per device

// ---- Mode backfill: isi data historis ----
if ($backfill > 0) {
    echo "⏳ Backfill {$backfill} jam data historis...\n";
    $totalMinutes = $backfill * 60;
    $startTime = time() - $totalMinutes * 60;

    foreach ($devices as $idx => $dev) {
        echo "  → {$dev['device_id']}...";
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id FROM los WHERE device_id = ? LIMIT 1');
        $stmt->execute([$dev['device_id']]);
        $los = $stmt->fetch();
        if (!$los) { echo " LOS tidak ditemukan!\n"; continue; }
        $los_id = $los['id'];

        for ($m = 0; $m < $totalMinutes; $m += 5) {
            $ts  = date('Y-m-d H:i:s', $startTime + $m * 60);
            [$v, $a, $w] = randomReading($dev['beban'], false);
            $delta = $w / 1000 * (5/60); // daya × waktu (5 menit dalam jam)
            $energyKwh[$idx] += $delta;

            $pdo->prepare(
                'INSERT IGNORE INTO pengukuran (los_id, waktu, tegangan, arus, daya, energi_kwh, delta_kwh)
                 VALUES (?,?,?,?,?,?,?)'
            )->execute([$los_id, $ts, $v, $a, $w, round($energyKwh[$idx], 3), round($delta, 4)]);

            // Update tagihan
            $periode = date('Y-m', $startTime + $m * 60);
            require_once $appDir . '/helpers.php';
            require_once $appDir . '/billing.php';
            ambil_atau_buat_tagihan($los_id, $periode);
        }
        echo " {$totalMinutes} titik selesai\n";
    }
    echo "✅ Backfill selesai!\n\n";
}

// ---- Mode realtime: polling tiap 5 detik ----
echo "🚀 Simulator berjalan... Ctrl+C untuk berhenti\n";
if ($overload)   echo "⚠️  Mode OVERLOAD aktif untuk LOS-03\n";
if ($resetPzem)  echo "🔄 Reset PZEM aktif untuk LOS-01 di menit ke-5\n";

// Inisialisasi status relay dari database
$relayStates = [];
$rStmt = db()->prepare('SELECT relay_state FROM los WHERE device_id = ? LIMIT 1');
foreach ($devices as $idx => $dev) {
    $rStmt->execute([$dev['device_id']]);
    $st = $rStmt->fetchColumn();
    $relayStates[$idx] = ($st === 'OFF') ? 'OFF' : 'ON';
}

$iteration = 0;
while (true) {
    $iteration++;
    echo "\n--- Iterasi #{$iteration} " . date('H:i:s') . " ---\n";

    foreach ($devices as $idx => $dev) {
        $forceOverload = $overload && $dev['device_id'] === 'LOS-03';
        $forceReset    = $resetPzem && $dev['device_id'] === 'LOS-01' && $iteration === 12;

        $currentRelay = $relayStates[$idx] ?? 'ON';

        if ($currentRelay === 'OFF') {
            $v = 220 + mt_rand(-3, 3);
            $a = 0.0;
            $w = 0.0;
        } else {
            [$v, $a, $w] = randomReading($dev['beban'], $forceOverload);
        }

        $delta = $w / 1000 * (5/3600); // W × 5 detik dalam jam
        if ($forceReset) {
            $energyKwh[$idx] = 0.0; // simulasi reset PZEM
            echo "  ⚡ {$dev['device_id']}: PZEM RESET!\n";
        } else {
            $energyKwh[$idx] += $delta;
        }

        $payload = json_encode([
            'device_id' => $dev['device_id'],
            'tegangan'  => round($v, 1),
            'arus'      => round($a, 3),
            'daya'      => round($w, 1),
            'energi'    => round($energyKwh[$idx], 3),
            'relay'     => $currentRelay,
        ]);

        $ch = curl_init($baseUrl . '/api/kirim_data.php');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-API-Key: ' . $dev['api_key'],
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($resp, true);
        $relayCmd = $data['relay'] ?? $currentRelay;
        $alasan   = $data['alasan'] ?? '';

        // Terapkan perintah relay dari server untuk iterasi selanjutnya
        if (in_array($relayCmd, ['ON', 'OFF'], true)) {
            $relayStates[$idx] = $relayCmd;
        }

        echo "  {$dev['device_id']}: State={$currentRelay} V={$v} A={$a} W={$w} → Cmd={$relayCmd} ({$alasan}) HTTP={$code}\n";
    }

    sleep(5);
}

// ============================================================
function randomReading(string $beban, bool $overload): array
{
    if ($overload) {
        $v = 220 + mt_rand(-5, 5);
        $a = 1.5 + mt_rand(0, 30) / 100; // > 1.3 A
        $w = $v * $a * 0.9;
        return [$v, $a, $w];
    }
    return match($beban) {
        'lampu'   => [220 + mt_rand(-5,5), 0.18 + mt_rand(-2,2)/100, 38 + mt_rand(-3,3)],
        'kipas'   => [220 + mt_rand(-5,5), 0.38 + mt_rand(-3,3)/100, 80 + mt_rand(-5,5)],
        'blender' => [220 + mt_rand(-5,5), 0.95 + mt_rand(-5,5)/100, 200 + mt_rand(-10,10)],
        default   => [220.0, 0.5, 100.0],
    };
}
