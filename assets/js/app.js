/**
 * Khetla — Core UI JS (v2)
 * Handles: modals, alerts, sale rows, search, AJAX acknowledge, lang toggle, live refresh
 */

/* ── Modals ─────────────────────────────────────────────────────── */
function openModal(id) {
  const overlay = document.getElementById(id);
  if (!overlay) return;
  overlay.classList.add('open');
  document.body.style.overflow = 'hidden';
  // Focus first input
  setTimeout(() => {
    const first = overlay.querySelector('input:not([type=hidden]),select,textarea');
    if (first) first.focus();
  }, 200);
}

function closeModal(id) {
  const overlay = document.getElementById(id);
  if (!overlay) return;
  overlay.classList.remove('open');
  document.body.style.overflow = '';
}

document.addEventListener('click', e => {
  // Open
  const openBtn = e.target.closest('[data-open-modal]');
  if (openBtn) { openModal(openBtn.dataset.openModal); return; }
  // Close via button
  const closeBtn = e.target.closest('[data-close-modal]');
  if (closeBtn) { closeModal(closeBtn.dataset.closeModal); return; }
  // Close via overlay click
  if (e.target.classList.contains('modal-overlay') && e.target.classList.contains('open')) {
    const id = e.target.id;
    if (id) closeModal(id);
  }
});

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.open').forEach(m => closeModal(m.id));
  }
});

/* ── Alert Banners ───────────────────────────────────────────────── */
document.addEventListener('click', e => {
  const close = e.target.closest('.alert-close');
  if (close) {
    const banner = close.closest('.alert-banner');
    if (banner) {
      banner.style.transition = 'opacity 0.2s, transform 0.2s';
      banner.style.opacity = '0';
      banner.style.transform = 'translateY(-6px)';
      setTimeout(() => banner.remove(), 200);
    }
  }
});

// Auto-dismiss banners
document.querySelectorAll('[data-auto-dismiss]').forEach(el => {
  setTimeout(() => {
    if (el.parentNode) {
      el.style.transition = 'opacity 0.4s';
      el.style.opacity = '0';
      setTimeout(() => el.remove(), 400);
    }
  }, 4500);
});

/* ── Table Search ────────────────────────────────────────────────── */
const tableSearch = document.getElementById('table-search');
if (tableSearch) {
  tableSearch.addEventListener('input', () => {
    const q = tableSearch.value.toLowerCase().trim();
    document.querySelectorAll('tr[data-searchable], tr').forEach(row => {
      if (!row.closest('thead') && !row.closest('tfoot')) {
        const match = !q || row.textContent.toLowerCase().includes(q);
        row.style.display = match ? '' : 'none';
      }
    });
  });
}

/* ── Dynamic Sale Rows (modal) ───────────────────────────────────── */
let saleRowCount = 1;

function addSaleRow() {
  saleRowCount++;
  const container = document.getElementById('sale-items-container');
  if (!container) return;

  const opts = (window.KHETLA_PRODUCTS || []).map(p =>
    `<option value="${p.id}" data-price="${p.selling_price}">${p.name} (${p.sku})</option>`
  ).join('');

  const row = document.createElement('div');
  row.className = 'sale-item-row';
  row.dataset.row = saleRowCount;
  row.style.cssText = 'display:grid;grid-template-columns:2fr 1fr 1.5fr auto;gap:8px;margin-bottom:8px;';
  row.innerHTML = `
    <select name="items[${saleRowCount}][product_id]" class="form-control product-select" required>
      <option value="">— Select product —</option>${opts}
    </select>
    <input type="number" name="items[${saleRowCount}][qty]" min="1" value="1"
           class="form-control qty-input" required>
    <div class="input-group">
      <span class="input-addon">LSL</span>
      <input type="number" name="items[${saleRowCount}][price]" step="0.01" min="0"
             class="form-control price-input" required>
    </div>
    <button type="button" onclick="removeSaleRow(this)" class="btn btn-danger btn-icon" title="Remove">
      <i class="ti ti-trash" style="font-size:15px;"></i>
    </button>
  `;
  container.appendChild(row);
  attachProductSelectListener(row.querySelector('.product-select'));
  updateSaleTotal();
}

function removeSaleRow(btn) {
  const row = btn.closest('.sale-item-row');
  if (row && document.querySelectorAll('.sale-item-row').length > 1) {
    row.remove();
    updateSaleTotal();
  }
}

function attachProductSelectListener(sel) {
  if (!sel) return;
  sel.addEventListener('change', function() {
    const opt = this.selectedOptions[0];
    const price = opt?.dataset.price || '';
    const row = this.closest('.sale-item-row');
    if (row) {
      const priceInput = row.querySelector('.price-input');
      if (priceInput && price) priceInput.value = parseFloat(price).toFixed(2);
      updateSaleTotal();
    }
  });
}

function updateSaleTotal() {
  let total = 0;
  document.querySelectorAll('.sale-item-row').forEach(row => {
    const qty   = parseFloat(row.querySelector('.qty-input')?.value)   || 0;
    const price = parseFloat(row.querySelector('.price-input')?.value) || 0;
    total += qty * price;
  });
  const disp = document.getElementById('sale-total-display');
  if (disp) disp.textContent = `LSL ${total.toFixed(2)}`;
}

// Wire up existing first row
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.qty-input,.price-input').forEach(i => i.addEventListener('input', updateSaleTotal));
  document.querySelectorAll('.product-select').forEach(sel => attachProductSelectListener(sel));
  updateSaleTotal();
});

/* ── Alert Acknowledge (AJAX) ────────────────────────────────────── */
document.addEventListener('click', async e => {
  const btn = e.target.closest('[data-ack-alert]');
  if (!btn) return;
  const id = btn.dataset.ackAlert;
  btn.disabled = true;
  try {
    const resp = await fetch(`/khetla/api/ack_alert.php?id=${id}`, { credentials: 'same-origin' });
    const data = await resp.json();
    if (data.ok) {
      const card = btn.closest('[data-alert-item]') || btn.closest('.card');
      if (card) {
        card.style.transition = 'opacity 0.25s';
        card.style.opacity = '0';
        setTimeout(() => card.remove(), 250);
      }
      // Update badge counts
      document.querySelectorAll('.nav-badge').forEach(b => {
        b.textContent = data.remaining;
        if (data.remaining === 0) b.remove();
      });
    }
  } catch(err) { btn.disabled = false; }
});

/* ── Language Toggle ─────────────────────────────────────────────── */
function setLang(lang) {
  fetch(`/khetla/api/set_lang.php?lang=${lang}`, { credentials: 'same-origin' })
    .then(() => location.reload());
}

/* ── Live refresh ────────────────────────────────────────────────── */
function startLiveRefresh(interval = 30000) {
  const refresh = async () => {
    try {
      const resp = await fetch('/khetla/api/sales.php?action=dashboard', { credentials: 'same-origin' });
      if (!resp.ok) return;
      const data = await resp.json();
      if (!data) return;

      // Today's revenue
      const elSales = document.getElementById('kpi-today-sales');
      if (elSales && data.today_total !== undefined) {
        elSales.textContent = 'LSL ' + parseFloat(data.today_total).toLocaleString('en-LS', {minimumFractionDigits:2});
      }
      // Transaction count
      const elTxn = document.getElementById('kpi-txn-count');
      if (elTxn && data.txn_count !== undefined) {
        elTxn.textContent = data.txn_count + ' transaction' + (data.txn_count !== 1 ? 's' : '');
      }
      // Unread alerts badge
      if (data.alert_count !== undefined) {
        document.querySelectorAll('.nav-badge').forEach(b => {
          b.textContent = data.alert_count;
          b.style.display = data.alert_count > 0 ? '' : 'none';
        });
        const dot = document.querySelector('.icon-btn .badge-dot');
        if (dot) dot.style.display = data.alert_count > 0 ? '' : 'none';
      }
      // Bullwhip
      if (data.bullwhip !== undefined) updateBullwhipGauge(data.bullwhip);
      // Sales chart series
      if (data.series && window._salesChart) {
        window._salesChart.data.labels   = data.series.map(r => r.label);
        window._salesChart.data.datasets[0].data = data.series.map(r => r.total);
        window._salesChart.update('active');
      }
    } catch (e) {}
  };
  setInterval(refresh, interval);
}

/* ── Dark Mode ───────────────────────────────────────────────────── */
function toggleTheme() {
  const html = document.documentElement;
  const current = html.getAttribute('data-theme') || 'light';
  const next    = current === 'dark' ? 'light' : 'dark';
  html.setAttribute('data-theme', next);
  localStorage.setItem('khetla-theme', next);
  const icon = document.getElementById('theme-icon');
  if (icon) icon.className = next === 'dark' ? 'ti ti-sun' : 'ti ti-moon';
  // Update chart colors if charts exist
  if (window._salesChart) {
    const isDark = next === 'dark';
    window._salesChart.options.scales.x.ticks.color = isDark ? '#64748B' : '#94A3B8';
    window._salesChart.options.scales.y.ticks.color = isDark ? '#64748B' : '#94A3B8';
    window._salesChart.update('none');
  }
}

/* ── Keyboard Shortcuts ──────────────────────────────────────────── */
document.addEventListener('keydown', e => {
  // Skip if typing in an input
  if (e.target.matches('input,textarea,select')) return;
  // N → New Sale modal
  if (e.key === 'n' || e.key === 'N') {
    const saleModal = document.getElementById('sale-modal');
    if (saleModal) { openModal('sale-modal'); return; }
  }
  // / → focus search
  if (e.key === '/') {
    const search = document.getElementById('table-search');
    if (search) { e.preventDefault(); search.focus(); }
  }
  // D → go to dashboard
  if ((e.key === 'd' || e.key === 'D') && !e.ctrlKey && !e.metaKey) {
    window.location.href = '/khetla/index.php';
  }
});

/* ── PWA Install Banner ──────────────────────────────────────────── */
let deferredPrompt = null;
window.addEventListener('beforeinstallprompt', e => {
  e.preventDefault();
  deferredPrompt = e;
  if (!localStorage.getItem('pwa-dismissed')) {
    showPWABanner();
  }
});

function showPWABanner() {
  if (document.getElementById('pwa-banner')) return;
  const banner = document.createElement('div');
  banner.id = 'pwa-banner';
  banner.className = 'pwa-banner';
  banner.innerHTML = `
    <div class="pwa-banner-icon"><i class="ti ti-device-mobile" style="font-size:28px;color:var(--primary);"></i></div>
    <div class="pwa-banner-text">
      <div class="pwa-banner-title">Install Khetla App</div>
      <div class="pwa-banner-sub">Add to home screen for offline access</div>
    </div>
    <button class="btn btn-primary btn-sm" onclick="installPWA()">Install</button>
    <button class="btn btn-ghost btn-sm btn-icon" onclick="dismissPWA()" title="Dismiss">
      <i class="ti ti-x"></i>
    </button>
  `;
  document.body.appendChild(banner);
}

async function installPWA() {
  if (!deferredPrompt) return;
  deferredPrompt.prompt();
  const { outcome } = await deferredPrompt.userChoice;
  deferredPrompt = null;
  dismissPWA();
}

function dismissPWA() {
  const banner = document.getElementById('pwa-banner');
  if (banner) banner.remove();
  localStorage.setItem('pwa-dismissed', '1');
}

/* ── Mobile Sidebar ──────────────────────────────────────────────── */
function openSidebar() {
  const sidebar  = document.querySelector('.sidebar');
  const overlay  = document.getElementById('sidebar-overlay');
  if (!sidebar || !overlay) return;
  sidebar.classList.add('open');
  overlay.classList.add('visible');
  requestAnimationFrame(() => overlay.classList.add('open'));
  document.body.style.overflow = 'hidden';
}

function closeSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const overlay = document.getElementById('sidebar-overlay');
  if (!sidebar || !overlay) return;
  sidebar.classList.remove('open');
  overlay.classList.remove('open');
  document.body.style.overflow = '';
  setTimeout(() => overlay.classList.remove('visible'), 200);
}

function toggleSidebar() {
  document.querySelector('.sidebar')?.classList.contains('open') ? closeSidebar() : openSidebar();
}

/* ── PO Row helpers ──────────────────────────────────────────────── */
let poRowCount = 0;
function addPORow(pid = '', qty = 1, cost = '') {
  poRowCount++;
  const container = document.getElementById('po-items-container');
  if (!container) return;
  const products = window.PO_PRODUCTS || [];
  const opts = products.map(p =>
    `<option value="${p.id}" data-cost="${p.unit_cost}" ${p.id==pid?'selected':''}>${p.name} (${p.sku})</option>`
  ).join('');
  const row = document.createElement('div');
  row.dataset.poRow = poRowCount;
  row.style.cssText = 'display:grid;grid-template-columns:3fr 1fr 1.5fr auto;gap:8px;margin-bottom:8px;';
  row.innerHTML = `
    <select name="po_items[${poRowCount}][product_id]" class="form-control po-product-sel" required>
      <option value="">— Select product —</option>${opts}
    </select>
    <input type="number" name="po_items[${poRowCount}][qty]" min="1" value="${qty}" class="form-control po-qty" required>
    <div class="input-group">
      <span class="input-addon">LSL</span>
      <input type="number" name="po_items[${poRowCount}][unit_cost]" step="0.01" min="0" value="${cost}" class="form-control po-cost" required>
    </div>
    <button type="button" onclick="this.closest('[data-po-row]').remove(); updatePOTotal();"
            class="btn btn-danger btn-icon" title="Remove">
      <i class="ti ti-trash" style="font-size:15px;"></i>
    </button>
  `;
  container.appendChild(row);
  row.querySelector('.po-product-sel').addEventListener('change', function() {
    const opt = this.selectedOptions[0];
    if (opt?.dataset.cost) this.closest('[data-po-row]').querySelector('.po-cost').value = parseFloat(opt.dataset.cost).toFixed(2);
    updatePOTotal();
  });
  row.querySelectorAll('.po-qty,.po-cost').forEach(i => i.addEventListener('input', updatePOTotal));
  updatePOTotal();
}

function updatePOTotal() {
  let total = 0;
  document.querySelectorAll('[data-po-row]').forEach(row => {
    const qty  = parseFloat(row.querySelector('.po-qty')?.value)  || 0;
    const cost = parseFloat(row.querySelector('.po-cost')?.value) || 0;
    total += qty * cost;
  });
  const el = document.getElementById('po-total');
  if (el) el.textContent = `LSL ${total.toFixed(2)}`;
}
