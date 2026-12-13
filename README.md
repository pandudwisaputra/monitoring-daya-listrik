# Sistem Monitoring Pemakaian Daya Listrik & Pemutus Daya Otomatis (IoT)

Sistem IoT dan Web Dashboard untuk monitoring pemakaian daya listrik, perhitungan tagihan otomatis, notifikasi Telegram, serta pemutusan daya listrik otomatis saat beban berlebih (*overload* > 1,3 A) atau terdapat tunggakan tagihan (lewat tanggal 20).

> **Proyek Skripsi:**  
> Rancang Bangun Sistem Monitoring Pemakaian Daya Listrik dan Pemutus Daya Otomatis Berbasis IoT  
> **Studi Kasus:** Foodcourt Pasar Sleko, Kota Madiun  
> **Penulis:** Ratna Novitasari (NIM: 24520768)

---

## ⚡ Fitur Utama

1. **Monitoring Realtime (3 Los Foodcourt):**
   - Menampilkan Tegangan (V), Arus (A), Daya (W), Energi Kumulatif (kWh), dan Estimasi Biaya Berjalan (Rp).
   - Indikator status perangkat *Online/Offline* dan status relay *ON/OFF*.
2. **Pemutus Daya Otomatis (Relay Rule Engine):**
   - **Proteksi Overload:** Pemutusan otomatis bila arus melebihi setpoint (default: **1,3 A**) dengan mekanisme *latched* (tetap OFF sampai direset oleh admin) dan filter *inrush current*.
   - **Proteksi Tunggakan Tagihan:** Pemutusan otomatis jika tagihan belum lunas melewati tanggal jatuh tempo (tanggal 20 setiap bulan).
   - **Kontrol Manual Admin:** Tombol ON/OFF langsung dari dashboard web (dengan proteksi: tombol manual tidak dapat mem-bypass tunggakan atau overload).
3. **Notifikasi Telegram Bot Terintegrasi:**
   - Server PHP otomatis mengirim notifikasi instan ke pengelola saat terjadi *overload*, pemutusan karena tunggakan, maupun peringatan jatuh tempo.
   - Tersedia tombol uji coba pengiriman notifikasi langsung dari halaman Pengaturan.
4. **Grafik Daya 24 Jam (Vanilla JS / Canvas):**
   - Menggambar line chart interaktif manual menggunakan HTML5 `<canvas>` tanpa library eksternal (bebas dari Chart.js / jQuery / Bootstrap). Mendukung hover tooltip, auto-scaling, dan responsif layar sentuh / mobile.
5. **Billing & Manajemen Tagihan:**
   - Perhitungan kWh tahan reset PZEM (`delta_kwh`), perhitungan tarif per kWh, status tagihan (Lunas / Belum), dan tanda status **TERLAMBAT**.
   - Admin dapat menandai tagihan lunas secara langsung di web.
6. **Riwayat Lengkap & Ekspor CSV (Excel Ready):**
   - Log kontrol relay dengan pencatatan waktu perintah dan waktu konfirmasi (*ack*) perangkat dalam milidetik (`respon_ms` untuk Tabel 3.5 skripsi).
   - Ekspor data pengukuran, log kontrol, dan tagihan ke format CSV dengan BOM UTF-8.
7. **Halaman Pengujian Akurasi Skripsi (`pengujian.php`):**
   - Menyajikan data perbandingan pengukuran sensor PZEM vs instrumen pembanding standar (Multimeter, Clamp Meter, Wattmeter) serta tabel waktu respon relay sesuai Bab 3.3 skripsi (Tabel 3.2 – 3.5).

---

## 📁 Struktur Direktori

```
monitoring-daya-listrik/
├── public/                      # Web Document Root
│   ├── index.php                # Redirect otomatis ke dashboard/login
│   ├── login.php                # Halaman login pedagang & admin
│   ├── logout.php               # Hapus session & logout aman
│   ├── dashboard.php            # Dashboard utama monitoring 3 los
│   ├── los.php                  # Detail riwayat pengukuran & grafik per los
│   ├── tagihan.php              # Daftar tagihan & konfirmasi pembayaran
│   ├── riwayat.php              # Log kontrol relay & notifikasi Telegram
│   ├── pengujian.php            # Data pengujian akurasi sensor (Bab 3.3 skripsi)
│   ├── pengaturan.php           # Pengaturan tarif, bot Telegram, setpoint, API key
│   ├── api/
│   │   ├── kirim_data.php       # Endpoint POST penerima data dari ESP32
│   │   ├── status_relay.php     # Endpoint GET polling relay untuk ESP32
│   │   ├── live.php             # Endpoint GET realtime data polling dashboard
│   │   ├── grafik.php           # Endpoint GET data time-series grafik daya
│   │   ├── kontrol.php          # Endpoint POST perintah ON/OFF/Reset relay
│   │   └── tagihan_bayar.php    # Endpoint POST konfirmasi lunas tagihan
│   ├── partials/sidebar.php     # Komponen navigasi sidebar
│   ├── errors/403.php           # Halaman error 403 Forbidden
│   └── assets/
│       ├── css/app.css          # Desain sistem & style responsif murni
│       └── js/                  # Vanilla JavaScript modular
│           ├── api.js           # Fetch wrapper & CSRF injector
│           ├── chart.js         # Canvas custom line chart engine
│           ├── dashboard.js     # Polling realtime & interaksi dashboard
│           ├── los.js           # Filter tanggal & grafik detail los
│           ├── tagihan.js       # Handler pelunasan tagihan
│           └── riwayat.js       # Tab switcher log & notifikasi
├── app/                         # Backend Core Logic
│   ├── config.php               # Konfigurasi aktif (database, timezone)
│   ├── config.sample.php        # Template konfigurasi
│   ├── db.php                   # Koneksi PDO singleton aman
│   ├── auth.php                 # Manajemen sesi, login, role guard, CSRF
│   ├── helpers.php              # Escape HTML e(), format rupiah, json_out()
│   ├── rules.php                # Mesin evaluasi aturan relay (Tabel 3.5)
│   ├── billing.php              # Kalkulasi delta kWh, tarif, & jatuh tempo
│   ├── telegram.php             # Pengiriman notifikasi cURL ke Telegram
│   ├── cron_cek.php             # Skrip cron CLI untuk cek tunggakan berkala
│   └── pengujian_data.json      # Dataset pengujian akurasi beban (Tabel 3.2-3.4)
├── sql/
│   ├── schema.sql               # Skema tabel database MySQL (utf8mb4)
│   └── seed.sql                 # Data awal akun pedagang, admin, 3 los, pengaturan
├── firmware/esp32_monitoring/
│   └── esp32_monitoring.ino     # Kode firmware ESP32 (Arduino IDE)
├── tools/
│   └── simulator.php            # CLI generator dummy sensor untuk uji web
├── tests/
│   ├── rules_test.php           # Unit test logika relay (Tabel 3.5)
│   ├── billing_test.php         # Unit test kalkulasi kWh & jatuh tempo
│   ├── security_test.php        # Uji keamanan (XSS, CSRF, Tenant, SQLi)
│   ├── api_curl_test.php        # Uji integrasi endpoint API via HTTP nyata
│   ├── curl_examples.ps1        # Contoh pengujian manual PowerShell
│   ├── curl_examples.sh         # Contoh pengujian manual Bash
│   └── RESULTS.md               # Laporan lengkap hasil pengujian (Bab 3.3)
└── README.md
```

---

## 🛠️ Persyaratan Sistem

- **PHP:** Versi 8.0 atau lebih tinggi (mendukung PHP 8.1, 8.2, 8.3, 8.4)
- **Ekstensi PHP Wajib:** `pdo_mysql`, `curl`, `json`, `mbstring`
- **Database:** MySQL 5.7+ / MariaDB 10.3+ (kompatibel phpMyAdmin & cPanel / Shared Hosting)
- **Hardware IoT:**
  - Microcontroller ESP32 (ESP32 Dev Module 30/38 pin)
  - Sensor PZEM-004T v3.0 (Tegangan, Arus, Daya, Energi)
  - Modul Relay 1 Channel 5V (Active LOW)
  - LCD 20x4 I2C
  - Modul Power Supply AC-DC 5V 2A
- **Software Kompilasi Firmware:** Arduino IDE (v1.8.x atau v2.x)

---

## 🚀 Panduan Instalasi & Menjalankan Website

### 1. Siapkan Database MySQL
Buka phpMyAdmin atau MySQL CLI dan buat database baru:
```sql
CREATE DATABASE monitoring_daya_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
Impor file skema dan seed secara berurutan:
1. `sql/schema.sql`
2. `sql/seed.sql`

### 2. Konfigurasi Aplikasi
Salin file konfigurasi:
```bash
cp app/config.sample.php app/config.php
```
Buka file `app/config.php` dan sesuaikan pengaturan database:
```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'monitoring_daya_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('APP_TIMEZONE', 'Asia/Jakarta');
```

### 3. Menjalankan Server Lokal
Jalankan server PHP bawaan dari direktori proyek:
```bash
php -S 127.0.0.1:8000 -t public
```
Akses di browser melalui URL: `http://127.0.0.1:8000`

### 4. Akun Default Login

| Role | Username | Password Awal | Keterangan |
|---|---|---|---|
| **Admin** | `admin` | `admin123` | Akses penuh dashboard, kontrol relay, tagihan, pengaturan, pengujian |
| **Pedagang** | `los1` | `los123` | Read-only khusus data Los 1 (Warung Bu Siti) |
| **Pedagang** | `los2` | `los123` | Read-only khusus data Los 2 (Es Campur Pak Joko) |
| **Pedagang** | `los3` | `los123` | Read-only khusus data Los 3 (Gorengan Bu Eni) |

*(Sangat disarankan mengubah password admin setelah login pertama di menu Pengaturan).*

---

## 🧪 Panduan Menggunakan Simulator Data ESP32

Sebelum perangkat keras ESP32 dipasang ke box panel, website dapat diuji secara penuh menggunakan simulator data sensor bawaan (`tools/simulator.php`).

### 1. Mode Normal (Kirim data tiap 5 detik)
```bash
php tools/simulator.php
```
Simulator akan mengirimkan data beban realistis untuk 3 los (Lampu ±0.2A, Kipas ±0.4A, Blender ±1.0A). Buka dashboard di browser untuk melihat angka dan status relay terupdate otomatis tanpa reload.

### 2. Mode Overload (> 1.3 A)
```bash
php tools/simulator.php --overload
```
Simulator akan mengirimkan arus 1.55 A pada Los 1. Server akan otomatis memutuskan relay (`OFF`), mencatat waktu respon di `log_kontrol`, dan mengirim notifikasi Telegram.

### 3. Mode Reset PZEM (Uji ketahanan perhitungan kWh)
```bash
php tools/simulator.php --reset-pzem
```
Meniru kondisi counter memori PZEM di-reset ke 0. Server tetap mencatat `delta_kwh` secara akurat tanpa terjadi nilai minus.

### 4. Mode Backfill Data 24 Jam
```bash
php tools/simulator.php --backfill=24h
```
Mengisi data riwayat sensor selama 24 jam ke belakang secara instan agar grafik daya di dashboard dan halaman detail los terisi penuh.

---

## 📟 Panduan Firmware ESP32 (Arduino IDE)

File firmware terletak di:  
`firmware/esp32_monitoring/esp32_monitoring.ino`

### Skema Sambungan Pin (Wiring)

| Modul | Pin Modul | Pin ESP32 | Keterangan |
|---|---|---|---|
| **PZEM-004T v3.0** | RX | GPIO 17 (TX2) | Komunikasi serial UART2 |
| | TX | GPIO 16 (RX2) | Komunikasi serial UART2 |
| | VCC | 5V | Sumber daya modul |
| | GND | GND | Ground |
| | CT Coil | Beban AC | Kawat fasa beban dilewatkan dalam ring CT |
| **Modul Relay 5V** | IN | GPIO 26 | Kontrol pemutus daya beban (Active LOW) |
| | VCC | 5V | Sumber daya relay |
| | GND | GND | Ground |
| **LCD 20x4 I2C** | SDA | GPIO 21 | Data bus I2C |
| | SCL | GPIO 22 | Clock bus I2C |
| | VCC | 5V | Sumber daya LCD |
| | GND | GND | Ground |

### Konfigurasi pada Arduino IDE
1. Pasang library via Library Manager:
   - `ArduinoJson` (v6 atau v7)
   - `PZEM004Tv30` by Mandar
   - `LiquidCrystal_I2C` by Frank de Brabander
2. Buka file `esp32_monitoring.ino`, ubah konfigurasi di baris 40–55:
   ```cpp
   const char* WIFI_SSID     = "NAMA_WIFI_PASAR";
   const char* WIFI_PASS     = "PASSWORD_WIFI";
   const char* SERVER_URL    = "http://ip-komputer-anda:8000";
   const char* DEVICE_ID     = "LOS-01"; // atau LOS-02 / LOS-03
   const char* API_KEY       = "a1b2c3d4e5f60718293a4b5c6d7e8f90"; // ambil dari seed.sql / menu Pengaturan
   ```
3. Pilih board: **ESP32 Dev Module**.
4. Upload firmware ke ESP32.

---

## 🤖 Konfigurasi Notifikasi Telegram Bot

1. Hubungi `@BotFather` di aplikasi Telegram, kirim perintah `/newbot` dan ikuti petunjuk untuk mendapatkan **Bot Token**.
2. Hubungi `@userinfobot` di Telegram untuk mengetahui **Chat ID** akun Anda atau grup pengelola.
3. Buka menu **Pengaturan** di dashboard web (login sebagai admin).
4. Masukkan **Bot Token** dan **Chat ID**, lalu klik tombol **Kirim Pesan Tes** untuk memastikan bot terhubung.
5. Notifikasi otomatis akan dikirim ke Telegram ketika:
   - Terjadi pemutusan daya karena arus beban melebihi setpoint (*Overload*).
   - Terjadi pemutusan daya karena tunggakan tagihan melewati tanggal jatuh tempo.
   - Peringatan tagihan baru telah terbit.

---

## 🧪 Menjalankan Pengujian Otomatis (Unit & Integration Tests)

Semua skrip pengujian berbasis CLI dan dapat dijalankan tanpa dependensi eksternal:

```bash
# 1. Uji Rule Engine Pemutus Relay (4 Skenario Tabel 3.5 & Proteksi Manual)
php tests/rules_test.php

# 2. Uji Billing & Perhitungan Jatuh Tempo Kalender
php tests/billing_test.php

# 3. Uji Keamanan Aplikasi (XSS, CSRF, Isolasi Los, SQLi, Hash)
php tests/security_test.php

# 4. Uji Integrasi Endpoint API via cURL (Status 401, 405, 422)
php tests/api_curl_test.php
```

Dokumentasi lengkap hasil pengujian dan tabel perbandingan akurasi tersimpan di:  
👉 [tests/RESULTS.md](file:///d:/Data_Pandu_Dwi_Saputra/Project/monitoring-daya-listrik/tests/RESULTS.md)

---

## 🌐 Panduan Deployment ke Web Hosting / cPanel

1. **Unggah Berkas:** Unggah seluruh isi proyek ke direktori hosting (misalnya `/home/user/public_html` atau direktori terpisah). Bila web root dapat diatur, arahkan document root ke folder `/public`.
2. **Impor Database:** Buat database MySQL di cPanel dan impor file `sql/schema.sql` lalu `sql/seed.sql`.
3. **Konfigurasi Kredensial:** Buat file `app/config.php` dan masukkan kredensial database hosting.
4. **HTTPS:** Aktifkan sertifikat SSL (Let's Encrypt) di domain/subdomain hosting.
5. **Keamanan Server:** Hapus folder `tools/` dan `tests/` pada server produksi.
6. **Cron Job Berkala (Opsional):** Buat Cron Job di cPanel untuk menjalankan evaluasi tunggakan setiap jam:
   ```bash
   0 * * * * /usr/bin/php /home/user/app/cron_cek.php >/dev/null 2>&1
   ```

---

## 📜 Lisensi & Catatan Akademik

Dikembangkan sebagai bagian dari Tugas Akhir / Skripsi pada Program Studi Teknik Elektro / Teknik Informatika. Kode sumber bebas digunakan dan dimodifikasi untuk kepentingan akademik dan penelitian.
