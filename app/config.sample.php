<?php
// ============================================================
// config.sample.php – Template konfigurasi
// Salin ke config.php dan isi dengan data asli.
// JANGAN commit config.php ke repository!
// ============================================================

// Koneksi database
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'monitoring_daya_db');
define('DB_USER', 'root');
define('DB_PASS', 'GANTI_PASSWORD_DB');
define('DB_CHARSET', 'utf8mb4');

// Timezone aplikasi
define('APP_TIMEZONE', 'Asia/Jakarta');

// Secret key untuk CSRF token (minimal 32 karakter acak)
define('CSRF_SECRET', 'GANTI_DENGAN_STRING_ACAK_32_KARAKTER_ATAU_LEBIH');

// Base URL (otomatis mendeteksi host/port aktif atau fallback ke konfigurasi default)
if (!defined('BASE_URL')) {
    if (!empty($_SERVER['HTTP_HOST'])) {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        define('BASE_URL', $protocol . $_SERVER['HTTP_HOST'] . $scriptDir);
    } else {
        define('BASE_URL', 'http://127.0.0.1:8000');
    }
}

// Mode debug (set false di produksi!)
define('APP_DEBUG', true);
