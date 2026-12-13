<?php
// Partial: sidebar navigation (include di setiap halaman)
$current = basename($_SERVER['PHP_SELF'] ?? '');
?>
<aside class="sidebar" id="sidebar" role="navigation" aria-label="Navigasi utama">
  <div class="sidebar-brand">
    <img src="assets/img/madiun-city-emblem.svg" alt="Logo Kota Madiun" class="brand-logo" width="36" height="44">
    <h2>Monitoring<br><span style="color:var(--clr-primary)">Daya Listrik</span></h2>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-label">Menu</div>
    <a href="dashboard.php" class="nav-item <?= $current === 'dashboard.php' ? 'active' : '' ?>" id="nav-dashboard">
      Dashboard
    </a>
    <a href="notifikasi.php" class="nav-item <?= $current === 'notifikasi.php' ? 'active' : '' ?>" id="nav-notifikasi">
      Notifikasi
    </a>
    <a href="tagihan.php" class="nav-item <?= $current === 'tagihan.php' ? 'active' : '' ?>" id="nav-tagihan">
      Tagihan
    </a>
    <a href="riwayat.php" class="nav-item <?= $current === 'riwayat.php' ? 'active' : '' ?>" id="nav-riwayat">
      Riwayat
    </a>
    <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
    <div class="nav-label">Admin</div>
    <a href="kelola_los.php" class="nav-item <?= $current === 'kelola_los.php' ? 'active' : '' ?>" id="nav-kelola-los">
      Kelola Los
    </a>
    <a href="pengaturan.php" class="nav-item <?= $current === 'pengaturan.php' ? 'active' : '' ?>" id="nav-pengaturan">
      Pengaturan
    </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="user-badge">
      <div class="avatar"><?= e(strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1))) ?></div>
      <div>
        <div style="font-weight:600;font-size:0.875rem"><?= e($_SESSION['username'] ?? '') ?></div>
        <div style="font-size:0.75rem;color:var(--clr-text-dim)"><?= e(ucfirst($_SESSION['role'] ?? '')) ?></div>
      </div>
      <a href="logout.php" class="btn btn-sm btn-secondary" style="margin-left:auto" title="Keluar" id="btn-logout">Keluar</a>
    </div>
  </div>
</aside>
