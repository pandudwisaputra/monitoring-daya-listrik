-- ============================================================
-- Schema: Monitoring Daya Listrik & Pemutus Daya Otomatis IoT
-- Engine: InnoDB | Charset: utf8mb4 | Timezone: Asia/Jakarta
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET foreign_key_checks = 0;

-- -------------------------------------------------------
-- Table: users
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  username    VARCHAR(50)  UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role        ENUM('admin','pedagang') NOT NULL,
  los_id      INT NULL,                        -- diisi untuk role pedagang
  created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- Table: los
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS los (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  nama_los         VARCHAR(100) NOT NULL,
  nama_pedagang    VARCHAR(100) NOT NULL,
  device_id        VARCHAR(50)  UNIQUE NOT NULL,
  api_key          VARCHAR(64)  NOT NULL,           -- per perangkat, 32-hex
  telegram_chat_id VARCHAR(50)  NULL,               -- Chat ID Telegram khusus pedagang los ini
  setpoint_arus    DECIMAL(5,2) NOT NULL DEFAULT 1.30,
  mode             ENUM('otomatis','manual') NOT NULL DEFAULT 'otomatis',
  perintah_manual  ENUM('ON','OFF')         NOT NULL DEFAULT 'ON',
  overload_latched TINYINT(1)               NOT NULL DEFAULT 0,
  relay_state      ENUM('ON','OFF')         NOT NULL DEFAULT 'ON',   -- state terakhir ESP32
  last_seen        DATETIME NULL,
  aktif            TINYINT(1)               NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- Table: pengukuran
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengukuran (
  id          BIGINT AUTO_INCREMENT PRIMARY KEY,
  los_id      INT            NOT NULL,
  waktu       DATETIME       NOT NULL,
  tegangan    DECIMAL(6,2),
  arus        DECIMAL(6,3),
  daya        DECIMAL(8,2),
  energi_kwh  DECIMAL(10,3),                         -- nilai kumulatif dari PZEM
  delta_kwh   DECIMAL(10,4)  NOT NULL DEFAULT 0,     -- selisih dari data sebelumnya
  INDEX idx_los_waktu (los_id, waktu),
  FOREIGN KEY (los_id) REFERENCES los(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- Table: tagihan
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS tagihan (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  los_id       INT            NOT NULL,
  periode      CHAR(7)        NOT NULL,              -- 'YYYY-MM'
  kwh_terpakai DECIMAL(10,3)  NOT NULL DEFAULT 0,
  tarif_per_kwh DECIMAL(10,2) NOT NULL,
  biaya        DECIMAL(12,2)  NOT NULL DEFAULT 0,
  jatuh_tempo  DATE           NOT NULL,
  status       ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
  tanggal_bayar DATETIME NULL,
  UNIQUE KEY uq_los_periode (los_id, periode),
  FOREIGN KEY (los_id) REFERENCES los(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- Table: log_kontrol
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS log_kontrol (
  id             BIGINT AUTO_INCREMENT PRIMARY KEY,
  los_id         INT                NOT NULL,
  aksi           ENUM('ON','OFF')   NOT NULL,
  sumber         ENUM('manual','tenggat','overload','reset') NOT NULL,
  user_id        INT NULL,
  perintah_at    DATETIME(3)        NOT NULL,
  ack_at         DATETIME(3) NULL,                   -- saat ESP32 melaporkan relay berubah
  respon_ms      INT NULL,                           -- ack_at - perintah_at (bahan Tabel 3.5)
  kondisi_bayar  ENUM('lunas','belum') NULL,
  arus_saat_itu  DECIMAL(6,3) NULL,
  INDEX idx_log_los_waktu (los_id, perintah_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- Table: notifikasi
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifikasi (
  id       BIGINT AUTO_INCREMENT PRIMARY KEY,
  los_id   INT                               NOT NULL,
  jenis    ENUM('overload','tunggakan','info') NOT NULL,
  pesan    TEXT                              NOT NULL,
  terkirim TINYINT(1)                        NOT NULL DEFAULT 0,
  waktu    DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_los_waktu (los_id, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------
-- Table: pengaturan
-- Kunci: tarif_per_kwh, jatuh_tempo_hari, telegram_token,
--        telegram_chat_id, interval_kirim_detik, offline_timeout_detik
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengaturan (
  kunci VARCHAR(50)  PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;
