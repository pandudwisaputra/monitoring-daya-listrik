-- ============================================================
-- Seed: Data awal untuk testing & pengembangan
-- Jalankan SETELAH schema.sql
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- -------------------------------------------------------
-- Pengaturan sistem (default values)
-- -------------------------------------------------------
INSERT INTO pengaturan (kunci, nilai) VALUES
  ('tarif_per_kwh',          '1444.70'),
  ('jatuh_tempo_hari',       '20'),
  ('telegram_token',         'GANTI_DENGAN_TOKEN_BOT_TELEGRAM'),
  ('telegram_chat_id',       'GANTI_DENGAN_CHAT_ID'),
  ('interval_kirim_detik',   '5'),
  ('offline_timeout_detik',  '30')
ON DUPLICATE KEY UPDATE nilai = VALUES(nilai);

-- -------------------------------------------------------
-- Los / Kios (3 kios foodcourt dengan api_key acak 32-hex)
-- -------------------------------------------------------
INSERT INTO los (id, nama_los, nama_pedagang, device_id, api_key, setpoint_arus, mode, relay_state, aktif) VALUES
  (1, 'Los A', 'Budi Santoso',  'LOS-01', 'a3f9c1d2e4b56780f1e2d3c4a5b6c7d8', 1.30, 'otomatis', 'ON', 1),
  (2, 'Los B', 'Siti Rahayu',   'LOS-02', 'b4e8d0c3f5a67891e2f3c4d5b6a7e8f9', 1.30, 'otomatis', 'ON', 1),
  (3, 'Los C', 'Ahmad Fauzi',   'LOS-03', 'c5f7e1d4a3b89012f3e4d5c6a7b8c9d0', 1.30, 'otomatis', 'ON', 1)
ON DUPLICATE KEY UPDATE nama_los = VALUES(nama_los);

-- -------------------------------------------------------
-- Users
-- Admin: username=admin, password awal=Admin@1234
-- Hash dibuat dengan: password_hash('Admin@1234', PASSWORD_BCRYPT)
-- WAJIB GANTI PASSWORD saat pertama login!
-- -------------------------------------------------------
INSERT INTO users (username, password_hash, role, los_id) VALUES
  ('admin',      '$2y$12$6RO71IfCihMgol8Xg6aXauL/tPohx.0dTPBwb.R5zEswhXgHru.HK', 'admin',    NULL),
  ('pedagang_a', '$2y$12$TzwSLgjh7SPwhH7EouHW0.k2BdNyVOFgUWIQ0sSumLjGbyLk0q.6m', 'pedagang', 1),
  ('pedagang_b', '$2y$12$AKo2R1/fQF.5e/koMCjQ2.2aI78odKhebE44q69eQHNkTnn7T/Jki', 'pedagang', 2),
  ('pedagang_c', '$2y$12$nj38axUa.IR6hx.aGXm79OxJLpnSPgnd49LVLp8gTC6rJ3bmtH95.', 'pedagang', 3)
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash);

-- Catatan password awal:
--   admin      -> Admin@1234  (WAJIB GANTI!)
--   pedagang_a -> Pedagang@1  (WAJIB GANTI!)
--   pedagang_b -> Pedagang@2  (WAJIB GANTI!)
--   pedagang_c -> Pedagang@3  (WAJIB GANTI!)

