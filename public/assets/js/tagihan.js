// ============================================================
// tagihan.js – Aksi tandai lunas
// ============================================================
(() => {
  'use strict';

  // Sidebar toggle
  const hamburger = document.getElementById('hamburger');
  const sidebar   = document.getElementById('sidebar');
  const overlay   = document.getElementById('overlay');
  if (hamburger) {
    hamburger.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      overlay.classList.toggle('active');
    });
  }
  if (overlay) {
    overlay.addEventListener('click', () => {
      sidebar.classList.remove('open');
      overlay.classList.remove('active');
    });
  }

  // Tandai lunas
  document.querySelectorAll('.btn-tandai-lunas').forEach(btn => {
    btn.addEventListener('click', async () => {
      const id     = parseInt(btn.dataset.id, 10);
      const los_id = parseInt(btn.dataset.los, 10);

      if (!confirm('Tandai tagihan ini sebagai LUNAS?')) return;

      btn.disabled = true;
      btn.textContent = '...';

      try {
        const res = await Api.post('api/tagihan_bayar.php', { tagihan_id: id, los_id });
        if (res.ok) {
          window.location.reload();
        } else {
          alert('Gagal: ' + (res.error || 'Error'));
          btn.disabled = false;
          btn.textContent = 'Tandai Lunas';
        }
      } catch (e) {
        alert('Error: ' + e.message);
        btn.disabled = false;
        btn.textContent = 'Tandai Lunas';
      }
    });
  });
})();
