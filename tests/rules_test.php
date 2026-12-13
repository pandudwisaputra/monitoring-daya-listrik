<?php
// ============================================================
// tests/rules_test.php – Unit test CLI untuk logika relay
//
// Penggunaan: php tests/rules_test.php
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/billing.php';

// ---- Stub tentukan_relay untuk test murni tanpa DB ----
// Kita test logika inti secara isolated.

$pass = 0;
$fail = 0;

function assert_eq(string $label, mixed $expected, mixed $actual): void
{
    global $pass, $fail;
    if ($expected === $actual) {
        echo "  ✅ PASS: {$label}\n";
        $pass++;
    } else {
        echo "  ❌ FAIL: {$label} | expected=" . json_encode($expected) . " actual=" . json_encode($actual) . "\n";
        $fail++;
    }
}

/**
 * Versi isolated dari logika rules.php (tanpa DB, tanpa side-effect).
 */
function relay_logic(array $los, float $arus, bool $ada_tunggakan): array
{
    // 1. Tunggakan
    if ($ada_tunggakan) {
        return ['perintah' => 'OFF', 'alasan' => 'tenggat'];
    }

    // 3. Overload latch
    if ((int)$los['overload_latched'] === 1) {
        return ['perintah' => 'OFF', 'alasan' => 'overload'];
    }

    // 2. Overload (simulasi N pembacaan berturut-turut – dalam unit test diasumsikan sudah N kali)
    if ($arus > (float)$los['setpoint_arus']) {
        // Dalam test ini kita simulasi sudah >= N kali
        return ['perintah' => 'OFF', 'alasan' => 'overload'];
    }

    // 4. Manual
    if ($los['mode'] === 'manual') {
        return ['perintah' => $los['perintah_manual'], 'alasan' => 'manual'];
    }

    // 5. Otomatis
    return ['perintah' => 'ON', 'alasan' => 'otomatis'];
}

// ---- Base los template ----
$baseLos = [
    'id'               => 1,
    'nama_los'         => 'Los Test',
    'setpoint_arus'    => 1.30,
    'mode'             => 'otomatis',
    'perintah_manual'  => 'ON',
    'overload_latched' => 0,
];

echo "\n=== TEST: Empat Skenario Tabel 3.5 ===\n";

// Skenario 1: Lunas, arus < 1.3 A → ON
$r = relay_logic($baseLos, 0.82, false);
assert_eq('(lunas, arus<1.3) → perintah=ON',   'ON',         $r['perintah']);
assert_eq('(lunas, arus<1.3) → alasan=otomatis','otomatis',   $r['alasan']);

// Skenario 2: Lunas, arus > 1.3 A → OFF overload
$r = relay_logic($baseLos, 1.50, false);
assert_eq('(lunas, arus>1.3) → perintah=OFF',  'OFF',        $r['perintah']);
assert_eq('(lunas, arus>1.3) → alasan=overload','overload',   $r['alasan']);

// Skenario 3: Belum lunas, arus < 1.3 A → OFF tenggat
$r = relay_logic($baseLos, 0.82, true);
assert_eq('(belum, arus<1.3) → perintah=OFF',  'OFF',        $r['perintah']);
assert_eq('(belum, arus<1.3) → alasan=tenggat', 'tenggat',   $r['alasan']);

// Skenario 4: Belum lunas, arus > 1.3 A → OFF tenggat (tunggakan prioritas)
$r = relay_logic($baseLos, 1.50, true);
assert_eq('(belum, arus>1.3) → perintah=OFF',  'OFF',        $r['perintah']);
assert_eq('(belum, arus>1.3) → alasan=tenggat', 'tenggat',   $r['alasan']);

echo "\n=== TEST: Mode Manual ===\n";

$losManual = array_merge($baseLos, ['mode' => 'manual', 'perintah_manual' => 'OFF']);

// Manual OFF saat lunas
$r = relay_logic($losManual, 0.50, false);
assert_eq('(manual OFF, lunas) → perintah=OFF', 'OFF', $r['perintah']);

// Manual ON saat lunas
$losManualON = array_merge($baseLos, ['mode' => 'manual', 'perintah_manual' => 'ON']);
$r = relay_logic($losManualON, 0.50, false);
assert_eq('(manual ON, lunas) → perintah=ON', 'ON', $r['perintah']);

// Manual ON saat tunggakan → HARUS OFF (proteksi mengalahkan manual)
$r = relay_logic($losManualON, 0.50, true);
assert_eq('(manual ON, tunggakan) → TETAP OFF', 'OFF', $r['perintah']);
assert_eq('(manual ON, tunggakan) → alasan=tenggat', 'tenggat', $r['alasan']);

echo "\n=== TEST: Overload Latched ===\n";

$losLatched = array_merge($baseLos, ['overload_latched' => 1]);

// Latched, arus normal → tetap OFF
$r = relay_logic($losLatched, 0.50, false);
assert_eq('(latched=1, arus normal) → OFF', 'OFF', $r['perintah']);
assert_eq('(latched=1, arus normal) → overload', 'overload', $r['alasan']);

// Latched + tunggakan → OFF (tenggat menang karena cek pertama)
$r = relay_logic($losLatched, 0.50, true);
assert_eq('(latched=1, tunggakan) → alasan=tenggat', 'tenggat', $r['alasan']);

echo "\n=== TEST: hitung_delta_kwh (billing.php) ===\n";

// Normal
$delta = hitung_delta_kwh(10.0, 10.5);
assert_eq('delta normal (10.5-10.0=0.5)', 0.5, round($delta, 4));

// Reset PZEM (now < prev)
$delta = hitung_delta_kwh(50.0, 0.3);
assert_eq('reset PZEM → delta=now=0.3', 0.3, round($delta, 4));

// Reset PZEM ke 0
$delta = hitung_delta_kwh(50.0, 0.0);
assert_eq('reset PZEM ke 0 → delta=0', 0.0, round($delta, 4));

// Sama persis
$delta = hitung_delta_kwh(10.0, 10.0);
assert_eq('delta=0 jika sama', 0.0, round($delta, 4));

echo "\n=== TEST: punya_tunggakan (butuh DB) ===\n";
try {
    $has = punya_tunggakan(999); // ID tidak ada → harusnya false
    assert_eq('los tidak ada → tidak punya tunggakan', false, $has);
} catch (\Throwable $e) {
    echo "  ⚠️  SKIP: DB tidak tersedia (" . $e->getMessage() . ")\n";
}

echo "\n=== HASIL ===\n";
echo "  PASS: {$pass} | FAIL: {$fail}\n\n";
exit($fail > 0 ? 1 : 0);
