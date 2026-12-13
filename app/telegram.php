<?php
// ============================================================
// telegram.php – Kirim notifikasi Telegram & simpan ke DB
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * Kirim notifikasi ke Telegram (Chat ID khusus Los + Chat ID Admin, tanpa duplikat)
 * dan simpan ke tabel notifikasi.
 * Kegagalan Telegram TIDAK menggagalkan proses utama.
 *
 * @param int    $los_id
 * @param string $jenis   'overload' | 'tunggakan' | 'info'
 * @param string $pesan
 */
function kirim_notif(int $los_id, string $jenis, string $pesan): void
{
    $pdo = db();

    // Simpan ke DB terlebih dahulu (terkirim = 0)
    $ins = $pdo->prepare(
        'INSERT INTO notifikasi (los_id, jenis, pesan, terkirim, waktu)
         VALUES (?, ?, ?, 0, NOW())'
    );
    $ins->execute([$los_id, $jenis, $pesan]);
    $notif_id = (int) $pdo->lastInsertId();

    // Token Bot Telegram dari pengaturan global
    $token = trim((string) setting('telegram_token', ''));
    if ($token === '' || str_starts_with($token, 'GANTI_')) {
        return;
    }

    // Kumpulkan target Chat ID: khusus Los (jika diisi) + Admin/Pengelola (jika diisi)
    $targets = [];

    try {
        $stLos = $pdo->prepare('SELECT telegram_chat_id FROM los WHERE id = ? LIMIT 1');
        $stLos->execute([$los_id]);
        $losChatId = trim((string) ($stLos->fetchColumn() ?: ''));
        if ($losChatId !== '' && !str_starts_with($losChatId, 'GANTI_')) {
            $targets[] = $losChatId;
        }
    } catch (\Throwable) {
        // Abaikan bila kolom belum ada
    }

    $adminChatId = trim((string) setting('telegram_chat_id', ''));
    if ($adminChatId !== '' && !str_starts_with($adminChatId, 'GANTI_')) {
        $targets[] = $adminChatId;
    }

    // Hilangkan duplikat jika Chat ID Los sama dengan Chat ID Admin
    $targets = array_values(array_unique($targets));
    if (empty($targets)) {
        return;
    }

    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $berhasil = false;

    foreach ($targets as $chat_id) {
        $payload = json_encode([
            'chat_id'    => $chat_id,
            'text'       => $pesan,
            'parse_mode' => 'HTML',
        ]);
        if (_curl_telegram($url, $payload)) {
            $berhasil = true;
        }
    }

    if ($berhasil) {
        $pdo->prepare('UPDATE notifikasi SET terkirim = 1 WHERE id = ?')
            ->execute([$notif_id]);
    }
}

/**
 * Kirim pesan tes ke Telegram (digunakan dari halaman Pengaturan atau Kelola Los).
 *
 * @param string|null $custom_chat_id Jika diisi, kirim tes ke Chat ID tersebut; jika null, gunakan Chat ID Admin.
 * @param string|null $label          Label opsional (mis. nama los).
 * @return array{ok: bool, pesan: string}
 */
function tes_telegram(?string $custom_chat_id = null, ?string $label = null): array
{
    $token   = trim((string) setting('telegram_token', ''));
    $chat_id = trim((string) ($custom_chat_id ?? setting('telegram_chat_id', '')));

    if ($token === '' || str_starts_with($token, 'GANTI_')) {
        return ['ok' => false, 'pesan' => 'Bot Token Telegram belum dikonfigurasi di menu Pengaturan.'];
    }
    if ($chat_id === '' || str_starts_with($chat_id, 'GANTI_')) {
        return ['ok' => false, 'pesan' => 'Chat ID Telegram belum diisi.'];
    }

    $targetText = $label ? "untuk {$label}" : 'untuk Admin / Pengelola';
    $url        = "https://api.telegram.org/bot{$token}/sendMessage";
    $payload    = json_encode([
        'chat_id'    => $chat_id,
        'text'       => "Notifikasi Telegram {$targetText} berhasil dikonfigurasi. Sistem Monitoring Daya Listrik Pasar Sleko siap.",
        'parse_mode' => 'HTML',
    ]);

    $errMsg = '';
    $ok = _curl_telegram($url, $payload, $errMsg);
    return [
        'ok'    => $ok,
        'pesan' => $ok
            ? "Pesan tes berhasil dikirim ke Telegram ({$chat_id})."
            : 'Gagal mengirim Telegram: ' . $errMsg,
    ];
}

/**
 * Helper: Kirim POST ke Telegram API via cURL.
 * Timeout 5 detik. Mengembalikan true jika berhasil.
 *
 * @param string      $url
 * @param string      $payload    JSON payload.
 * @param string|null $errMessage Variabel output pesan error jika gagal.
 * @return bool
 */
function _curl_telegram(string $url, string $payload, ?string &$errMessage = null): bool
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $errno    = curl_errno($ch);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($errno !== CURLE_OK || $response === false) {
        $errMessage = "cURL error ({$errno}): {$curlErr}";
        return false;
    }

    $data = json_decode($response, true);
    if (isset($data['ok']) && $data['ok'] === true) {
        return true;
    }

    $errMessage = $data['description'] ?? 'Telegram API error';
    return false;
}
