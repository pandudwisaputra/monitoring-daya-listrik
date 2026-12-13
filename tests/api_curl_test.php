<?php
// ============================================================
// tests/api_curl_test.php – Integrasi Pengujian API via cURL
//
// Menguji endpoint API via HTTP nyata:
//   1. POST /api/kirim_data.php tanpa header X-API-Key → 401 Unauthorized
//   2. POST /api/kirim_data.php dengan X-API-Key salah → 401 Unauthorized
//   3. GET  /api/kirim_data.php (Wrong Method) → 405 Method Not Allowed
//   4. POST /api/kirim_data.php data tidak valid / field hilang → 422 Unprocessable Entity
//   5. GET  /api/status_relay.php tanpa device_id / key → 401 Unauthorized
//   6. POST /api/status_relay.php (Wrong Method) → 405 Method Not Allowed
//
// Penggunaan: php tests/api_curl_test.php
// ============================================================

declare(strict_types=1);

$port = 8899;
$host = "127.0.0.1:{$port}";
$publicDir = dirname(__DIR__) . '/public';

echo "Memulai server lokal sementara pada http://{$host}...\n";

// Start background PHP server (array command = tanpa shell wrapper,
// sehingga proc_terminate benar-benar mematikan proses php di Windows)
$nul = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$cmd = [PHP_BINARY, '-S', $host, '-t', $publicDir];
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $nul, 'w'],
    2 => ['file', $nul, 'w'],
];

$process = proc_open($cmd, $descriptors, $pipes);
if (!is_resource($process)) {
    echo "❌ Gagal menjalankan server lokal PHP.\n";
    exit(1);
}

// Tunggu server siap (maks 5 detik)
$ready = false;
for ($i = 0; $i < 50; $i++) {
    $s = @fsockopen('127.0.0.1', $port, $en, $es, 0.1);
    if ($s) { fclose($s); $ready = true; break; }
    usleep(100000);
}
if (!$ready) {
    proc_terminate($process);
    echo "❌ Server lokal tidak merespons pada port {$port}.\n";
    exit(1);
}

$pass = 0;
$fail = 0;

function run_http(string $method, string $path, array $headers = [], ?string $body = null): array
{
    global $host;
    $ch = curl_init("http://{$host}" . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);

    $formattedHeaders = [];
    foreach ($headers as $k => $v) {
        $formattedHeaders[] = "{$k}: {$v}";
    }
    if ($formattedHeaders) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);
    }

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    return [
        'code' => $httpCode,
        'body' => $response,
        'error' => $error,
    ];
}

function assert_api(string $label, int $expectedCode, array $res): void
{
    global $pass, $fail;
    if ($res['code'] === $expectedCode) {
        echo "  ✅ PASS: {$label} (HTTP {$res['code']})\n";
        $pass++;
    } else {
        echo "  ❌ FAIL: {$label} (Expected {$expectedCode}, got {$res['code']}) Body: {$res['body']}\n";
        $fail++;
    }
}

try {
    echo "\n=== PENGUJIAN API DENGAN cURL ===\n";

    // 1. POST /api/kirim_data.php tanpa X-API-Key
    $res = run_http('POST', '/api/kirim_data.php', ['Content-Type' => 'application/json'], '{}');
    assert_api("kirim_data tanpa X-API-Key harus 401", 401, $res);

    // 2. POST /api/kirim_data.php dengan X-API-Key salah
    $res = run_http('POST', '/api/kirim_data.php', [
        'Content-Type' => 'application/json',
        'X-API-Key'    => 'invalid_key_xyz_123',
    ], json_encode([
        'device_id' => 'LOS-01',
        'tegangan'  => 220.0,
        'arus'      => 0.8,
        'daya'      => 176.0,
        'energi'    => 1.0,
        'relay'     => 'ON',
    ]));
    assert_api("kirim_data dengan X-API-Key salah harus 401", 401, $res);

    // 3. GET /api/kirim_data.php (Wrong Method)
    $res = run_http('GET', '/api/kirim_data.php');
    assert_api("GET ke kirim_data harus 405 Method Not Allowed", 405, $res);

    // 4. POST /api/kirim_data.php field hilang
    $res = run_http('POST', '/api/kirim_data.php', [
        'Content-Type' => 'application/json',
        'X-API-Key'    => 'any_key',
    ], json_encode(['device_id' => 'LOS-01']));
    assert_api("kirim_data payload tidak lengkap harus 422", 422, $res);

    // 5. POST /api/kirim_data.php angka di luar rentang (arus > 100A)
    $res = run_http('POST', '/api/kirim_data.php', [
        'Content-Type' => 'application/json',
        'X-API-Key'    => 'any_key',
    ], json_encode([
        'device_id' => 'LOS-01',
        'tegangan'  => 220.0,
        'arus'      => 150.0, // > 100A
        'daya'      => 500.0,
        'energi'    => 1.0,
        'relay'     => 'ON',
    ]));
    assert_api("kirim_data angka di luar rentang harus 422", 422, $res);

    // 6. GET /api/status_relay.php tanpa header / param
    $res = run_http('GET', '/api/status_relay.php');
    assert_api("status_relay tanpa param harus 401", 401, $res);

    // 7. POST /api/status_relay.php (Wrong Method)
    $res = run_http('POST', '/api/status_relay.php');
    assert_api("POST ke status_relay harus 405 Method Not Allowed", 405, $res);

} finally {
    // Matikan server lokal
    fclose($pipes[0]);
    proc_terminate($process);
    proc_close($process);
    echo "\nServer lokal dihentikan.\n";
}

echo "\n=== HASIL INTEGRASI API ===\n";
echo "  PASS: {$pass} | FAIL: {$fail}\n\n";

exit($fail > 0 ? 1 : 0);
