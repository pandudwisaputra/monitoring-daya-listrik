<?php
// ============================================================
// helpers.php – Fungsi-fungsi pembantu global
// ============================================================

declare(strict_types=1);

/**
 * Kirim respons JSON dan hentikan eksekusi.
 *
 * @param mixed $data    Data yang akan di-encode ke JSON.
 * @param int   $status  HTTP status code (default 200).
 */
function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Escape string untuk output HTML (mencegah XSS).
 *
 * @param mixed $value Nilai yang akan di-escape.
 * @return string
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format angka ke format Rupiah.
 *
 * @param float|string $angka
 * @param int          $desimal  Jumlah angka desimal (default 0).
 * @return string  Contoh: "Rp 1.444,70"
 */
function rupiah(float|string $angka, int $desimal = 0): string
{
    $formatted = number_format((float) $angka, $desimal, ',', '.');
    return 'Rp ' . $formatted;
}

/**
 * Ambil nilai pengaturan dari database (di-cache per request).
 *
 * @param string $kunci   Kunci pengaturan.
 * @param mixed  $default Nilai default jika tidak ditemukan.
 * @return mixed
 */
function setting(string $kunci, mixed $default = null): mixed
{
    static $cache = [];

    if (!array_key_exists($kunci, $cache)) {
        try {
            $stmt = db()->prepare('SELECT nilai FROM pengaturan WHERE kunci = ?');
            $stmt->execute([$kunci]);
            $row = $stmt->fetch();
            $cache[$kunci] = ($row !== false) ? $row['nilai'] : $default;
        } catch (\Throwable) {
            $cache[$kunci] = $default;
        }
    }

    return $cache[$kunci];
}

/**
 * Redirect ke URL dan hentikan eksekusi.
 *
 * @param string $url
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Redirect ke halaman relatif dari BASE_URL.
 *
 * @param string $path  Contoh: '/login.php'
 */
function redirect_to(string $path): never
{
    redirect(BASE_URL . $path);
}

/**
 * Kembalikan timestamp sekarang dalam format MySQL DATETIME.
 */
function now(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Kembalikan timestamp sekarang dalam format MySQL DATETIME(3) – milidetik.
 */
function now_ms(): string
{
    $t = microtime(true);
    return date('Y-m-d H:i:s', (int) $t) . '.' . sprintf('%03d', ($t - (int) $t) * 1000);
}

/**
 * Tulis baris CSV yang kompatibel penuh dengan PHP 8.4+ tanpa peringatan deprecation $escape.
 *
 * @param resource $stream
 * @param array    $fields
 * @return int|false
 */
function csv_put($stream, array $fields): int|false
{
    return fputcsv($stream, array_values($fields), ',', '"', "\\");
}
