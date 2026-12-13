<?php
// ============================================================
// billing.php – Logika perhitungan kWh & tagihan
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * Hitung delta kWh antara dua pembacaan kumulatif PZEM.
 * Tahan terhadap reset PZEM: jika nilai sekarang < nilai sebelumnya,
 * anggap PZEM di-reset sehingga delta = nilai sekarang.
 *
 * @param float $prev  Nilai energi sebelumnya (kumulatif).
 * @param float $now   Nilai energi sekarang (kumulatif).
 * @return float       Delta kWh (selalu >= 0).
 */
function hitung_delta_kwh(float $prev, float $now): float
{
    if ($now < $prev) {
        // PZEM di-reset: delta = nilai sekarang
        return max(0.0, $now);
    }
    return max(0.0, $now - $prev);
}

/**
 * Hitung tanggal jatuh tempo dari string periode (YYYY-MM).
 * Jatuh tempo jatuh pada bulan berikutnya tanggal setting('jatuh_tempo_hari').
 *
 * @param string   $periode Format 'YYYY-MM'
 * @param int|null $hari    Opsional hari jatuh tempo (jika null, ambil dari setting)
 * @return string  Format 'YYYY-MM-DD'
 */
function hitung_tanggal_jatuh_tempo(string $periode, ?int $hari = null): string
{
    $hari_jatuh_tempo = $hari ?? (int) setting('jatuh_tempo_hari', 20);
    [$tahun, $bulan] = explode('-', $periode);
    $bulan_berikutnya = (int) $bulan + 1;
    $tahun_berikutnya = (int) $tahun;
    if ($bulan_berikutnya > 12) {
        $bulan_berikutnya = 1;
        $tahun_berikutnya++;
    }
    $hari_max = (int) date('t', mktime(0, 0, 0, $bulan_berikutnya, 1, $tahun_berikutnya));
    $hari_jatuh_tempo = min(max(1, $hari_jatuh_tempo), $hari_max);
    return sprintf('%04d-%02d-%02d', $tahun_berikutnya, $bulan_berikutnya, $hari_jatuh_tempo);
}

/**
 * Sinkronkan tanggal jatuh tempo untuk tagihan
 * sesuai dengan pengaturan 'jatuh_tempo_hari' saat ini.
 * Memperbarui tagihan yang belum lunas serta seluruh tagihan periode berjalan/mendatang.
 */
function sinkronkan_jatuh_tempo_tagihan(?int $hari = null, bool $hanya_belum = false): void
{
    $pdo = db();
    $sql = $hanya_belum
        ? "SELECT id, periode FROM tagihan WHERE status = 'belum'"
        : "SELECT id, periode FROM tagihan WHERE status = 'belum' OR periode >= DATE_FORMAT(NOW(), '%Y-%m')";
    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll();
    if (empty($rows)) {
        return;
    }
    $upd = $pdo->prepare('UPDATE tagihan SET jatuh_tempo = ? WHERE id = ?');
    foreach ($rows as $row) {
        $jt = hitung_tanggal_jatuh_tempo($row['periode'], $hari);
        $upd->execute([$jt, $row['id']]);
    }
}

/**
 * Ambil atau buat baris tagihan untuk los_id dan periode tertentu.
 *
 * @param int    $los_id  ID los.
 * @param string $periode Format 'YYYY-MM'.
 * @return array  Baris tagihan dari database.
 */
function ambil_atau_buat_tagihan(int $los_id, string $periode): array
{
    $pdo = db();

    // Coba ambil tagihan yang ada
    $stmt = $pdo->prepare(
        'SELECT * FROM tagihan WHERE los_id = ? AND periode = ? LIMIT 1'
    );
    $stmt->execute([$los_id, $periode]);
    $tagihan = $stmt->fetch();

    if ($tagihan !== false) {
        return $tagihan;
    }

    // Belum ada – buat baru
    $tarif       = (float) setting('tarif_per_kwh', 1444.70);
    $jatuh_tempo = hitung_tanggal_jatuh_tempo($periode);

    $ins = $pdo->prepare(
        'INSERT INTO tagihan (los_id, periode, kwh_terpakai, tarif_per_kwh, biaya, jatuh_tempo, status)
         VALUES (?, ?, 0, ?, 0, ?, \'belum\')'
    );
    $ins->execute([$los_id, $periode, $tarif, $jatuh_tempo]);

    // Ambil ulang baris yang baru dibuat
    $stmt->execute([$los_id, $periode]);
    return $stmt->fetch();
}

/**
 * Hitung ulang biaya tagihan berdasarkan SUM(delta_kwh) di bulan tersebut.
 * Update tabel tagihan.
 *
 * @param int    $los_id
 * @param string $periode Format 'YYYY-MM'.
 */
function hitung_biaya(int $los_id, string $periode): void
{
    $pdo = db();

    // Pastikan baris tagihan ada
    $tagihan = ambil_atau_buat_tagihan($los_id, $periode);

    // Sum delta_kwh pada periode ini
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(delta_kwh), 0) AS total_kwh
         FROM pengukuran
         WHERE los_id = ?
           AND DATE_FORMAT(waktu, '%Y-%m') = ?"
    );
    $stmt->execute([$los_id, $periode]);
    $total_kwh = (float) $stmt->fetchColumn();

    $tarif  = (float) $tagihan['tarif_per_kwh'];
    $biaya  = $total_kwh * $tarif;

    $upd = $pdo->prepare(
        'UPDATE tagihan SET kwh_terpakai = ?, biaya = ? WHERE los_id = ? AND periode = ?'
    );
    $upd->execute([$total_kwh, $biaya, $los_id, $periode]);
}

/**
 * Cek apakah los_id memiliki tunggakan (tagihan 'belum' dengan jatuh_tempo < hari ini).
 *
 * @param int $los_id
 * @return bool
 */
function punya_tunggakan(int $los_id): bool
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM tagihan
         WHERE los_id = ?
           AND status = 'belum'
           AND jatuh_tempo < CURDATE()"
    );
    $stmt->execute([$los_id]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Tandai semua tunggakan los_id sebagai lunas.
 * Dipanggil dari tagihan_bayar.php.
 *
 * @param int $los_id
 * @param int $tagihan_id  ID spesifik tagihan yang dibayar.
 */
function tandai_lunas(int $los_id, int $tagihan_id): void
{
    $stmt = db()->prepare(
        "UPDATE tagihan SET status = 'lunas', tanggal_bayar = NOW()
         WHERE id = ? AND los_id = ?"
    );
    $stmt->execute([$tagihan_id, $los_id]);
}
