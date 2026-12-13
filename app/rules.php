<?php
// ============================================================
// rules.php – Logika keputusan relay (murni, tanpa side-effect DB)
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/telegram.php';

/**
 * Tentukan perintah relay berdasarkan kondisi los, arus terukur,
 * dan status tunggakan.
 *
 * Prioritas (1 mengalahkan seterusnya):
 *   1. Punya tunggakan               → OFF, alasan 'tenggat'
 *   2. Arus > setpoint N kali berturut-turut → set overload_latched=1 → OFF
 *   3. overload_latched == 1         → OFF, alasan 'overload'
 *   4. mode == 'manual'              → perintah_manual
 *   5. Selain itu                    → ON
 *
 * Proteksi (1-3) TIDAK bisa di-bypass oleh tombol ON manual.
 *
 * @param array      $los                 Baris tabel `los` (dari DB).
 * @param float      $arus                Arus terukur saat ini (A).
 * @param bool       $ada_tunggakan       Hasil dari punya_tunggakan().
 * @param float|null $tegangan            Tegangan terukur saat ini (V), opsional.
 * @param float|null $daya                Daya terukur saat ini (W), opsional.
 * @param bool       $overload_dilaporkan True jika ESP32 sudah memutus overload lokal.
 * @return array{perintah: string, alasan: string}
 */
function tentukan_relay(
    array $los,
    float $arus,
    bool $ada_tunggakan,
    ?float $tegangan = null,
    ?float $daya = null,
    bool $overload_dilaporkan = false
): array {
    $pdo = db();

    // 1. Cek tunggakan
    if ($ada_tunggakan) {
        _catat_perubahan_relay($los, 'OFF', 'tenggat', $arus, $tegangan, $daya);
        return ['perintah' => 'OFF', 'alasan' => 'tenggat'];
    }

    // 2 & 3. Cek overload (latch)
    $setpoint = (float) $los['setpoint_arus'];
    $n_default = 3; // pembacaan berturut-turut sebelum putus

    if ((int) $los['overload_latched'] === 1) {
        // Masih latched, tetap OFF
        _catat_perubahan_relay($los, 'OFF', 'overload', $arus, $tegangan, $daya);
        return ['perintah' => 'OFF', 'alasan' => 'overload'];
    }

    if ($overload_dilaporkan || $arus > $setpoint) {
        $trigger_overload = $overload_dilaporkan;

        if (!$trigger_overload) {
            // Hitung berapa kali berturut-turut arus di atas setpoint
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT arus FROM pengukuran
                    WHERE los_id = ?
                    ORDER BY waktu DESC
                    LIMIT ?
                ) sub WHERE arus > ?"
            );
            $stmt->execute([$los['id'], $n_default, $setpoint]);
            $count_over = (int) $stmt->fetchColumn();
            $trigger_overload = ($count_over >= $n_default);
        }

        if ($trigger_overload) {
            // Latch overload
            $pdo->prepare('UPDATE los SET overload_latched = 1 WHERE id = ?')
                ->execute([$los['id']]);
            $los['overload_latched'] = 1;

            _catat_perubahan_relay($los, 'OFF', 'overload', $arus, $tegangan, $daya);
            return ['perintah' => 'OFF', 'alasan' => 'overload'];
        }
    }

    // 4. Mode manual
    if ($los['mode'] === 'manual') {
        $perintah = $los['perintah_manual'];
        _catat_perubahan_relay($los, $perintah, 'manual', $arus, $tegangan, $daya);
        return ['perintah' => $perintah, 'alasan' => 'manual'];
    }

    // 5. Normal → ON
    _catat_perubahan_relay($los, 'ON', 'otomatis', $arus, $tegangan, $daya);
    return ['perintah' => 'ON', 'alasan' => 'otomatis'];
}

/**
 * Catat perubahan perintah relay ke log_kontrol hanya jika
 * perintah berbeda dari perintah sebelumnya (atau belum ada).
 * Juga memicu notifikasi untuk alasan 'tenggat' dan 'overload'.
 *
 * @param array      $los
 * @param string     $perintah  'ON' | 'OFF'
 * @param string     $alasan    'manual' | 'tenggat' | 'overload' | 'reset' | 'otomatis'
 * @param float      $arus
 * @param float|null $tegangan
 * @param float|null $daya
 */
function _catat_perubahan_relay(
    array $los,
    string $perintah,
    string $alasan,
    float $arus,
    ?float $tegangan = null,
    ?float $daya = null
): void {
    $pdo = db();
    $los_id = (int) $los['id'];

    // Sumber log: 'manual', 'tenggat', 'overload', atau 'reset'
    // Untuk kondisi normal/otomatis kita pakai 'manual' karena tidak ada enum 'otomatis'
    // Enum di DB: ('manual','tenggat','overload','reset')
    $sumber_map = [
        'manual'    => 'manual',
        'tenggat'   => 'tenggat',
        'overload'  => 'overload',
        'reset'     => 'reset',
        'otomatis'  => 'manual',  // ON otomatis → sumber 'manual' (sistem)
    ];
    $sumber = $sumber_map[$alasan] ?? 'manual';

    // Ambil entri log terakhir (yang belum di-ack atau perintah terakhir)
    $stmt = $pdo->prepare(
        'SELECT aksi, sumber FROM log_kontrol WHERE los_id = ? ORDER BY perintah_at DESC LIMIT 1'
    );
    $stmt->execute([$los_id]);
    $last_log = $stmt->fetch();

    // Hanya catat jika perintah atau sumber pemicu berubah
    if ($last_log && $last_log['aksi'] === $perintah && $last_log['sumber'] === $sumber) {
        return;
    }

    $ins = $pdo->prepare(
        'INSERT INTO log_kontrol (los_id, aksi, sumber, perintah_at, arus_saat_itu)
         VALUES (?, ?, ?, ?, ?)'
    );
    $ins->execute([$los_id, $perintah, $sumber, now_ms(), $arus]);

    // Notifikasi hanya untuk 'tenggat' dan 'overload'
    if (in_array($alasan, ['tenggat', 'overload'], true)) {
        // Cegah duplikat race-condition (dalam 5 detik terakhir); setiap kejadian baru setelah reset langsung kirim notif
        $cek = $pdo->prepare(
            "SELECT COUNT(*) FROM notifikasi
             WHERE los_id = ? AND jenis = ?
               AND waktu > DATE_SUB(NOW(), INTERVAL 5 SECOND)"
        );
        $jenis = ($alasan === 'tenggat') ? 'tunggakan' : 'overload';
        $cek->execute([$los_id, $jenis]);

        if ((int) $cek->fetchColumn() === 0) {
            $nama_los = $los['nama_los'] ?? "Los #{$los_id}";
            if ($alasan === 'tenggat') {
                $pesan = "PERINGATAN!\n"
                       . "{$nama_los} : Daya Listrik terputus.\n"
                       . "Anda melewati tenggat bayar\n"
                       . "Segera Bayar agar tersambung kembali";
            } else {
                // Ambil tegangan & daya terakhir dari DB bila belum dikirim oleh pemanggil
                if ($tegangan === null || $daya === null) {
                    $stUkur = $pdo->prepare(
                        'SELECT tegangan, daya FROM pengukuran WHERE los_id = ? ORDER BY waktu DESC LIMIT 1'
                    );
                    $stUkur->execute([$los_id]);
                    $lastUkur = $stUkur->fetch();
                    if ($tegangan === null) {
                        $tegangan = $lastUkur ? (float) $lastUkur['tegangan'] : 0.0;
                    }
                    if ($daya === null) {
                        $daya = $lastUkur ? (float) $lastUkur['daya'] : 0.0;
                    }
                }
                $arus_fmt     = number_format($arus, 2, '.', '');
                $setpoint_fmt = number_format((float) $los['setpoint_arus'], 2, '.', '');
                $tegangan_fmt = number_format($tegangan, 1, '.', '');
                $daya_fmt     = number_format($daya, 1, '.', '');

                $pesan = "PERINGATAN PENINGKATAN ARUS!\n"
                       . "{$nama_los} : Daya listrik terputus!\n"
                       . "Arus Saat ini : {$arus_fmt} A\n"
                       . "Arus Normal : {$setpoint_fmt} A\n"
                       . "Tegangan : {$tegangan_fmt} V\n"
                       . "Daya : {$daya_fmt} W";
            }
            kirim_notif($los_id, $jenis, $pesan);
        }
    }
}

/**
 * Reset latch overload untuk satu los (admin action).
 * Mencatat log_kontrol dengan sumber 'reset'.
 *
 * @param int $los_id
 * @param int $user_id  ID admin yang melakukan reset.
 */
function reset_overload(int $los_id, int $user_id): void
{
    $pdo = db();

    $pdo->prepare('UPDATE los SET overload_latched = 0 WHERE id = ?')
        ->execute([$los_id]);

    $ins = $pdo->prepare(
        'INSERT INTO log_kontrol (los_id, aksi, sumber, user_id, perintah_at)
         VALUES (?, \'ON\', \'reset\', ?, ?)'
    );
    $ins->execute([$los_id, $user_id, now_ms()]);
}
