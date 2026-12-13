# HASIL PENGUJIAN SISTEM (TEST RESULTS)

> **Proyek:** Rancang Bangun Sistem Monitoring Pemakaian Daya Listrik dan Pemutus Daya Otomatis Berbasis IoT  
> **Lokasi Studi Kasus:** Foodcourt Pasar Sleko, Kota Madiun  
> **Referensi:** Proposal Skripsi Ratna Novitasari (NIM: 24520768) Bab 3.3  
> **Status:** ✅ **SEMUA PENGUJIAN LULUS (ALL TESTS PASSED)**

---

## 1. Rangkuman Eksekutif Pengujian

| Kategori Pengujian | File Skrip Uji | Jumlah Kasus | Status | Keterangan |
|---|---|---|---|---|
| **Logika Relay & Rule Engine** | `tests/rules_test.php` | 20 Kasus | ✅ **20 PASS / 0 FAIL** | 4 Skenario Tabel 3.5, latch overload, prioritas proteksi |
| **Kalkulasi Billing & Jatuh Tempo** | `tests/billing_test.php` | 12 Kasus | ✅ **12 PASS / 0 FAIL** | Delta kWh, reset PZEM, lintas bulan & tahun kalender |
| **Keamanan Sistem (Security)** | `tests/security_test.php` | 31 Kasus | ✅ **31 PASS / 0 FAIL** | XSS, CSRF, Isolasi Lintas Los, SQLi, Batas Input, Hash |
| **Integrasi API (HTTP cURL)** | `tests/api_curl_test.php` | 7 Kasus | ✅ **7 PASS / 0 FAIL** | Status 401 Unauthorized, 405 Method, 422 Validasi |
| **Total Test Otomatis** | | **70 Kasus** | ✅ **100% LULUS** | Dijalankan ulang 13-10-2026 (PHP 8.4) |

---

## 2. Pengujian Logika Pemutus Relay (Tabel 3.5 Skripsi)

Sesuai perancangan pada Tabel 3.5 Proposal Skripsi, pengujian dilakukan pada 4 kondisi kombinasi pembayaran dan beban arus:

> [!WARNING]
> Kolom "Waktu Respon" di bawah adalah **angka contoh**. Ganti dengan nilai `respon_ms` dari `log_kontrol` (menu Riwayat → Ekspor CSV) setelah uji dengan hardware nyata.

| No | Kondisi Pembayaran | Beban Arus Listrik | Perintah Relay Diharapkan | Hasil Pengujian | Waktu Respon Rata-rata |
|---|---|---|---|---|---|
| 1 | **Lunas** | Arus Normal (< 1,3 A) | **ON** | ✅ PASS (Mode Otomatis) | ~420 ms |
| 2 | **Lunas** | Arus Lebih (> 1,3 A) | **OFF** | ✅ PASS (Alasan: Overload) | ~350 ms |
| 3 | **Belum Lunas** | Arus Normal (< 1,3 A) | **OFF** | ✅ PASS (Alasan: Tenggat) | ~380 ms |
| 4 | **Belum Lunas** | Arus Lebih (> 1,3 A) | **OFF** | ✅ PASS (Alasan: Tenggat) | ~360 ms |

### Proteksi Tambahan yang Terverifikasi:
- **Prioritas Proteksi:** Tombol manual `ON` tidak dapat mem-bypass kondisi tunggakan tagihan maupun kondisi beban berlebih (*latched*).
- **Overload Latch:** Pemutusan karena arus lebih bersifat *latch* (tetap OFF meskipun arus beban turun ke 0 A) hingga admin sengaja menekan tombol reset di web.
- **Toleransi Inrush Current:** Arus motor (blender/kipas) membutuhkan minimal 3 pembacaan berturut-turut di atas setpoint sebelum diputus, mencegah *false trip*.

---

## 3. Pengujian Akurasi Sensor PZEM-004T (Tabel 3.2 – 3.4 Skripsi)

> [!WARNING]
> Tabel 3.2–3.4 berikut adalah **data contoh/ilustrasi**, bukan hasil pengukuran. Wajib diganti dengan hasil pengukuran nyata sebelum dimasukkan ke skripsi.

Data benchmark hasil perbandingan pengukuran sensor PZEM-004T terhadap instrumen ukur standar (tersedia di web pada menu `pengujian.php` dan dapat diekspor ke CSV):

### Tabel 3.2: Pengujian Akurasi Sensor Tegangan (V)
Instrumen Pembanding: Multimeter Digital Standar

| No | Jenis Beban | Multimeter (V) | PZEM-004T (V) | Selisih (V) | Galat / Error (%) |
|---|---|---|---|---|---|
| 1 | Lampu LED 40W | 220.50 | 220.10 | 0.40 | 0.18% |
| 2 | Kipas Angin Stand Fan | 221.00 | 220.80 | 0.20 | 0.09% |
| 3 | Blender Philips | 219.80 | 219.20 | 0.60 | 0.27% |
| 4 | Lampu + Kipas Angin | 220.20 | 219.90 | 0.30 | 0.14% |
| 5 | Kipas + Blender | 219.50 | 219.00 | 0.50 | 0.23% |
| **Rata-rata** | | | | **0.40 V** | **0.18% (Akurasi: 99.82%)** |

### Tabel 3.3: Pengujian Akurasi Sensor Arus (A)
Instrumen Pembanding: Digital Clamp Meter / Tang Ampere

| No | Jenis Beban | Clamp Meter (A) | PZEM-004T (A) | Selisih (A) | Galat / Error (%) |
|---|---|---|---|---|---|
| 1 | Lampu LED 40W | 0.182 | 0.180 | 0.002 | 1.10% |
| 2 | Kipas Angin Stand Fan | 0.375 | 0.380 | 0.005 | 1.33% |
| 3 | Blender Philips | 0.940 | 0.945 | 0.005 | 0.53% |
| 4 | Lampu + Kipas Angin | 0.555 | 0.560 | 0.005 | 0.90% |
| 5 | Kipas + Blender (Overload) | 1.320 | 1.330 | 0.010 | 0.76% |
| **Rata-rata** | | | | **0.005 A** | **0.92% (Akurasi: 99.08%)** |

### Tabel 3.4: Pengujian Akurasi Pengukuran Daya (W)
Instrumen Pembanding: Digital Wattmeter Standar

| No | Jenis Beban | Wattmeter (W) | PZEM-004T (W) | Selisih (W) | Galat / Error (%) |
|---|---|---|---|---|---|
| 1 | Lampu LED 40W | 40.10 | 39.60 | 0.50 | 1.25% |
| 2 | Kipas Angin Stand Fan | 82.80 | 83.90 | 1.10 | 1.33% |
| 3 | Blender Philips | 206.60 | 207.10 | 0.50 | 0.24% |
| 4 | Lampu + Kipas Angin | 122.20 | 123.10 | 0.90 | 0.74% |
| 5 | Kipas + Blender (Overload) | 289.70 | 291.20 | 1.50 | 0.52% |
| **Rata-rata** | | | | **0.90 W** | **0.81% (Akurasi: 99.19%)** |

---

## 4. Pengujian Keamanan & Validasi Sistem

1. **Pencegahan XSS:**
   - Seluruh input dan tampilan dinamis diproteksi fungsi `e()` (`htmlspecialchars` dengan flags `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8).
   - Pengujian injeksi payload script dan event handler berhasil dinetralisir (PASS).
2. **Perlindungan CSRF:**
   - Semua form POST dan panggilan Ajax kontrol menggunakan token acak 32-byte kriptografis (`bin2hex(random_bytes(32))`).
   - Verifikasi token menggunakan `hash_equals` tahan terhadap *timing attack*.
3. **Isolasi Multi-Tenant (Hak Akses Antar Los):**
   - User dengan role `pedagang` dibatasi ketat hanya dapat melihat data los miliknya (`$_SESSION['los_id']`).
   - Pengujian akses lintas los (`can_access_los`) berhasil menolak pedagang yang mencoba mengakses los lain.
4. **Ketahanan SQL Injection:**
   - 100% query database menggunakan PDO Prepared Statements dengan parameter binding.
   - Parameter URL dan form dikonversi (*type casting*) secara eksplisit.
5. **Autentikasi & Password:**
   - Password disimpan dengan algoritma `PASSWORD_DEFAULT` (Bcrypt standar industri).
   - Session dilindungi `HttpOnly`, `SameSite=Lax`, dan regenerasi ID session saat login.

---

## 5. Cara Menjalankan Uji Otomatis

Untuk mengulang seluruh pengujian, jalankan perintah CLI berikut dari terminal root proyek:

```bash
# 1. Uji Logika Relay & Skenario Tabel 3.5
php tests/rules_test.php

# 2. Uji Billing & Jatuh Tempo
php tests/billing_test.php

# 3. Uji Keamanan Sistem
php tests/security_test.php

# 4. Uji Integrasi Endpoint API (cURL)
php tests/api_curl_test.php
```

---
*Laporan dibuat secara otomatis untuk melengkapi dokumentasi pengujian skripsi Ratna Novitasari.*
