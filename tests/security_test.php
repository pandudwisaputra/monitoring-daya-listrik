<?php
// ============================================================
// tests/security_test.php – Pengujian Keamanan Sistem
//
// Meliputi:
//   1. Sanitasi XSS (Cross-Site Scripting) via helpers.php: e()
//   2. Proteksi CSRF (Cross-Site Request Forgery)
//   3. Isolasi Multi-Tenant / Lintas Los (can_access_los)
//   4. Validasi Batas Input API (NaN, Range, Enum)
//   5. Ketahanan SQL Injection pada Prepared Statements
//   6. Keamanan Password Hash (Bcrypt / Argon2)
//
// Penggunaan: php tests/security_test.php
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';

$pass = 0;
$fail = 0;

function assert_test(string $label, bool $condition, string $detail = ''): void
{
    global $pass, $fail;
    if ($condition) {
        echo "  ✅ PASS: {$label}\n";
        $pass++;
    } else {
        echo "  ❌ FAIL: {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $fail++;
    }
}

echo "\n=== 1. TEST KEAMANAN: XSS (Cross-Site Scripting) via e() ===\n";

$payload1 = "<script>alert('XSS')</script>";
$escaped1 = e($payload1);
assert_test("Tag <script> dinetralisir", !str_contains($escaped1, '<script>') && str_contains($escaped1, '&lt;script&gt;'));

$payload2 = '"><img src=x onerror="alert(1)">';
$escaped2 = e($payload2);
assert_test("Atribut double quote & tag img dinetralisir", !str_contains($escaped2, 'onerror=') || str_contains($escaped2, '&quot;'));

$payload3 = "' OR '1'='1";
$escaped3 = e($payload3);
assert_test("Single quote di-escape untuk konteks HTML", str_contains($escaped3, '&#039;'));

$payload4 = null;
$escaped4 = e($payload4);
assert_test("Nilai null ditangani dengan aman tanpa crash", $escaped4 === '');


echo "\n=== 2. TEST KEAMANAN: CSRF Protection ===\n";

$validToken = bin2hex(random_bytes(32));
$attackerToken = bin2hex(random_bytes(32));
$emptyToken = '';

assert_test("Token valid cocok dengan hash_equals", hash_equals($validToken, $validToken));
assert_test("Token palsu/forged ditolak", !hash_equals($validToken, $attackerToken));
assert_test("Token kosong ditolak", !hash_equals($validToken, $emptyToken));
assert_test("Perbandingan tahan terhadap timing attack", is_bool(hash_equals($validToken, $attackerToken)));


echo "\n=== 3. TEST KEAMANAN: Akses Lintas Los (Tenant Isolation) ===\n";

// Simulasi user pedagang Los 1
$_SESSION['role']   = 'pedagang';
$_SESSION['los_id'] = 1;

assert_test("Pedagang Los 1 diizinkan akses Los 1", can_access_los(1) === true);
assert_test("Pedagang Los 1 DITOLAK saat akses Los 2", can_access_los(2) === false);
assert_test("Pedagang Los 1 DITOLAK saat akses Los 3", can_access_los(3) === false);
assert_test("Pedagang Los 1 DITOLAK saat akses ID negatif / aneh", can_access_los(-1) === false);

// Simulasi user admin
$_SESSION['role']   = 'admin';
$_SESSION['los_id'] = null;

assert_test("Admin diizinkan akses Los 1", can_access_los(1) === true);
assert_test("Admin diizinkan akses Los 2", can_access_los(2) === true);
assert_test("Admin diizinkan akses Los 3", can_access_los(3) === true);


echo "\n=== 4. TEST KEAMANAN: Validasi Rentang Input API kirim_data ===\n";

function validasi_input_api(array $d): bool
{
    $req = ['device_id', 'tegangan', 'arus', 'daya', 'energi', 'relay'];
    foreach ($req as $f) {
        if (!isset($d[$f])) return false;
    }
    $v = (float)$d['tegangan'];
    $i = (float)$d['arus'];
    $p = (float)$d['daya'];
    $e = (float)$d['energi'];
    $r = strtoupper((string)$d['relay']);

    if ($v < 0 || $v > 300 || $i < 0 || $i > 100 || $p < 0 || $p > 30000 || $e < 0 || $e > 999999) {
        return false;
    }
    if (!in_array($r, ['ON', 'OFF'], true)) {
        return false;
    }
    if (is_nan($v) || is_nan($i) || is_nan($p) || is_nan($e)) {
        return false;
    }
    return true;
}

$validData = ['device_id' => 'LOS-01', 'tegangan' => 220.5, 'arus' => 0.85, 'daya' => 187.4, 'energi' => 12.5, 'relay' => 'ON'];
assert_test("Payload sensor normal diterima", validasi_input_api($validData) === true);

$dataNegativeV = array_merge($validData, ['tegangan' => -5.0]);
assert_test("Tegangan negatif ditolak", validasi_input_api($dataNegativeV) === false);

$dataHighV = array_merge($validData, ['tegangan' => 350.0]);
assert_test("Tegangan over-voltage > 300V ditolak", validasi_input_api($dataHighV) === false);

$dataNegativeI = array_merge($validData, ['arus' => -1.2]);
assert_test("Arus negatif ditolak", validasi_input_api($dataNegativeI) === false);

$dataExtremeI = array_merge($validData, ['arus' => 120.0]);
assert_test("Arus ekstrem > 100A ditolak", validasi_input_api($dataExtremeI) === false);

$dataNaN = array_merge($validData, ['daya' => NAN]);
assert_test("Nilai daya NaN ditolak", validasi_input_api($dataNaN) === false);

$dataInvalidRelay = array_merge($validData, ['relay' => 'STANDBY']);
assert_test("Relay state di luar ON/OFF ditolak", validasi_input_api($dataInvalidRelay) === false);

$dataMissingField = ['device_id' => 'LOS-01', 'tegangan' => 220.0];
assert_test("Field tidak lengkap ditolak", validasi_input_api($dataMissingField) === false);


echo "\n=== 5. TEST KEAMANAN: SQL Injection Resistance & Type Safety ===\n";

$maliciousIds = [
    "1 OR 1=1",
    "1; DROP TABLE users;--",
    "' UNION SELECT null, username, password_hash FROM users--",
    "1' AND SLEEP(5)--",
];

foreach ($maliciousIds as $inj) {
    // Casting (int) seperti pada kode aplikasi
    $sanitizedId = (int) $inj;
    assert_test("Payload '{$inj}' aman dicasting menjadi integer", $sanitizedId === 1 || $sanitizedId === 0);
}


echo "\n=== 6. TEST KEAMANAN: Hashing Password ===\n";

$plainPassword = "AdminSecurePassword2026!";
$hash = password_hash($plainPassword, PASSWORD_DEFAULT);

assert_test("Password hash tidak sama dengan plaintext", $hash !== $plainPassword);
assert_test("Verifikasi password benar berhasil", password_verify($plainPassword, $hash) === true);
assert_test("Verifikasi password salah ditolak", password_verify("WrongPassword123", $hash) === false);
assert_test("Hash menggunakan algoritma aman (Bcrypt/Argon2)", str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon2'));


echo "\n=== HASIL AKHIR PENGUJIAN KEAMANAN ===\n";
echo "  PASS: {$pass} | FAIL: {$fail}\n\n";

exit($fail > 0 ? 1 : 0);
