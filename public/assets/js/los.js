// ============================================================
// los.js – Chart + interaksi halaman detail los
// ============================================================
(() => {
  'use strict';

  const losId   = window.LOS_ID || (new URLSearchParams(window.location.search).get('id'));
  const tooltip = document.getElementById('chart-tooltip');
  const canvas  = document.getElementById('chart-los');

  if (canvas && losId) {
    loadChart();
  }

  async function loadChart() {
    try {
      const dari   = document.getElementById('dari')?.value   || '';
      const sampai = document.getElementById('sampai')?.value || '';

      const url = (dari && sampai)
        ? `api/grafik.php?los_id=${losId}&dari=${encodeURIComponent(dari)}&sampai=${encodeURIComponent(sampai)}`
        : `api/grafik.php?los_id=${losId}&jam=24`;

      const json = await Api.get(url);
      if (!json.ok || !canvas) return;

      drawLineChart(canvas, json.data, { lineColor: '#00adb5', fillColor: 'rgba(0,173,181,0.12)' });
      setupChartTooltip(canvas, tooltip);
    } catch (e) {
      console.warn('Chart error:', e);
    }
  }

  // Re-draw on resize
  let resizeTimer;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(loadChart, 300);
  });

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
})();
