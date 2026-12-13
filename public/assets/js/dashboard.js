// ============================================================
// dashboard.js – Logika polling & render kartu los
// ============================================================

(() => {
  'use strict';

  const POLL_INTERVAL = 4000; // ms
  let pollTimer = null;
  let pendingActions = {}; // los_id -> perintah yang sedang ditunggu
  const chartCleanups = {};
  const tooltip = document.getElementById('chart-tooltip');

  // ---- Sidebar toggle (mobile) ----
  const hamburger = document.getElementById('hamburger');
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('overlay');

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

  // ---- Polling ----
  function startPolling() {
    fetchLive();
    pollTimer = setInterval(() => {
      if (document.visibilityState === 'visible') fetchLive();
    }, POLL_INTERVAL);
  }

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
      fetchLive();
    }
  });

  async function fetchLive() {
    try {
      const json = await Api.get('api/live.php');
      if (json.ok) {
        renderLosCards(json.los);
        renderNotifications(json.notifikasi || []);
      }
    } catch (e) {
      console.warn('Polling error:', e);
    }
  }

  // ---- Render Los Cards ----
  function renderLosCards(losList) {
    const container = document.getElementById('los-container');
    if (!container) return;

    // Hapus placeholder loading saat data berhasil diterima
    const loadingEl = document.getElementById('los-loading') || container.querySelector('.card:not(.los-card)');
    if (loadingEl) {
      loadingEl.remove();
    }

    if (!losList || losList.length === 0) {
      if (!document.getElementById('los-empty')) {
        container.innerHTML = '<div class="card" id="los-empty" style="grid-column:1/-1;text-align:center;padding:3rem"><p class="text-muted">Belum ada data los terdaftar.</p></div>';
      }
      return;
    }

    // Hapus kartu los yang sudah dihapus / tidak ada lagi di data
    const activeIds = new Set(losList.map(l => String(l.id)));
    container.querySelectorAll('.los-card').forEach(card => {
      const id = card.id.replace('los-card-', '');
      if (!activeIds.has(id)) {
        card.remove();
      }
    });

    losList.forEach(los => {
      let card = document.getElementById(`los-card-${los.id}`);
      if (!card) {
        card = buildCard(los);
        container.appendChild(card);
      } else {
        updateCard(card, los);
      }
    });

    // Fetch grafik untuk setiap los (hanya sekali atau jika data baru)
    losList.forEach(los => loadChart(los.id));
  }

  function buildCard(los) {
    const card = document.createElement('div');
    card.className = 'los-card';
    card.id = `los-card-${los.id}`;
    card.innerHTML = cardInnerHTML(los);
    bindCardEvents(card, los);
    return card;
  }

  function updateCard(card, los) {
    // Update class status
    card.className = 'los-card ' + statusClass(los);

    // Perbarui nilai-nilai di dalam kartu
    setText(card, '.js-tegangan', fmt(los.tegangan, 1) + ' V');
    setText(card, '.js-arus', fmt(los.arus, 3) + ' A');
    setText(card, '.js-daya', fmt(los.daya, 1) + ' W');
    setText(card, '.js-kwh', fmt(los.kwh_bulan_ini, 3) + ' kWh');
    setText(card, '.js-biaya', rupiah(los.biaya_berjalan));
    setText(card, '.js-last-seen', los.last_seen ? relativeTime(los.last_seen) : '-');

    setHTML(card, '.js-badge-relay', badgeRelay(los));
    setHTML(card, '.js-badge-bayar', badgeBayar(los));
    setHTML(card, '.js-badge-mode', badgeMode(los));
    setHTML(card, '.js-badge-online', badgeOnline(los));

    updateButtons(card, los);

    // Tegangan abnormal
    const warn = card.querySelector('.js-tegangan-warn');
    if (warn) warn.style.display = los.tegangan_abnormal ? '' : 'none';

    // Cek apakah perintah kita sudah dieksekusi
    if (pendingActions[los.id]) {
      if (los.relay_state === pendingActions[los.id]) {
        delete pendingActions[los.id];
        enableButtons(card, los);
      }
    }
  }

  function cardInnerHTML(los) {
    return `
      <div class="los-card-header">
        <div>
          <div class="los-card-title">${e(los.nama_los)}</div>
          <div class="los-card-sub">${e(los.nama_pedagang)}</div>
          <div class="los-card-sub text-dim" style="margin-top:2px;font-size:0.7rem">${e(los.device_id)}</div>
        </div>
        <div>
          <span class="js-badge-online">${badgeOnline(los)}</span>
        </div>
      </div>

      <div class="badge-group">
        <span class="js-badge-relay">${badgeRelay(los)}</span>
        <span class="js-badge-bayar">${badgeBayar(los)}</span>
        <span class="js-badge-mode">${badgeMode(los)}</span>
      </div>

      <div class="metrics-grid">
        <div class="metric-item">
          <div class="metric-label">Tegangan</div>
          <div class="metric-value js-tegangan">${fmt(los.tegangan, 1)} <span class="metric-unit">V</span></div>
        </div>
        <div class="metric-item">
          <div class="metric-label">Arus</div>
          <div class="metric-value js-arus">${fmt(los.arus, 3)} <span class="metric-unit">A</span></div>
        </div>
        <div class="metric-item">
          <div class="metric-label">Daya</div>
          <div class="metric-value js-daya">${fmt(los.daya, 1)} <span class="metric-unit">W</span></div>
        </div>
        <div class="metric-item">
          <div class="metric-label">kWh Bulan Ini</div>
          <div class="metric-value js-kwh">${fmt(los.kwh_bulan_ini, 3)} <span class="metric-unit">kWh</span></div>
        </div>
      </div>

      <div class="metric-item" style="margin-bottom:0.75rem">
        <div class="metric-label">Estimasi Biaya Bulan Ini</div>
        <div class="metric-value js-biaya" style="color:var(--clr-primary)">${rupiah(los.biaya_berjalan)}</div>
      </div>

      <div class="last-seen-row">
        Terakhir aktif: <span class="js-last-seen">${los.last_seen ? relativeTime(los.last_seen) : '-'}</span>
      </div>

      <div class="js-tegangan-warn alert alert-warning mt-sm" style="display:${los.tegangan_abnormal ? '' : 'none'}">
        Tegangan abnormal (${fmt(los.tegangan, 1)} V)
      </div>

      ${window.IS_ADMIN ? controlButtons(los) : ''}

      <div class="chart-container">
        <canvas id="chart-${los.id}" aria-label="Grafik daya 24 jam ${e(los.nama_los)}"></canvas>
      </div>
    `;
  }

  function controlButtons(los) {
    return `
      <div class="btn-control-group" data-los="${los.id}">
        <button class="btn btn-sm btn-success js-btn-on"  data-los="${los.id}" data-aksi="on"  title="Nyalakan relay">ON</button>
        <button class="btn btn-sm btn-danger  js-btn-off" data-los="${los.id}" data-aksi="off" title="Matikan relay">OFF</button>
        <button class="btn btn-sm btn-secondary js-btn-auto" data-los="${los.id}" data-aksi="mode_otomatis" title="Mode otomatis">Otomatis</button>
        <button class="btn btn-sm btn-warning  js-btn-reset" data-los="${los.id}" data-aksi="reset_overload" title="Reset overload"
          style="display:${los.overload_latched ? '' : 'none'}">Reset Overload</button>
      </div>
      <div class="js-waiting-msg text-dim text-sm mt-sm" style="display:none">
        <span class="spinner"></span> Menunggu perangkat...
      </div>
    `;
  }

  function bindCardEvents(card, los) {
    if (!window.IS_ADMIN) return;

    card.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-aksi]');
      if (!btn) return;

      const aksi = btn.dataset.aksi;
      const los_id = parseInt(btn.dataset.los, 10);

      if (aksi === 'off') {
        if (!confirm(`Yakin ingin MEMATIKAN relay ${los.nama_los}?`)) return;
      }

      disableButtons(card);
      showWaiting(card, true);

      if (aksi === 'on' || aksi === 'off') {
        pendingActions[los_id] = aksi.toUpperCase();
      }

      try {
        const res = await Api.post('api/kontrol.php', { los_id, aksi });
        if (!res.ok) throw new Error(res.error);

        if (aksi === 'reset_overload' || aksi === 'mode_otomatis') {
          showWaiting(card, false);
          enableButtons(card, los);
          delete pendingActions[los_id];
          fetchLive();
        } else if (aksi === 'on' || aksi === 'off') {
          // Segera request polling data agar tidak menunggu interval penuh
          fetchLive();

          // Pasang timeout pengaman 8 detik jika konfirmasi perangkat tertunda
          setTimeout(() => {
            if (pendingActions[los_id]) {
              delete pendingActions[los_id];
              showWaiting(card, false);
              enableButtons(card, los);
            }
          }, 8000);
        }
      } catch (err) {
        alert('Error: ' + err.message);
        showWaiting(card, false);
        enableButtons(card, los);
        delete pendingActions[los_id];
      }
    });
  }

  function updateButtons(card, los) {
    const resetBtn = card.querySelector('.js-btn-reset');
    if (resetBtn) resetBtn.style.display = los.overload_latched ? '' : 'none';
  }

  function disableButtons(card) {
    card.querySelectorAll('[data-aksi]').forEach(b => b.disabled = true);
  }

  function enableButtons(card, los) {
    card.querySelectorAll('[data-aksi]').forEach(b => b.disabled = false);
    showWaiting(card, false);
    updateButtons(card, los);
  }

  function showWaiting(card, show) {
    const el = card.querySelector('.js-waiting-msg');
    if (el) el.style.display = show ? '' : 'none';
  }

  // ---- Chart loading ----
  const chartLastLoaded = {};

  async function loadChart(los_id) {
    const now = Date.now();
    if (chartLastLoaded[los_id] && now - chartLastLoaded[los_id] < 30000) return;
    chartLastLoaded[los_id] = now;

    try {
      const json = await Api.get(`api/grafik.php?los_id=${los_id}&jam=24`);
      if (!json.ok) return;

      const canvas = document.getElementById(`chart-${los_id}`);
      if (!canvas) return;

      if (chartCleanups[los_id]) chartCleanups[los_id]();
      drawLineChart(canvas, json.data);
      chartCleanups[los_id] = setupChartTooltip(canvas, tooltip);
    } catch (e) {
      console.warn('Chart error:', e);
    }
  }

  // Re-draw charts on resize
  let resizeTimer;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      Object.keys(chartLastLoaded).forEach(id => {
        chartLastLoaded[id] = 0; // force reload
      });
    }, 300);
  });

  // ---- Notifications ----
  function renderNotifications(notifs) {
    const container = document.getElementById('notif-list');
    if (!container) return;

    if (notifs.length === 0) {
      container.innerHTML = '<div class="empty-state"><p>Belum ada notifikasi</p></div>';
      return;
    }

    container.innerHTML = notifs.map(n => `
      <div class="notif-item ${e(n.jenis)}">
        <div class="notif-text">
          <div class="notif-pesan">${e(n.pesan)}</div>
          <div class="notif-meta">${e(n.nama_los || '')} • ${relativeTime(n.waktu)}</div>
        </div>
      </div>
    `).join('');
  }

  // ---- Helpers ----
  function statusClass(los) {
    if (!los.online) return 'status-offline';
    if (los.relay_state === 'OFF') return 'status-off';
    if (los.arus > los.setpoint_arus * 0.8) return 'status-warning';
    return '';
  }

  function badgeRelay(los) {
    if (los.overload_latched) return '<span class="badge badge-danger"><span class="dot"></span> OFF (Overload)</span>';
    if (los.relay_state === 'ON') return '<span class="badge badge-success"><span class="dot"></span> ON</span>';
    return '<span class="badge badge-danger"><span class="dot"></span> OFF</span>';
  }

  function badgeBayar(los) {
    if (los.status_bayar === 'lunas') return '<span class="badge badge-success">Lunas</span>';
    const now = new Date();
    const jt = los.jatuh_tempo ? new Date(los.jatuh_tempo) : null;
    if (jt && now > jt) return '<span class="badge badge-danger">Terlambat</span>';
    return '<span class="badge badge-warning">Belum Lunas</span>';
  }

  function badgeMode(los) {
    if (los.mode === 'manual') return '<span class="badge badge-info">Manual</span>';
    return '<span class="badge badge-primary">Otomatis</span>';
  }

  function badgeOnline(los) {
    if (los.online) return '<span class="badge badge-success"><span class="dot"></span> Online</span>';
    return '<span class="badge badge-offline">Offline</span>';
  }

  function notifIcon(jenis) {
    return '';
  }

  function fmt(val, dec = 1) {
    if (val === null || val === undefined) return '–';
    return parseFloat(val).toFixed(dec);
  }

  function rupiah(val) {
    if (!val && val !== 0) return '–';
    return 'Rp ' + parseFloat(val).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
  }

  function relativeTime(ts) {
    const d = new Date(ts.replace(' ', 'T'));
    const diff = Math.floor((Date.now() - d.getTime()) / 1000);
    if (diff < 5) return 'baru saja';
    if (diff < 60) return `${diff} dtk lalu`;
    if (diff < 3600) return `${Math.floor(diff / 60)} mnt lalu`;
    if (diff < 86400) return `${Math.floor(diff / 3600)} jam lalu`;
    return d.toLocaleDateString('id-ID');
  }

  function e(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function setText(card, sel, val) {
    const el = card.querySelector(sel);
    if (el) el.textContent = val;
  }

  function setHTML(card, sel, val) {
    const el = card.querySelector(sel);
    if (el) el.innerHTML = val;
  }

  // ---- Init ----
  startPolling();
})();
