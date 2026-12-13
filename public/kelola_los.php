<?php
// ============================================================
// public/kelola_los.php – Halaman Manajemen Los (Admin Only)
// ============================================================

declare(strict_types=1);

$appDir = dirname(__DIR__) . '/app';
require_once $appDir . '/config.php';
require_once $appDir . '/db.php';
require_once $appDir . '/helpers.php';
require_once $appDir . '/auth.php';
require_once $appDir . '/billing.php';
require_once $appDir . '/telegram.php';

session_bootstrap();
require_admin();

$pdo = db();
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $aksi = $_POST['aksi'] ?? '';

    // ---- Tambah Los & Akun Pedagang ----
    if ($aksi === 'tambah_los') {
        $nama_los          = trim($_POST['nama_los'] ?? '');
        $nama_pedagang     = trim($_POST['nama_pedagang'] ?? '');
        $device_id         = trim($_POST['device_id'] ?? '');
        $setpoint          = (float) ($_POST['setpoint_arus'] ?? 1.30);
        $telegram_chat_id  = trim($_POST['telegram_chat_id'] ?? '');
        $telegram_chat_id  = ($telegram_chat_id !== '') ? $telegram_chat_id : null;
        $username_pedagang = trim($_POST['username_pedagang'] ?? '');
        $password_pedagang = $_POST['password_pedagang'] ?? 'Pedagang@123';
        if ($password_pedagang === '') {
            $password_pedagang = 'Pedagang@123';
        }

        if ($setpoint <= 0) {
            $setpoint = 1.30;
        }

        if ($nama_los && $nama_pedagang && $device_id && $username_pedagang) {
            if (strlen($username_pedagang) < 3) {
                $error = 'Username minimal 3 karakter.';
            } elseif (strlen($password_pedagang) < 6) {
                $error = 'Password pedagang minimal 6 karakter.';
            } else {
                // Cek ketersediaan username
                $cekU = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                $cekU->execute([$username_pedagang]);
                if ($cekU->fetch()) {
                    $error = "Username '{$username_pedagang}' sudah digunakan. Silakan gunakan username lain.";
                } else {
                    $api_key = bin2hex(random_bytes(16));
                    try {
                        $pdo->beginTransaction();

                        // 1. Tambah baris Los
                        $stmtLos = $pdo->prepare(
                            'INSERT INTO los (nama_los, nama_pedagang, device_id, api_key, telegram_chat_id, setpoint_arus) VALUES (?,?,?,?,?,?)'
                        );
                        $stmtLos->execute([$nama_los, $nama_pedagang, $device_id, $api_key, $telegram_chat_id, $setpoint]);
                        $los_id = (int) $pdo->lastInsertId();

                        // 2. Tambah Akun Login Pedagang
                        $hash = password_hash($password_pedagang, PASSWORD_BCRYPT);
                        $stmtUser = $pdo->prepare(
                            'INSERT INTO users (username, password_hash, role, los_id) VALUES (?, ?, \'pedagang\', ?)'
                        );
                        $stmtUser->execute([$username_pedagang, $hash, $los_id]);

                        // 3. Inisialisasi tagihan periode berjalan
                        ambil_atau_buat_tagihan($los_id, date('Y-m'));

                        $pdo->commit();
                        $success = "Los '{$nama_los}' dan akun pedagang '{$username_pedagang}' berhasil dibuat! Password: {$password_pedagang} | API Key: {$api_key}";
                    } catch (\PDOException $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        if ($e->getCode() === '23000') {
                            $error = 'Device ID atau Username sudah terdaftar. Gunakan yang lain.';
                        } else {
                            $error = 'Gagal menambahkan los: ' . $e->getMessage();
                        }
                    }
                }
            }
        } else {
            $error = 'Semua field wajib diisi termasuk username akun pedagang.';
        }
    }

    // ---- Ubah Los ----
    elseif ($aksi === 'ubah_los') {
        $los_id           = (int) ($_POST['los_id'] ?? 0);
        $nama_los         = trim($_POST['nama_los'] ?? '');
        $nama_pedagang    = trim($_POST['nama_pedagang'] ?? '');
        $device_id        = trim($_POST['device_id'] ?? '');
        $setpoint         = (float) ($_POST['setpoint_arus'] ?? 1.30);
        $telegram_chat_id = trim($_POST['telegram_chat_id'] ?? '');
        $telegram_chat_id = ($telegram_chat_id !== '') ? $telegram_chat_id : null;
        if ($setpoint <= 0) {
            $setpoint = 1.30;
        }

        if ($los_id > 0 && $nama_los && $nama_pedagang && $device_id) {
            try {
                $pdo->prepare(
                    'UPDATE los SET nama_los = ?, nama_pedagang = ?, device_id = ?, telegram_chat_id = ?, setpoint_arus = ? WHERE id = ?'
                )->execute([$nama_los, $nama_pedagang, $device_id, $telegram_chat_id, $setpoint, $los_id]);
                $success = "Data Los '{$nama_los}' berhasil diperbarui.";
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') {
                    $error = 'Device ID sudah digunakan oleh los lain.';
                } else {
                    $error = 'Gagal memperbarui los: ' . $e->getMessage();
                }
            }
        } else {
            $error = 'Semua field wajib diisi.';
        }
    }

    // ---- Simpan / Reset Akun Pedagang ----
    elseif ($aksi === 'simpan_akun_pedagang') {
        $los_id   = (int) ($_POST['los_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($los_id > 0 && $username && $password) {
            if (strlen($username) < 3) {
                $error = 'Username minimal 3 karakter.';
            } elseif (strlen($password) < 6) {
                $error = 'Password minimal 6 karakter.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                // Cek user yang sudah terikat ke los ini
                $stmtCheck = $pdo->prepare('SELECT id FROM users WHERE los_id = ? AND role = \'pedagang\' LIMIT 1');
                $stmtCheck->execute([$los_id]);
                $existingUser = $stmtCheck->fetch();

                if ($existingUser) {
                    $cekU = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1');
                    $cekU->execute([$username, $existingUser['id']]);
                    if ($cekU->fetch()) {
                        $error = "Username '{$username}' sudah digunakan akun lain.";
                    } else {
                        $pdo->prepare('UPDATE users SET username = ?, password_hash = ? WHERE id = ?')
                            ->execute([$username, $hash, $existingUser['id']]);
                        $success = "Kredensial login pedagang '{$username}' berhasil diperbarui.";
                    }
                } else {
                    $cekU = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                    $cekU->execute([$username]);
                    if ($cekU->fetch()) {
                        $error = "Username '{$username}' sudah digunakan akun lain.";
                    } else {
                        $pdo->prepare('INSERT INTO users (username, password_hash, role, los_id) VALUES (?, ?, \'pedagang\', ?)')
                            ->execute([$username, $hash, $los_id]);
                        $success = "Akun login pedagang '{$username}' berhasil dibuat.";
                    }
                }
            }
        } else {
            $error = 'Username dan password wajib diisi.';
        }
    }

    // ---- Hapus Los ----
    elseif ($aksi === 'hapus_los') {
        $los_id = (int) ($_POST['los_id'] ?? 0);
        if ($los_id > 0) {
            $checkStmt = $pdo->prepare('SELECT nama_los FROM los WHERE id = ? LIMIT 1');
            $checkStmt->execute([$los_id]);
            $losRow = $checkStmt->fetch();
            if ($losRow) {
                try {
                    $pdo->beginTransaction();
                    // Hapus akun pedagang terkait los ini
                    $pdo->prepare("DELETE FROM users WHERE los_id = ? AND role = 'pedagang'")->execute([$los_id]);
                    // Hapus data riwayat terkait
                    $pdo->prepare('DELETE FROM log_kontrol WHERE los_id = ?')->execute([$los_id]);
                    $pdo->prepare('DELETE FROM notifikasi WHERE los_id = ?')->execute([$los_id]);
                    $pdo->prepare('DELETE FROM pengukuran WHERE los_id = ?')->execute([$los_id]);
                    $pdo->prepare('DELETE FROM tagihan WHERE los_id = ?')->execute([$los_id]);
                    // Hapus baris los
                    $pdo->prepare('DELETE FROM los WHERE id = ?')->execute([$los_id]);
                    $pdo->commit();
                    $success = "Los '{$losRow['nama_los']}' (ID: {$los_id}) dan akun pedagang terkait berhasil dihapus.";
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Gagal menghapus los: ' . $e->getMessage();
                }
            } else {
                $error = 'Los tidak ditemukan.';
            }
        } else {
            $error = 'ID Los tidak valid.';
        }
    }

    // ---- Regenerasi API Key ----
    elseif ($aksi === 'regen_api_key') {
        $los_id = (int) ($_POST['los_id'] ?? 0);
        if ($los_id > 0) {
            $new_key = bin2hex(random_bytes(16));
            $pdo->prepare('UPDATE los SET api_key = ? WHERE id = ?')->execute([$new_key, $los_id]);
            $success = "API Key baru: {$new_key}";
        }
    }

    // ---- Tes Telegram per Los ----
    elseif ($aksi === 'tes_telegram_los') {
        $los_id = (int) ($_POST['los_id'] ?? 0);
        if ($los_id > 0) {
            $st = $pdo->prepare('SELECT nama_los, telegram_chat_id FROM los WHERE id = ? LIMIT 1');
            $st->execute([$los_id]);
            $row = $st->fetch();
            if ($row && !empty($row['telegram_chat_id'])) {
                $res = tes_telegram($row['telegram_chat_id'], $row['nama_los']);
                if ($res['ok']) $success = $res['pesan'];
                else $error = $res['pesan'];
            } else {
                $error = 'Chat ID Telegram untuk los ini belum diisi.';
            }
        }
    }
}

// Ambil data los beserta akun pedagangnya
$stmt = $pdo->query(
    'SELECT l.*, u.username AS user_pedagang, u.id AS user_id
     FROM los l
     LEFT JOIN users u ON u.los_id = l.id AND u.role = \'pedagang\'
     ORDER BY l.id ASC'
);
$los_list = $stmt->fetchAll();
$total_los = count($los_list);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Kelola Los – Monitoring Daya Listrik</title>
  <meta name="description" content="Manajemen los pasar, pedagang, device ESP32, setpoint arus, dan API Key.">
  <link rel="icon" type="image/svg+xml" href="assets/img/madiun-city-emblem.svg">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="overlay" id="overlay"></div>
<div class="layout">

  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="main-content">
    <header class="topbar">
      <div class="flex gap-sm" style="align-items:center">
        <button class="hamburger" id="hamburger" aria-label="Toggle menu"><span></span><span></span><span></span></button>
        <span class="topbar-title">Kelola Los</span>
      </div>
    </header>

    <main class="page-body">
      <div class="page-header">
        <div>
          <h1>Kelola Los</h1>
          <div class="subtitle">Manajemen data los, pedagang, perangkat ESP32, dan batas arus</div>
        </div>
      </div>

      <?php if ($success): ?>
      <div class="alert alert-success mb-lg" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">
        <span><?= e($success) ?></span>
        <?php if (preg_match('/[a-f0-9]{32}/', $success, $m)): ?>
        <button type="button" class="btn btn-sm btn-secondary" style="padding:2px 8px;font-size:0.7rem;line-height:1.2" onclick="copyApiKey('<?= e($m[0]) ?>', this)">Salin</button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if ($error): ?>
      <div class="alert alert-error mb-lg"><?= e($error) ?></div>
      <?php endif; ?>

      <!-- Tabel Daftar Los -->
      <div class="card mb-lg">
        <div class="card-header">
          <h2 class="card-title">Daftar Los &amp; Kredensial Perangkat</h2>
        </div>
        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th style="width:40px;text-align:center">ID</th>
                <th>Nama Los</th>
                <th>Pedagang</th>
                <th>Akun Login</th>
                <th>Telegram Chat ID</th>
                <th>Device ID</th>
                <th style="text-align:center">Batas Arus</th>
                <th>API Key</th>
                <th style="text-align:center;white-space:nowrap;min-width:240px">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($los_list)): ?>
              <tr>
                <td colspan="9" style="text-align:center;padding:2rem" class="text-muted">
                  Belum ada data los terdaftar. Silakan tambahkan los baru di bawah.
                </td>
              </tr>
              <?php endif; ?>

              <?php foreach ($los_list as $los): ?>
              <tr>
                <td style="text-align:center"><?= e($los['id']) ?></td>
                <td><strong><?= e($los['nama_los']) ?></strong></td>
                <td><?= e($los['nama_pedagang']) ?></td>
                <td style="white-space:nowrap">
                  <?php if (!empty($los['user_pedagang'])): ?>
                    <span class="badge badge-primary"><?= e($los['user_pedagang']) ?></span>
                    <button type="button" class="btn btn-sm btn-secondary" style="padding:2px 7px;font-size:0.7rem;margin-left:4px"
                            onclick="openAkunModal(<?= (int)$los['id'] ?>, '<?= e(addslashes($los['nama_los'])) ?>', '<?= e(addslashes($los['user_pedagang'])) ?>')"
                            title="Reset Password Pedagang">Reset</button>
                  <?php else: ?>
                    <span class="badge badge-warning">Belum ada</span>
                    <button type="button" class="btn btn-sm btn-primary" style="padding:2px 7px;font-size:0.7rem;margin-left:4px"
                            onclick="openAkunModal(<?= (int)$los['id'] ?>, '<?= e(addslashes($los['nama_los'])) ?>', '')"
                            title="Buat Akun Pedagang">+ Akun</button>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <?php if (!empty($los['telegram_chat_id'])): ?>
                    <code style="font-size:0.78rem"><?= e($los['telegram_chat_id']) ?></code>
                    <form method="POST" style="display:inline;margin:0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="tes_telegram_los">
                      <input type="hidden" name="los_id" value="<?= $los['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-secondary" style="padding:2px 7px;font-size:0.7rem;margin-left:4px"
                              title="Kirim pesan tes ke Telegram pedagang ini">Tes</button>
                    </form>
                  <?php else: ?>
                    <span class="text-dim text-sm">Belum diisi</span>
                  <?php endif; ?>
                </td>
                <td><code><?= e($los['device_id']) ?></code></td>
                <td style="text-align:center">
                  <span class="badge badge-info"><?= number_format((float)$los['setpoint_arus'], 2, ',', '.') ?> A</span>
                </td>
                <td style="white-space:nowrap">
                  <div style="display:inline-flex;align-items:center;gap:6px">
                    <code style="font-size:0.75rem;max-width:140px;display:inline-block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:middle" title="<?= e($los['api_key']) ?>">
                      <?= e($los['api_key']) ?>
                    </code>
                    <button type="button" class="btn btn-sm btn-secondary" style="padding:2px 8px;font-size:0.7rem;line-height:1.2" onclick="copyApiKey('<?= e($los['api_key']) ?>', this)" title="Salin API Key">Salin</button>
                  </div>
                </td>
                <td style="text-align:center;white-space:nowrap">
                  <div style="display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap">
                    <button type="button" class="btn btn-sm btn-secondary"
                            onclick="openEditModal(<?= htmlspecialchars(json_encode($los), ENT_QUOTES, 'UTF-8') ?>)"
                            title="Ubah nama los, pedagang, Device ID, atau batas arus">Ubah</button>

                    <form method="POST" style="display:inline;margin:0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="regen_api_key">
                      <input type="hidden" name="los_id" value="<?= $los['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-warning"
                              onclick="return confirm('Regenerasi API Key untuk <?= e($los['nama_los']) ?>? Firmware ESP32 harus diupdate dengan key baru!')"
                              id="btn-regen-<?= $los['id'] ?>" title="Regenerasi API Key">Regen Key</button>
                    </form>

                    <form method="POST" style="display:inline;margin:0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="hapus_los">
                      <input type="hidden" name="los_id" value="<?= $los['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-danger"
                              onclick="return confirm('PERINGATAN: Apakah Anda yakin ingin MENGHAPUS <?= e($los['nama_los']) ?>?\n\nSemua riwayat pengukuran, tagihan, dan akun pedagang terkait los ini akan ikut terhapus secara permanen!')"
                              id="btn-hapus-<?= $los['id'] ?>" title="Hapus los secara permanen">Hapus</button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Form Tambah Los Baru -->
      <div class="card mb-lg" id="tambah-los-card">
        <div class="card-header">
          <h2 class="card-title">Tambah Los &amp; Akun Pedagang Baru</h2>
        </div>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="tambah_los">
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-bottom:1rem">
            <div class="form-group" style="margin:0">
              <label for="nama_los">Nama Los</label>
              <input type="text" id="nama_los" name="nama_los" placeholder="Masukkan Nama Los" required>
            </div>
            <div class="form-group" style="margin:0">
              <label for="nama_pedagang">Nama Pedagang</label>
              <input type="text" id="nama_pedagang" name="nama_pedagang" placeholder="Masukkan Nama Pedagang" required>
            </div>
            <div class="form-group" style="margin:0">
              <label for="device_id">Device ID (ESP32)</label>
              <input type="text" id="device_id" name="device_id" placeholder="Masukkan Device ID" required>
            </div>
            <div class="form-group" style="margin:0">
              <label for="setpoint_arus">Batas Arus (Ampere)</label>
              <input type="number" id="setpoint_arus" name="setpoint_arus" step="0.01" min="0.0001" max="50" value="1.70" required>
            </div>
            <div class="form-group" style="margin:0">
              <label for="telegram_chat_id">Telegram Chat ID (Opsional)</label>
              <input type="text" id="telegram_chat_id" name="telegram_chat_id" placeholder="Contoh: 1359729975">
            </div>
          </div>

          <div style="padding:1rem;background:var(--clr-bg-alt);border:1px solid var(--clr-border);border-radius:var(--radius-md);margin-bottom:1.25rem">
            <div style="font-weight:600;font-size:0.9rem;margin-bottom:0.75rem;color:var(--clr-primary)">
              Kredensial Akun Login Pedagang
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
              <div class="form-group" style="margin:0">
                <label for="username_pedagang">Username Pedagang</label>
                <input type="text" id="username_pedagang" name="username_pedagang" placeholder="Masukkan Username" required autocomplete="off">
              </div>
              <div class="form-group" style="margin:0">
                <label for="password_pedagang">Password Pedagang</label>
                <input type="text" id="password_pedagang" name="password_pedagang" placeholder="Minimal 6 karakter" required autocomplete="off">
                <span class="text-dim text-sm" style="display:block;margin-top:4px"></span>
              </div>
            </div>
          </div>

          <button type="submit" class="btn btn-primary" id="btn-tambah-los">Tambah Los &amp; Akun Pedagang</button>
        </form>
      </div>

    </main>
  </div>
</div>

<!-- Modal Dialog Ubah Los -->
<dialog id="modal-edit-los" style="background:var(--clr-bg-card);color:var(--clr-text);border:1px solid var(--clr-border);border-radius:var(--radius-md);padding:1.5rem;max-width:500px;width:92%;box-shadow:var(--shadow-lg);margin:auto">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem;border-bottom:1px solid var(--clr-border);padding-bottom:0.75rem">
    <h3 style="margin:0;font-size:1.1rem">Ubah Data Los</h3>
    <button type="button" onclick="document.getElementById('modal-edit-los').close()" class="btn btn-sm btn-secondary" style="padding:2px 8px;border-radius:50%">&times;</button>
  </div>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="ubah_los">
    <input type="hidden" name="los_id" id="edit_los_id">

    <div class="form-group mb-md">
      <label for="edit_nama_los">Nama Los</label>
      <input type="text" id="edit_nama_los" name="nama_los" required>
    </div>
    <div class="form-group mb-md">
      <label for="edit_nama_pedagang">Nama Pedagang</label>
      <input type="text" id="edit_nama_pedagang" name="nama_pedagang" required>
    </div>
    <div class="form-group mb-md">
      <label for="edit_device_id">Device ID</label>
      <input type="text" id="edit_device_id" name="device_id" required>
    </div>
    <div class="form-group mb-md">
      <label for="edit_setpoint_arus">Batas Arus (Ampere)</label>
      <input type="number" id="edit_setpoint_arus" name="setpoint_arus" step="0.01" min="0.1" max="50" required>
    </div>
    <div class="form-group mb-lg">
      <label for="edit_telegram_chat_id">Telegram Chat ID (Opsional)</label>
      <input type="text" id="edit_telegram_chat_id" name="telegram_chat_id" placeholder="Contoh: 1359729975">
      <span class="text-dim text-sm" style="display:block;margin-top:4px">Pedagang harus mengirim <code>/start</code> ke bot terlebih dahulu agar notifikasi dapat diterima.</span>
    </div>

    <div style="display:flex;justify-content:flex-end;gap:0.75rem">
      <button type="button" onclick="document.getElementById('modal-edit-los').close()" class="btn btn-secondary">Batal</button>
      <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </div>
  </form>
</dialog>

<!-- Modal Dialog Kelola / Reset Akun Pedagang -->
<dialog id="modal-akun-pedagang" style="background:var(--clr-bg-card);color:var(--clr-text);border:1px solid var(--clr-border);border-radius:var(--radius-md);padding:1.5rem;max-width:440px;width:92%;box-shadow:var(--shadow-lg);margin:auto">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem;border-bottom:1px solid var(--clr-border);padding-bottom:0.75rem">
    <h3 style="margin:0;font-size:1.1rem" id="modal-akun-title">Akun Pedagang</h3>
    <button type="button" onclick="document.getElementById('modal-akun-pedagang').close()" class="btn btn-sm btn-secondary" style="padding:2px 8px;border-radius:50%">&times;</button>
  </div>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="simpan_akun_pedagang">
    <input type="hidden" name="los_id" id="akun_los_id">

    <div class="form-group mb-md">
      <label for="akun_username">Username Pedagang</label>
      <input type="text" id="akun_username" name="username" required autocomplete="off">
    </div>
    <div class="form-group mb-lg">
      <label for="akun_password">Password Baru</label>
      <input type="text" id="akun_password" name="password" placeholder="Masukkan password baru (min. 6 karakter)" required autocomplete="off">
      <span class="text-dim text-sm" style="display:block;margin-top:4px">Minimal 6 karakter (contoh: <code>Pedagang@123</code>)</span>
    </div>

    <div style="display:flex;justify-content:flex-end;gap:0.75rem">
      <button type="button" onclick="document.getElementById('modal-akun-pedagang').close()" class="btn btn-secondary">Batal</button>
      <button type="submit" class="btn btn-primary">Simpan Akun</button>
    </div>
  </form>
</dialog>

<script src="assets/js/riwayat.js"></script><!-- reuse sidebar toggle -->
<script>
function openEditModal(los) {
  document.getElementById('edit_los_id').value = los.id;
  document.getElementById('edit_nama_los').value = los.nama_los;
  document.getElementById('edit_nama_pedagang').value = los.nama_pedagang;
  document.getElementById('edit_device_id').value = los.device_id;
  document.getElementById('edit_setpoint_arus').value = parseFloat(los.setpoint_arus || 1.30).toFixed(2);
  document.getElementById('edit_telegram_chat_id').value = los.telegram_chat_id || '';
  const modal = document.getElementById('modal-edit-los');
  if (typeof modal.showModal === 'function') {
    modal.showModal();
  } else {
    modal.setAttribute('open', '');
  }
}

function openAkunModal(losId, namaLos, username) {
  document.getElementById('akun_los_id').value = losId;
  document.getElementById('akun_username').value = username || '';
  document.getElementById('akun_password').value = 'Pedagang@123';
  document.getElementById('modal-akun-title').textContent = username ? ('Reset Password Pedagang - ' + namaLos) : ('Buat Akun Pedagang - ' + namaLos);
  const modal = document.getElementById('modal-akun-pedagang');
  if (typeof modal.showModal === 'function') {
    modal.showModal();
  } else {
    modal.setAttribute('open', '');
  }
}

function copyApiKey(text, btn) {
  function onSuccess() {
    const origText = btn.textContent;
    btn.textContent = 'Tersalin!';
    btn.classList.add('btn-primary');
    btn.classList.remove('btn-secondary');
    setTimeout(() => {
      btn.textContent = origText;
      btn.classList.remove('btn-primary');
      btn.classList.add('btn-secondary');
    }, 1500);
  }

  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(onSuccess).catch(() => fallbackCopy(text, onSuccess));
  } else {
    fallbackCopy(text, onSuccess);
  }
}

function fallbackCopy(text, callback) {
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.style.position = 'fixed';
  ta.style.left = '-9999px';
  ta.style.top = '0';
  document.body.appendChild(ta);
  ta.focus();
  ta.select();
  try {
    const ok = document.execCommand('copy');
    if (ok && typeof callback === 'function') {
      callback();
    }
  } catch (err) {
    console.error('Fallback copy failed', err);
  }
  document.body.removeChild(ta);
}
</script>
</body>
</html>
