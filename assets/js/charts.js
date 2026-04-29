/**
 * Khetla — Charts.js Wrappers (v2 — Light theme)
 * Uses Chart.js 4.x
 */

const CHART_COLORS = {
  primary:   '#2563EB',
  primaryBg: 'rgba(37,99,235,0.08)',
  accent:    '#D97706',
  accentBg:  'rgba(217,119,6,0.08)',
  success:   '#059669',
  danger:    '#DC2626',
  warning:   '#D97706',
  info:      '#0284C7',
  muted:     '#94A3B8',
  text:      '#64748B',
  border:    '#E2E8F0',
  surface:   '#F8FAFC',
};

const BASE_FONT = {
  family: "'Inter', -apple-system, sans-serif",
  size: 12,
};

// Global Chart.js defaults
if (typeof Chart !== 'undefined') {
  Chart.defaults.font      = BASE_FONT;
  Chart.defaults.color     = CHART_COLORS.text;
  Chart.defaults.animation = { duration: 500, easing: 'easeInOutQuart' };
  Chart.defaults.plugins.tooltip.backgroundColor = '#0F172A';
  Chart.defaults.plugins.tooltip.titleColor = '#F8FAFC';
  Chart.defaults.plugins.tooltip.bodyColor  = '#94A3B8';
  Chart.defaults.plugins.tooltip.borderColor = '#1E293B';
  Chart.defaults.plugins.tooltip.borderWidth = 1;
  Chart.defaults.plugins.tooltip.padding    = 10;
  Chart.defaults.plugins.tooltip.cornerRadius = 6;
  Chart.defaults.plugins.legend.display     = false;
}

/* ── Sales Trend (Line) ─────────────────────────────────────────── */
function initSalesTrendChart(canvasId, labels, data) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;
  const ctx = canvas.getContext('2d');

  const gradient = ctx.createLinearGradient(0, 0, 0, canvas.parentElement.offsetHeight || 200);
  gradient.addColorStop(0,   'rgba(37,99,235,0.12)');
  gradient.addColorStop(1,   'rgba(37,99,235,0.00)');

  window._salesChart = new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: [{
        data,
        borderColor:     CHART_COLORS.primary,
        backgroundColor: gradient,
        borderWidth:     2,
        fill:            true,
        tension:         0.4,
        pointRadius:     0,
        pointHoverRadius: 5,
        pointHoverBackgroundColor: CHART_COLORS.primary,
        pointHoverBorderColor: '#fff',
        pointHoverBorderWidth: 2,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => `  LSL ${ctx.parsed.y.toLocaleString('en-LS', {minimumFractionDigits:2})}`,
          }
        }
      },
      scales: {
        x: {
          grid:  { display: false },
          ticks: { maxTicksLimit: 7, font: { size: 11 }, color: CHART_COLORS.text },
          border: { color: CHART_COLORS.border },
        },
        y: {
          grid:  { color: CHART_COLORS.border, drawBorder: false },
          ticks: {
            maxTicksLimit: 5,
            font: { size: 11, family: "'JetBrains Mono', monospace" },
            color: CHART_COLORS.text,
            callback: v => 'LSL ' + (v >= 1000 ? (v/1000).toFixed(1)+'k' : v),
          },
          border: { display: false },
        }
      }
    }
  });
  return window._salesChart;
}

/* ── Forecast Chart (Line with SMA overlay) ─────────────────────── */
function initForecastChart(canvasId, labels, actualData, smaData) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;
  const ctx = canvas.getContext('2d');

  const gradient = ctx.createLinearGradient(0, 0, 0, 240);
  gradient.addColorStop(0, 'rgba(37,99,235,0.10)');
  gradient.addColorStop(1, 'rgba(37,99,235,0.00)');

  return new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: [
        {
          label: 'Actual Sales',
          data: actualData,
          borderColor: CHART_COLORS.primary,
          backgroundColor: gradient,
          borderWidth: 2,
          fill: true,
          tension: 0.3,
          pointRadius: 3,
          pointBackgroundColor: CHART_COLORS.primary,
        },
        {
          label: 'SMA Trend',
          data: smaData,
          borderColor: CHART_COLORS.accent,
          backgroundColor: 'transparent',
          borderWidth: 1.5,
          borderDash: [5, 3],
          fill: false,
          tension: 0.4,
          pointRadius: 0,
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          display: true,
          position: 'top',
          align: 'end',
          labels: { boxWidth: 10, font: { size: 11 }, usePointStyle: true },
        },
      },
      scales: {
        x: { grid: { display: false }, ticks: { font: { size: 11 } } },
        y: { grid: { color: CHART_COLORS.border }, ticks: { font: { size: 11 } }, border: { display: false } }
      }
    }
  });
}

/* ── Payment Donut ──────────────────────────────────────────────── */
function initPaymentDonut(canvasId, data) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;

  return new Chart(canvas.getContext('2d'), {
    type: 'doughnut',
    data: {
      labels: ['Cash', 'M-Pesa', 'EcoCash', 'Credit'],
      datasets: [{
        data,
        backgroundColor: [
          CHART_COLORS.muted,
          CHART_COLORS.info,
          CHART_COLORS.success,
          CHART_COLORS.warning,
        ],
        borderWidth: 3,
        borderColor: '#ffffff',
        hoverOffset: 4,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '72%',
      plugins: {
        legend: {
          display: true,
          position: 'bottom',
          labels: { boxWidth: 10, padding: 12, font: { size: 11 }, usePointStyle: true },
        },
        tooltip: {
          callbacks: {
            label: ctx => ` ${ctx.label}: LSL ${ctx.parsed.toLocaleString('en-LS', {minimumFractionDigits:2})}`,
          }
        }
      }
    }
  });
}

/* ── Simple Bar Chart ───────────────────────────────────────────── */
function initBarChart(canvasId, labels, data, opts = {}) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;

  const maxVal = Math.max(...data, 1);
  const colors = data.map(v => {
    const ratio = v / maxVal;
    return ratio === 1 ? CHART_COLORS.primary : `rgba(37,99,235,${0.25 + ratio * 0.55})`;
  });

  return new Chart(canvas.getContext('2d'), {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        data,
        backgroundColor: colors,
        borderRadius: 5,
        borderSkipped: false,
        borderWidth: 0,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => `  LSL ${ctx.parsed.y.toLocaleString('en-LS', {minimumFractionDigits:2})}`,
          }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { font: { size: 11 }, color: CHART_COLORS.text },
          border: { color: CHART_COLORS.border },
        },
        y: {
          grid: { color: CHART_COLORS.border },
          ticks: {
            maxTicksLimit: 4,
            font: { size: 10 },
            color: CHART_COLORS.text,
            callback: v => v >= 1000 ? (v/1000).toFixed(1)+'k' : v,
          },
          border: { display: false },
        }
      },
      ...opts
    }
  });
}

/* ── Bullwhip SVG Gauge ──────────────────────────────────────────── */
function updateBullwhipGauge(ratio) {
  const fill   = document.getElementById('gauge-fill');
  const valEl  = document.getElementById('gauge-value');
  const statEl = document.getElementById('gauge-status');
  if (!fill) return;

  const min = 1.0, max = 4.0;
  const pct = Math.min(1, Math.max(0, (ratio - min) / (max - min)));
  const totalLen = 251;
  const offset = totalLen - (pct * totalLen);

  fill.style.strokeDashoffset = offset;

  const cls = ratio < 1.3 ? 'healthy' : (ratio < 2.0 ? 'caution' : 'critical');
  const colors = { healthy: '#059669', caution: '#D97706', critical: '#DC2626' };
  const labels = { healthy: 'Healthy', caution: 'Caution', critical: 'Critical' };

  fill.className = `gauge-fill ${cls}`;
  fill.style.stroke = colors[cls];

  if (valEl)  valEl.textContent  = ratio.toFixed(2) + '×';
  if (statEl) { statEl.textContent = labels[cls]; statEl.style.color = colors[cls]; }
}
