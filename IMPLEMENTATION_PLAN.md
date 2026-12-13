# IMPLEMENTATION PLAN: Website Monitoring Daya Listrik & Pemutus Daya Otomatis (IoT)

> Dokumen ini ditujukan untuk dieksekusi oleh AI coding agent. Kerjakan **berurutan per Phase**.
> Setiap Phase punya *Deliverables* dan *Acceptance Criteria*. Jangan lanjut ke Phase berikutnya sebelum Acceptance Criteria terpenuhi.
> Sumber kebutuhan: proposal skripsi "Rancang Bangun Sistem Monitoring Pemakaian Daya Listrik dan Pemutus Daya Otomatis Berbasis IoT" (Ratna Novitasari, Pasar Sleko, Madiun).

---

## 0. Aturan Wajib (Constraints dari skripsi)

1. Backend: **PHP** (tanpa framework). Database: **MySQL** (kompatibel phpMyAdmin & hosting shared).
2. Frontend: **HTML, CSS, JavaScript murni**. **DILARANG** library/framework tambahan (tanpa jQuery, Bootstrap, Chart.js, Tailwind CDN, dsb). Grafik digambar manual dengan `<canvas>` atau SVG.
3. Sistem untuk **3 los** foodcourt (seed 3 los; desain tetap mendukung penambahan).
4. Setpoint arus berlebih default **1,3 A** (bisa diubah di Pengaturan).
5. Tenggat bayar **tanggal 20** setiap bulan (konfigurasi `jatuh_tempo_hari`, default 20).
6. Notifikasi lewat **Telegram Bot**; riwayatnya tampil di dashboard.
7. Dashboard menampilkan: tegangan (V), arus (A), daya (W), energi (kWh), biaya (Rp), status relay, status bayar, **grafik daya 24 jam**, tombol ON/OFF manual, penanda mode manual/otomatis.
8. Tidak ada enkripsi end-to-end (di luar scope), tetapi tetap pakai HTTPS bila hosting mendukung.

## 1. Asumsi (boleh diubah user)

| # | Asumsi | Alasan |
|---|---|---|
| A1 | Notifikasi Telegram dikirim oleh **server PHP**, bukan ESP32 | Logika terpusat dan tercatat di DB |
| A2 | Ada 2 role: `admin` (pengelola) dan `pedagang` (read-only, hanya los sendiri) | Mendukung tujuan transparansi tagihan |
| A3 | Periode tagihan = bulan kalender; jatuh tempo = tanggal 20 **bulan berikutnya** | Skripsi hanya menyebut "tanggal 20"; dibuat konfigurabel |
| A4 | Tarif per kWh disimpan di tabel `pengaturan` (default Rp 1.444,70) | Skripsi tidak menyebut tarif |
| A5 | Overload bersifat **latch**: relay tetap OFF sampai admin reset | Mencegah relay on-off berulang |
| A6 | Evaluasi tunggakan/overload dilakukan **setiap data masuk** dari ESP32 (tanpa wajib cron) | Cocok untuk shared hosting; cron opsional |

---

## 2. Struktur Folder

```
/
├── public/                      # document root
│   ├── index.php                # redirect ke dashboard/login
│   ├── login.php  logout.php
│   ├── dashboard.php
│   ├── los.php                  # detail los (?id=)
│   ├── tagihan.php
│   ├── riwayat.php              # log kontrol + notifikasi
│   ├── pengaturan.php           # admin only
│   ├── api/
│   │   ├── kirim_data.php       # POST dari ESP32
│   │   ├── status_relay.php     # GET dari ESP32
│   │   ├── live.php             # GET untuk dashboard (JSON, session)
│   │   ├── grafik.php           # GET data 24 jam
│   │   ├── kontrol.php          # POST ON/OFF dari web (admin)
│   │   └── tagihan_bayar.php    # POST tandai lunas (admin)
│   └── assets/
│       ├── css/app.css
│       └── js/{api.js,dashboard.js,chart.js,los.js,tagihan.js,riwayat.js}
├── app/                         # di luar public bila hosting mengizinkan
│   ├── config.php               # DB, secret, timezone (JANGAN di-commit; sediakan config.sample.php)
│   ├── db.php                   # koneksi PDO singleton
│   ├── auth.php                 # session, login, role guard, CSRF
│   ├── helpers.php              # json_out(), e(), format rupiah
│   ├── rules.php                # logika relay (tunggakan/overload/manual)
│   ├── billing.php              # hitung kWh, biaya, buat/ambil tagihan
│   └── telegram.php             # kirim notifikasi + catat ke DB
├── sql/{schema.sql, seed.sql}
├── tools/simulator.php          # (opsional) generator data dummy untuk uji web
├── firmware/esp32_monitoring/esp32_monitoring.ino   # kode ESP32 untuk Arduino IDE (Phase 7)
├── tests/                       # skrip uji manual + checklist
└── README.md
```

---

## 3. Phase 1 – Database

**Task 1.1** Buat `sql/schema.sql` (InnoDB, utf8mb4, timezone aplikasi `Asia/Jakarta`).

```sql
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','pedagang') NOT NULL,
  los_id INT NULL,                       -- diisi untuk role pedagang
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE los (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama_los VARCHAR(100) NOT NULL,
  nama_pedagang VARCHAR(100) NOT NULL,
  device_id VARCHAR(50) UNIQUE NOT NULL,
  api_key VARCHAR(64) NOT NULL,          -- per perangkat
  setpoint_arus DECIMAL(5,2) NOT NULL DEFAULT 1.30,
  mode ENUM('otomatis','manual') NOT NULL DEFAULT 'otomatis',
  perintah_manual ENUM('ON','OFF') NOT NULL DEFAULT 'ON',
  overload_latched TINYINT(1) NOT NULL DEFAULT 0,
  relay_state ENUM('ON','OFF') NOT NULL DEFAULT 'ON',   -- state terakhir dilaporkan ESP32
  last_seen DATETIME NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE pengukuran (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  los_id INT NOT NULL,
  waktu DATETIME NOT NULL,
  tegangan DECIMAL(6,2), arus DECIMAL(6,3), daya DECIMAL(8,2),
  energi_kwh DECIMAL(10,3),              -- nilai kumulatif dari PZEM
  delta_kwh DECIMAL(10,4) NOT NULL DEFAULT 0,  -- selisih dari data sebelumnya (tahan reset PZEM)
  INDEX idx_los_waktu (los_id, waktu),
  FOREIGN KEY (los_id) REFERENCES los(id)
);

CREATE TABLE tagihan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  los_id INT NOT NULL,
  periode CHAR(7) NOT NULL,              -- 'YYYY-MM'
  kwh_terpakai DECIMAL(10,3) NOT NULL DEFAULT 0,
  tarif_per_kwh DECIMAL(10,2) NOT NULL,
  biaya DECIMAL(12,2) NOT NULL DEFAULT 0,
  jatuh_tempo DATE NOT NULL,
  status ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
  tanggal_bayar DATETIME NULL,
  UNIQUE KEY uq_los_periode (los_id, periode),
  FOREIGN KEY (los_id) REFERENCES los(id)
);

CREATE TABLE log_kontrol (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  los_id INT NOT NULL,
  aksi ENUM('ON','OFF') NOT NULL,
  sumber ENUM('manual','tenggat','overload','reset') NOT NULL,
  user_id INT NULL,
  perintah_at DATETIME(3) NOT NULL,
  ack_at DATETIME(3) NULL,               -- saat ESP32 melaporkan relay sudah berubah
  respon_ms INT NULL,                    -- ack_at - perintah_at (untuk Tabel 3.5 skripsi)
  kondisi_bayar ENUM('lunas','belum') NULL,
  arus_saat_itu DECIMAL(6,3) NULL,
  INDEX (los_id, perintah_at)
);

CREATE TABLE notifikasi (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  los_id INT NOT NULL,
  jenis ENUM('overload','tunggakan','info') NOT NULL,
  pesan TEXT NOT NULL,
  terkirim TINYINT(1) NOT NULL DEFAULT 0,
  waktu DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (los_id, waktu)
);

CREATE TABLE pengaturan (
  kunci VARCHAR(50) PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL
);
-- kunci: tarif_per_kwh, jatuh_tempo_hari, telegram_token, telegram_chat_id,
--        interval_kirim_detik, offline_timeout_detik
```

**Task 1.2** `sql/seed.sql`: 1 admin (`admin` / password awal acak, wajib ganti, hash dengan `password_hash`), 3 los dummy + `api_key` acak 32 hex, 3 akun pedagang, nilai default `pengaturan`.

**Acceptance:** `schema.sql` & `seed.sql` bisa diimpor ke MySQL bersih tanpa error; 3 los terlihat di `los`.

---

## 4. Phase 2 – Core Library (`/app`)

**Task 2.1** `config.sample.php`, `db.php` (PDO, `ERRMODE_EXCEPTION`, prepared statements **wajib** di seluruh query), `helpers.php` (`json_out`, `e()` untuk escape HTML, `rupiah()`).

**Task 2.2** `auth.php`: `login()`, `require_login()`, `require_admin()`, token CSRF untuk semua POST dari web, `session_regenerate_id` saat login, cookie `HttpOnly`+`SameSite=Lax`. Role `pedagang` hanya boleh akses `los_id` miliknya (guard di setiap endpoint).

**Task 2.3** `billing.php`:
- `hitung_delta_kwh($prev, $now)`: jika `$now < $prev` (PZEM di-reset) maka delta = `$now`, selain itu `$now - $prev`.
- `ambil_atau_buat_tagihan($los_id, $periode)`: buat baris jika belum ada; `jatuh_tempo` = tanggal `jatuh_tempo_hari` bulan berikutnya (A3).
- `hitung_biaya($los_id, $periode)`: `SUM(delta_kwh)` di bulan tersebut × tarif; update `tagihan`.
- `punya_tunggakan($los_id)`: `true` bila ada tagihan `belum` dengan `jatuh_tempo < CURDATE()`.

**Task 2.4** `rules.php` – satu fungsi murni `tentukan_relay($los, $arus, $punya_tunggakan): array{perintah, alasan}`:

```
1. jika punya_tunggakan           -> OFF, alasan 'tenggat'
2. jika arus > setpoint_arus selama >= N pembacaan berturut-turut (default 3)
                                    -> set overload_latched=1  -> OFF, alasan 'overload'
3. jika overload_latched == 1     -> OFF, alasan 'overload'   (sampai admin reset)
4. jika mode == 'manual'          -> perintah_manual
5. selain itu                     -> ON
```
Prioritas 1–3 mengalahkan manual (proteksi tidak boleh bisa di-bypass dari tombol ON biasa). Setiap **perubahan** perintah menulis satu baris `log_kontrol` dan, untuk alasan `tenggat`/`overload`, memicu notifikasi (sekali per kejadian, bukan tiap data masuk).

**Task 2.5** `telegram.php`: `kirim_notif($los_id, $jenis, $pesan)` → panggil `https://api.telegram.org/bot<token>/sendMessage` via cURL (timeout 5 dtk), simpan ke `notifikasi` (`terkirim` 0/1). Kegagalan Telegram **tidak boleh** menggagalkan respons API ESP32.

**Acceptance:** unit test CLI sederhana (`tests/rules_test.php`) mencakup 4 skenario Tabel 3.5: (lunas, <1,3), (lunas, >1,3), (belum, <1,3), (belum, >1,3) + kasus manual ON saat tunggakan (harus tetap OFF) dan reset PZEM.

---

## 5. Phase 3 – API untuk ESP32

**Task 3.1** `POST /api/kirim_data.php`
Request (JSON atau form): header `X-API-Key: <api_key>`, body:
```json
{"device_id":"LOS-01","tegangan":221.4,"arus":0.82,"daya":175.2,"energi":12.345,"relay":"ON"}
```
Alur: validasi key & device → validasi rentang angka → hitung `delta_kwh` dari data terakhir → insert `pengukuran` → update `los.last_seen`, `los.relay_state` (jika berbeda dari sebelumnya, isi `ack_at` & `respon_ms` pada `log_kontrol` terbuka) → update tagihan berjalan → `tentukan_relay()` → respons:
```json
{"ok":true,"relay":"OFF","alasan":"tenggat","setpoint":1.30,"interval":5}
```
**Task 3.2** `GET /api/status_relay.php?device_id=...` (header key sama): mengembalikan perintah relay terbaru (polling ringan antar pengiriman data, supaya respons tombol web cepat).

Aturan: tolak 401 jika key salah; 422 jika data tidak valid; selalu `Content-Type: application/json`; tidak membocorkan detail error.

**Acceptance:** `curl` dengan key benar menyimpan data & mengembalikan perintah; key salah → 401; mengirim `arus` 1.5 → respons `OFF` + baris `log_kontrol` + baris `notifikasi`.

---

## 6. Phase 4 – API untuk Web & Autentikasi

- `login.php` / `logout.php` (form + CSRF).
- `api/live.php`: snapshot terbaru per los (V, A, W, kWh bulan ini, biaya berjalan, relay_state, mode, status bayar, online/offline berdasar `offline_timeout_detik`, `overload_latched`) + 10 notifikasi terakhir. Pedagang hanya melihat losnya.
- `api/grafik.php?los_id=&jam=24`: titik daya 24 jam terakhir, di-*bucket* per 5 menit (rata-rata) agar ringan.
- `api/kontrol.php` (admin, CSRF): aksi `on`, `off`, `mode_otomatis`, `reset_overload`. Mencatat `log_kontrol` dengan `user_id` dan `perintah_at` presisi milidetik.
- `api/tagihan_bayar.php` (admin, CSRF): tandai `lunas` + `tanggal_bayar`; jika semua tunggakan lunas, hilangkan alasan `tenggat` (relay mengikuti `rules.php` pada data berikutnya).

**Acceptance:** pedagang A tidak bisa mengambil data los B (uji manual mengubah `los_id`); POST tanpa CSRF ditolak.

---

## 7. Phase 5 – Frontend Dashboard (JS murni)

**Task 5.1** `assets/css/app.css`: responsif (mobile-first, breakpoint ±720px), variabel CSS untuk warna status: hijau (normal), kuning (arus ≥ 80% setpoint), merah (overload/putus/tunggakan), abu (offline). Dukungan dark mode via `prefers-color-scheme`.

**Task 5.2** `dashboard.php` + `dashboard.js`:
- Kartu per los: nama los/pedagang, V, A, W, kWh bulan ini, biaya (Rp), badge relay (ON/OFF), badge bayar (Lunas/Belum), badge mode, indikator online/offline, `last_seen`.
- Polling `fetch('api/live.php')` tiap 3–5 detik (`setInterval`, hentikan saat tab tersembunyi via `document.visibilityState`).
- Tombol ON / OFF / Otomatis / Reset Overload (hanya admin) dengan `confirm()` sebelum OFF; tombol dinonaktifkan sementara + status "menunggu perangkat…" sampai `relay_state` berubah.
- Panel "Notifikasi terbaru" (dari `notifikasi`).
- Grafik daya 24 jam per los: `chart.js` (buatan sendiri, **bukan Chart.js library**) menggambar line chart di `<canvas>` dengan sumbu waktu, sumbu daya (W), grid, dan tooltip hover sederhana. Resize-aware (`devicePixelRatio`).

**Acceptance:** dengan simulator berjalan, angka berubah otomatis tanpa reload; grafik terlihat benar di lebar 360px dan 1280px; tidak ada request ke domain pihak ketiga (cek tab Network).

---

## 8. Phase 6 – Halaman Lain

| Halaman | Isi |
|---|---|
| `los.php?id=` | tabel riwayat pengukuran (paginasi 50 baris), filter tanggal, grafik daya rentang bebas, ekspor CSV |
| `tagihan.php` | daftar tagihan per periode & los, kolom: kWh, tarif, biaya, jatuh tempo, status; tombol "Tandai lunas" (admin); badge **TERLAMBAT** bila lewat jatuh tempo & belum lunas; pedagang hanya melihat miliknya |
| `riwayat.php` | tab "Log Kontrol" (waktu, los, aksi, sumber, **respon_ms**) dan tab "Notifikasi"; ekspor CSV log kontrol (bahan Tabel 3.5 skripsi) |
| `pengaturan.php` (admin) | tarif/kWh, hari jatuh tempo, setpoint arus per los, token & chat ID Telegram + tombol "Kirim tes", kelola los/pedagang (tambah, ubah, regenerasi API key), ganti password |

**Acceptance:** semua halaman memakai prepared statement & `e()`; ekspor CSV terbuka benar di Excel (BOM UTF-8).

---

## 9. Phase 7 – Firmware ESP32 (Arduino IDE) & Alat Bantu Uji Web

> Sesuai skripsi, ESP32 diprogram memakai **Arduino IDE** (Bab 2.3) dan dipasang pada perangkat keras nyata (ESP32, PZEM-004T, relay 1 channel 5V, LCD 20x4). Skripsi **tidak** memakai software simulasi (Wokwi/Proteus). Firmware adalah bagian utama; `simulator.php` hanyalah alat bantu agar website bisa diuji sebelum alat jadi.

**Task 7.1 (UTAMA)** `firmware/esp32_monitoring/esp32_monitoring.ino` (Arduino IDE, board "ESP32 Dev Module"):
- Library: `WiFi.h`, `HTTPClient.h` (bawaan core ESP32), `ArduinoJson`, `PZEM004Tv30` (UART2), `LiquidCrystal_I2C`.
- Konfigurasi di bagian atas file: SSID & password WiFi, `SERVER_URL`, `DEVICE_ID`, `API_KEY`, pin relay.
- Alur sesuai flowchart skripsi (Gambar 3.6): inisialisasi pin/WiFi/PZEM → baca V, A, W, kWh → POST ke `kirim_data.php` tiap `interval` detik → patuhi `relay` pada respons → polling `status_relay.php` tiap 2 detik → LCD menampilkan V, A, W, kWh, biaya, dan status relay.
- Penanganan nilai `NaN` dari PZEM (kirim ulang/abaikan, jangan kirim NaN ke server).
- Reconnect WiFi otomatis. **Fail-safe:** jika server tidak terjangkau, pertahankan state relay terakhir dan tetap putus lokal bila arus > setpoint terakhir yang diketahui.
- Catatan polaritas relay (active LOW/HIGH) dibuat sebagai konstanta.

**Task 7.2 (OPSIONAL)** `tools/simulator.php` (CLI): meniru 3 ESP32 yang POST ke `kirim_data.php` tiap 5 detik dengan beban lampu (±0,2 A), kipas (±0,4 A), blender (±1,0 A); opsi `--overload`, `--reset-pzem`, `--backfill=24h` (mengisi data 24 jam agar grafik terisi). Dipakai hanya saat pengembangan/demo tanpa hardware dan **tidak ikut di-deploy**.

**Acceptance:** firmware terkompilasi di Arduino IDE tanpa error; dengan hardware nyata, data muncul di dashboard dan tombol OFF di web memutus relay.

**Task 7.3 – Catatan penerapan hardware nyata (WAJIB dipatuhi saat membuat firmware & dokumentasi)**

| Topik | Ketentuan |
|---|---|
| Keselamatan | Bagian AC 220 V hanya dipasang/dibongkar oleh orang yang paham kelistrikan, dalam keadaan MCB mati. Tambahkan MCB/fuse di sisi masuk box panel, kabel sesuai kapasitas, dan semua modul di dalam box tertutup. |
| Wiring PZEM-004T | Beban dilewatkan melalui CT/coil bawaan PZEM (arus) dan tegangan diambil paralel sesuai manual; pin 5V, TX, RX, GND ke ESP32 (UART2: contoh RX2=GPIO16, TX2=GPIO17). Catat pin final di `README.md`. |
| Relay | Pastikan rating kontak relay > arus beban dan sesuai tegangan AC. Konstanta `RELAY_ACTIVE_LOW` di firmware. Putuskan dan dokumentasikan memakai kontak NO atau NC; default aman: relay mati (beban putus) saat ESP32 belum siap/reboot, atau sebaliknya sesuai kebutuhan pengelola. Tulis pilihannya di README. |
| Power supply | Modul AC-DC 5 V (mis. 1-2 A) untuk ESP32, relay, LCD, dan PZEM. Tambahkan kapasitor dekopling dekat ESP32 agar tidak brownout saat relay berpindah. |
| Setpoint 1,3 A | Beban motor (blender, kipas) punya arus awal (inrush) lebih tinggi dari arus kerja. Firmware & server **jangan memutus pada satu pembacaan**: putus bila arus > setpoint selama minimal N pembacaan berturut-turut atau T detik (konfigurasi, default 3 pembacaan / ~2 detik). Tulis nilai ini di Bab pengujian. |
| Proteksi lokal | Pemutusan overload diputuskan **di firmware** (tidak menunggu server), lalu dilaporkan ke server pada pengiriman berikutnya. |
| Jaringan pasar | WiFi di pasar bisa lemah: gunakan reconnect otomatis, timeout HTTP 5 detik, dan antrean kecil (buffer ±20 data) yang dikirim ulang saat koneksi pulih. |
| Waktu | Firmware sinkron NTP (`configTime`, UTC+7). Server tetap memakai waktunya sendiri sebagai acuan `waktu`. |
| Kalibrasi | Bandingkan PZEM dengan alat ukur pembanding (Tabel 3.2-3.4). Jika selisih konsisten, sediakan faktor koreksi di `pengaturan`. |
| Energi PZEM | `energi` bersifat kumulatif di memori PZEM. Jangan panggil `resetEnergy()` otomatis; server sudah menghitung `delta_kwh` yang tahan reset. |
| Tegangan abnormal | Jika tegangan di luar 180-250 V, tandai di dashboard (bahan peringatan tambahan, tidak memutus). |

---

## 10. Phase 8 – Pengujian (sesuai Bab 3.3 skripsi)

1. **Unit:** `tests/rules_test.php`, `tests/billing_test.php` (delta kWh, reset PZEM, jatuh tempo lintas tahun).
2. **Integrasi API:** skrip `curl` untuk skenario sukses, key salah, data tidak valid.
3. **Pengujian beban:** halaman/ekspor perbandingan nilai web vs alat ukur pembanding untuk lampu, blender, kipas (tabel isian manual, Tabel 3.2–3.4).
4. **Waktu respon:** ambil `respon_ms` dari `log_kontrol` untuk empat kondisi Tabel 3.5.
5. **Keamanan dasar:** coba SQL injection pada `los_id`, XSS pada nama pedagang, akses lintas los, CSRF.

**Acceptance:** semua test lulus; checklist hasil disimpan di `tests/RESULTS.md`.

---

## 11. Phase 9 – Deploy

1. Siapkan hosting PHP ≥ 8.0 + MySQL; impor `schema.sql` dan `seed.sql` via phpMyAdmin.
2. Salin `config.sample.php` → `config.php`, isi kredensial; set `date_default_timezone_set('Asia/Jakarta')` dan `SET time_zone='+07:00'`.
3. Aktifkan HTTPS; ganti password admin awal; hapus `tools/` dan `tests/` dari server produksi.
4. (Opsional) cron tiap jam: `php app/cron_cek.php` untuk mengevaluasi tunggakan walau perangkat offline.
5. Set URL & API key di firmware ESP32, lalu upload dari Arduino IDE.

---

## 12. Definition of Done

- [x] Semua Acceptance Criteria tiap Phase terpenuhi.
- [x] Tidak ada library/framework JS/CSS eksternal.
- [x] Semua query memakai prepared statement; semua output HTML di-escape; semua POST web berCSRF.
- [x] Tiga skenario inti berjalan end-to-end: monitoring realtime, pemutusan karena tunggakan, pemutusan karena overload 1,3 A, dengan notifikasi Telegram dan tampil di dashboard.
- [x] `README.md` berisi cara instal, konfigurasi, dan cara menjalankan simulator.

---

## 13. Cara memakai dokumen ini di code editor

Letakkan file ini di root proyek, lalu beri instruksi ke AI agent:

> Baca `IMPLEMENTATION_PLAN.md`. Kerjakan **Phase 1 saja** terlebih dahulu, patuhi bagian "Aturan Wajib", lalu jalankan/verifikasi Acceptance Criteria-nya dan laporkan hasilnya. Setelah saya setujui, lanjut ke Phase berikutnya.

Disarankan satu Phase per sesi/commit agar mudah ditinjau.
