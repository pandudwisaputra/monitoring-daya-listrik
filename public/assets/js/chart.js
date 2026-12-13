// ============================================================
// chart.js – Custom canvas line chart (TANPA library eksternal)
// ============================================================

/**
 * Gambar line chart di elemen <canvas>.
 *
 * @param {HTMLCanvasElement} canvas
 * @param {Array<{bucket: string, avg_daya: number}>} data
 * @param {object} options
 */
function drawLineChart(canvas, data, options = {}) {
  const dpr = window.devicePixelRatio || 1;
  const rect = canvas.getBoundingClientRect();
  canvas.width  = rect.width  * dpr;
  canvas.height = rect.height * dpr;

  const ctx = canvas.getContext('2d');
  ctx.scale(dpr, dpr);

  const W = rect.width;
  const H = rect.height;

  // ---- Tema Terang (Light Theme) ----
  const colors = {
    grid:   'rgba(15, 23, 42, 0.06)',
    axis:   'rgba(15, 23, 42, 0.12)',
    text:   '#64748b',
    line:   options.lineColor  || '#00adb5',
    fill:   options.fillColor  || 'rgba(0, 173, 181, 0.12)',
    dot:    options.dotColor   || '#00adb5',
  };

  // ---- Padding ----
  const pad = { top: 12, right: 16, bottom: 36, left: 46 };
  const cW = W - pad.left - pad.right;
  const cH = H - pad.top  - pad.bottom;

  // ---- Data prep ----
  if (!data || data.length === 0) {
    ctx.fillStyle = colors.text;
    ctx.font = '12px Inter, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('Belum ada data', W / 2, H / 2);
    return;
  }

  const values = data.map(d => parseFloat(d.avg_daya) || 0);
  const maxVal = Math.max(...values, 10);
  const minVal = 0;
  const range  = maxVal - minVal || 1;

  // ---- Helpers ----
  const toX = i  => pad.left + (i / (data.length - 1 || 1)) * cW;
  const toY = v  => pad.top  + (1 - (v - minVal) / range) * cH;

  // ---- Grid & Axis ----
  ctx.clearRect(0, 0, W, H);
  ctx.font = '10px Inter, sans-serif';

  const gridLines = 4;
  for (let i = 0; i <= gridLines; i++) {
    const v = minVal + (range * i) / gridLines;
    const y = toY(v);

    ctx.beginPath();
    ctx.strokeStyle = colors.grid;
    ctx.lineWidth = 1;
    ctx.setLineDash([4, 4]);
    ctx.moveTo(pad.left, y);
    ctx.lineTo(pad.left + cW, y);
    ctx.stroke();
    ctx.setLineDash([]);

    ctx.fillStyle = colors.text;
    ctx.textAlign = 'right';
    ctx.fillText(Math.round(v) + ' W', pad.left - 6, y + 3);
  }

  // ---- X-axis labels (terdistribusi proporsional tanpa tumpang tindih) ----
  const maxTicks = Math.max(2, Math.min(6, Math.floor(cW / 65)));
  const tickCount = Math.min(maxTicks, data.length);
  const tickIndices = [];

  for (let k = 0; k < tickCount; k++) {
    const idx = tickCount === 1 ? 0 : Math.round((k / (tickCount - 1)) * (data.length - 1));
    if (!tickIndices.includes(idx)) {
      tickIndices.push(idx);
    }
  }

  const firstBucket = data[0]?.bucket || '';
  const lastBucket  = data[data.length - 1]?.bucket || '';
  const isMultiDay  = firstBucket.slice(0, 10) !== lastBucket.slice(0, 10);

  tickIndices.forEach((idx, i) => {
    const d = data[idx];
    if (!d) return;
    const x = toX(idx);
    let label = '';
    if (d.bucket) {
      label = isMultiDay
        ? d.bucket.slice(8, 10) + '/' + d.bucket.slice(5, 7)
        : d.bucket.slice(11, 16);
    }
    if (!label) return;

    ctx.fillStyle = colors.text;
    if (i === 0) {
      ctx.textAlign = 'left';
    } else if (i === tickIndices.length - 1) {
      ctx.textAlign = 'right';
    } else {
      ctx.textAlign = 'center';
    }
    ctx.fillText(label, x, H - pad.bottom + 14);
  });

  // ---- Fill area ----
  ctx.beginPath();
  data.forEach((d, i) => {
    const x = toX(i);
    const y = toY(parseFloat(d.avg_daya) || 0);
    if (i === 0) ctx.moveTo(x, y);
    else ctx.lineTo(x, y);
  });
  ctx.lineTo(toX(data.length - 1), toY(0));
  ctx.lineTo(toX(0), toY(0));
  ctx.closePath();
  ctx.fillStyle = colors.fill;
  ctx.fill();

  // ---- Line ----
  ctx.beginPath();
  ctx.strokeStyle = colors.line;
  ctx.lineWidth = 2;
  ctx.lineJoin = 'round';
  ctx.lineCap  = 'round';
  data.forEach((d, i) => {
    const x = toX(i);
    const y = toY(parseFloat(d.avg_daya) || 0);
    if (i === 0) ctx.moveTo(x, y);
    else ctx.lineTo(x, y);
  });
  ctx.stroke();

  // ---- Dots (hanya jika data sedikit) ----
  if (data.length <= 50) {
    data.forEach((d, i) => {
      const x = toX(i);
      const y = toY(parseFloat(d.avg_daya) || 0);
      ctx.beginPath();
      ctx.arc(x, y, 3, 0, Math.PI * 2);
      ctx.fillStyle = colors.dot;
      ctx.fill();
    });
  }

  // ---- Tooltip interaction ----
  canvas._chartData = data;
  canvas._chartMeta = { toX, toY, pad, cW };
}

/**
 * Setup tooltip hover untuk canvas chart.
 * Mengembalikan fungsi cleanup.
 *
 * @param {HTMLCanvasElement} canvas
 * @param {HTMLElement} tooltipEl
 */
function setupChartTooltip(canvas, tooltipEl) {
  function onMouseMove(e) {
    if (!canvas._chartData) return;
    const rect  = canvas.getBoundingClientRect();
    const mouseX = e.clientX - rect.left;
    const data  = canvas._chartData;
    const { toX } = canvas._chartMeta;

    let closest = null;
    let minDist = Infinity;
    data.forEach((d, i) => {
      const dx = Math.abs(toX(i) - mouseX);
      if (dx < minDist) { minDist = dx; closest = d; }
    });

    if (closest && minDist < 20) {
      tooltipEl.style.display = 'block';
      tooltipEl.style.left    = (e.clientX + 12) + 'px';
      tooltipEl.style.top     = (e.clientY - 28) + 'px';
      const firstBucket = data[0]?.bucket || '';
      const lastBucket  = data[data.length - 1]?.bucket || '';
      const isMultiDay  = firstBucket.slice(0, 10) !== lastBucket.slice(0, 10);
      const waktu = closest.bucket
        ? (isMultiDay ? `${closest.bucket.slice(8, 10)}/${closest.bucket.slice(5, 7)} ${closest.bucket.slice(11, 16)}` : closest.bucket.slice(11, 16))
        : '-';
      tooltipEl.textContent   = `${waktu} | ${parseFloat(closest.avg_daya || 0).toFixed(1)} W`;
    } else {
      tooltipEl.style.display = 'none';
    }
  }

  function onMouseLeave() {
    tooltipEl.style.display = 'none';
  }

  canvas.addEventListener('mousemove', onMouseMove);
  canvas.addEventListener('mouseleave', onMouseLeave);

  return () => {
    canvas.removeEventListener('mousemove', onMouseMove);
    canvas.removeEventListener('mouseleave', onMouseLeave);
  };
}
