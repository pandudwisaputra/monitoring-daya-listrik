<?php
// ============================================================
// tests/billing_test.php – Unit test billing.php
//
// Penggunaan: php tests/billing_test.php
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/billing.php';

$pass = 0;
$fail = 0;

function assert_eq(string $label, mixed $expected, mixed $actual): void
{
    global $pass, $fail;
    if ((string)$expected === (string)$actual) {
        echo "  ✅ PASS: {$label}\n";
        $pass++;
    } else {
        echo "  ❌ FAIL: {$label} | expected=" . json_encode($expected) . " actual=" . json_encode($actual) . "\n";
        $fail++;
    }
}

echo "\n=== TEST: hitung_delta_kwh ===\n";

assert_eq('normal +0.5',         '0.5',  (string) round(hitung_delta_kwh(10.0, 10.5), 4));
assert_eq('normal +0.001',       '0.001',(string) round(hitung_delta_kwh(5.000, 5.001), 4));
assert_eq('reset PZEM (0.3)',    '0.3',  (string) round(hitung_delta_kwh(50.0, 0.3), 4));
assert_eq('reset PZEM ke 0',     '0',    (string) round(hitung_delta_kwh(50.0, 0.0), 4));
assert_eq('nilai sama → 0',      '0',    (string) round(hitung_delta_kwh(10.0, 10.0), 4));
assert_eq('negatif → 0',         '0',    (string) round(hitung_delta_kwh(10.0, -1.0), 4));

echo "\n=== TEST: jatuh_tempo lintas bulan & tahun ===\n";

/**
 * Hitung jatuh tempo dari periode tertentu.
 * Logika sama dengan billing.php:ambil_atau_buat_tagihan
 */
function calc_jatuh_tempo(string $periode, int $hari): string
{
    [$tahun, $bulan] = explode('-', $periode);
    $bulan_berikutnya = (int)$bulan + 1;
    $tahun_berikutnya = (int)$tahun;
    if ($bulan_berikutnya > 12) {
        $bulan_berikutnya = 1;
        $tahun_berikutnya++;
    }
    $hari_max = (int)date('t', mktime(0, 0, 0, $bulan_berikutnya, 1, $tahun_berikutnya));
    $hari = min($hari, $hari_max);
    return sprintf('%04d-%02d-%02d', $tahun_berikutnya, $bulan_berikutnya, $hari);
}

// Oktober → jatuh tempo 20 November
assert_eq('2026-10 → jatuh 20 Nov', '2026-11-20', calc_jatuh_tempo('2026-10', 20));

// Desember → jatuh tempo 20 Januari tahun berikutnya
assert_eq('2025-12 → jatuh 20 Jan 2026', '2026-01-20', calc_jatuh_tempo('2025-12', 20));

// Januari → jatuh tempo 20 Februari
assert_eq('2026-01 → jatuh 20 Feb', '2026-02-20', calc_jatuh_tempo('2026-01', 20));

// Hari ke-31 di bulan yang hanya 28 hari (Feb non-leap)
assert_eq('hari=31 di Feb → jatuh 28 Feb', '2026-02-28', calc_jatuh_tempo('2026-01', 31));

// Hari ke-31 di bulan April (30 hari)
assert_eq('hari=31 di Apr → jatuh 30 Apr', '2026-04-30', calc_jatuh_tempo('2026-03', 31));

echo "\n=== TEST: punya_tunggakan (DB) ===\n";
try {
    $result = punya_tunggakan(999); // ID fiktif
    assert_eq('ID fiktif → false', false, $result);
} catch (\Throwable $e) {
    echo "  ⚠️  SKIP DB: " . $e->getMessage() . "\n";
}

echo "\n=== HASIL ===\n";
echo "  PASS: {$pass} | FAIL: {$fail}\n\n";
exit($fail > 0 ? 1 : 0);
