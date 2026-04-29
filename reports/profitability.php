<?php
/**
 * Khetla — Product Profitability Analytics
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner', 'admin']);
$tenantId = current_tenant();

$days = max(7, min(365, (int)($_GET['days'] ?? 30)));

// Product profitability: margin, velocity, 30-day sparkline
$stmt = db()->prepare("
    SELECT
        p.id,
        p.name,
        p.sku,
        p.unit_cost,
        p.selling_price,
        p.current_stock,
        p.reorder_threshold,
        c.name AS category,
        COALESCE(SUM(si.qty), 0)                          AS units_sold,
        COALESCE(SUM(si.qty * si.unit_price), 0)          AS gross_revenue,
        COALESCE(SUM(si.qty * p.unit_cost), 0)            AS total_cost,
        COALESCE(SUM(si.qty * (si.unit_price - p.unit_cost)), 0) AS gross_profit,
        COALESCE(SUM(si.qty) / GREATEST(?, 1), 0)        AS daily_velocity
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN sale_items si ON si.product_id = p.id
    LEFT JOIN sales s ON s.id = si.sale_id
        AND s.tenant_id = ?
        AND s.sale_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
    WHERE p.tenant_id = ? AND p.is_active = 1
    GROUP BY p.id, p.name, p.sku, p.unit_cost, p.selling_price, p.current_stock, p.reorder_threshold, c.name
    ORDER BY gross_profit DESC
");
$stmt->execute([$days, $tenantId, $days, $tenantId]);
$products = $stmt->fetchAll();

// 30-day sparkline data per product (last 30 days, daily profit)
$sparkStmt = db()->prepare("
    SELECT si.product_id, s.sale_date,
           SUM(si.qty * (si.unit_price - p.unit_cost)) AS daily_profit
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    JOIN products p ON p.id = si.product_id
    WHERE s.tenant_id = ? AND s.sale_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY si.product_id, s.sale_date
    ORDER BY si.product_id, s.sale_date
");
$sparkStmt->execute([$tenantId]);
$sparkRows = $sparkStmt->fetchAll();
$sparkData = [];
foreach ($sparkRows as $r) {
    $sparkData[$r['product_id']][] = [
        'date'   => $r['sale_date'],
        'profit' => round((float)$r['daily_profit'], 2),
    ];
}

// Totals
$totalRevenue = array_sum(array_column($products, 'gross_revenue'));
$totalCost    = array_sum(array_column($products, 'total_cost'));
$totalProfit  = array_sum(array_column($products, 'gross_profit'));
$overallMargin = $totalRevenue > 0 ? ($totalProfit / $totalRevenue * 100) : 0;

// Top & bottom performers
$withSales   = array_filter($products, fn($p) => $p['units_sold'] > 0);
$topProduct  = $withSales ? reset($withSales) : null;
$bottomProd  = $withSales ? end($withSales)   : null;

$alertCount = get_unread_alerts($tenantId);
layout_open('Product Profitability', $user, 'reports', $alertCount);

// Prepare sparklines as JS data
$sparkJson = json_encode($sparkData);
?>

<div class="page-header">
  <div>
    <h1><i class="ti ti-chart-area"></i> Product Profitability</h1>
    <p class="page-subtitle">Margin, velocity, and 30-day profit sparklines per product</p>
  </div>
  <div class="page-actions">
    <form method="GET" style="display:flex;gap:8px;align-items:center;">
      <label class="form-label" style="margin:0;white-space:nowrap;">Last</label>
      <select name="days" class="form-control" style="width:110px;" onchange="this.form.submit()">
        <?php foreach ([7,14,30,60,90] as $d): ?>
        <option value="<?= $d ?>" <?= $days==$d?'selected':'' ?>><?= $d ?> days</option>
        <?php endforeach; ?>
      </select>
    </form>
    <a href="/khetla/reports/index.php" class="btn btn-ghost"><i class="ti ti-arrow-left"></i> Reports</a>
  </div>
</div>

<!-- KPI Strip -->
<div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:20px;">
  <div class="kpi-card kpi-primary">
    <div class="kpi-label">Gross Revenue</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--primary);"><?= lsl($totalRevenue) ?></div>
    <div class="kpi-change flat">Last <?= $days ?> days</div>
  </div>
  <div class="kpi-card kpi-success">
    <div class="kpi-label">Gross Profit</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--success);"><?= lsl($totalProfit) ?></div>
  </div>
  <div class="kpi-card kpi-<?= $overallMargin >= 30 ? 'success' : ($overallMargin >= 15 ? 'warning' : 'danger') ?>">
    <div class="kpi-label">Overall Margin</div>
    <div class="kpi-value" style="font-size:1.6rem;color:var(--<?= $overallMargin >= 30 ? 'success' : ($overallMargin >= 15 ? 'warning' : 'danger') ?>);">
      <?= number_format($overallMargin, 1) ?>%
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Active SKUs</div>
    <div class="kpi-value" style="font-size:1.8rem;"><?= count($withSales) ?> / <?= count($products) ?></div>
    <div class="kpi-change flat">with sales this period</div>
  </div>
</div>

<?php if ($topProduct || $bottomProd): ?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;">
  <?php if ($topProduct): ?>
  <div class="card" style="border-top:3px solid var(--success);">
    <div class="card-body" style="padding:16px;">
      <div style="font-size:11px;font-weight:600;color:var(--success);text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px;">
        🏆 Top Performer
      </div>
      <div style="font-size:15px;font-weight:700;"><?= e($topProduct['name']) ?></div>
      <div style="display:flex;gap:20px;margin-top:8px;">
        <div><div class="stat-label">Profit</div><div class="stat-val" style="color:var(--success);"><?= lsl($topProduct['gross_profit']) ?></div></div>
        <div><div class="stat-label">Margin</div><div class="stat-val"><?= $topProduct['selling_price'] > 0 ? number_format(($topProduct['selling_price'] - $topProduct['unit_cost']) / $topProduct['selling_price'] * 100, 1) : 0 ?>%</div></div>
        <div><div class="stat-label">Units Sold</div><div class="stat-val"><?= $topProduct['units_sold'] ?></div></div>
      </div>
    </div>
  </div>
  <?php endif; ?>
  <?php if ($bottomProd && $bottomProd['id'] !== $topProduct['id']): ?>
  <div class="card" style="border-top:3px solid var(--warning);">
    <div class="card-body" style="padding:16px;">
      <div style="font-size:11px;font-weight:600;color:var(--warning);text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px;">
        ⚠️ Lowest Margin (with sales)
      </div>
      <div style="font-size:15px;font-weight:700;"><?= e($bottomProd['name']) ?></div>
      <div style="display:flex;gap:20px;margin-top:8px;">
        <div><div class="stat-label">Profit</div><div class="stat-val" style="color:var(--warning);"><?= lsl($bottomProd['gross_profit']) ?></div></div>
        <div><div class="stat-label">Margin</div><div class="stat-val"><?= $bottomProd['selling_price'] > 0 ? number_format(($bottomProd['selling_price'] - $bottomProd['unit_cost']) / $bottomProd['selling_price'] * 100, 1) : 0 ?>%</div></div>
        <div><div class="stat-label">Units Sold</div><div class="stat-val"><?= $bottomProd['units_sold'] ?></div></div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- Main Table -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Product Breakdown</span>
    <div class="search-wrap" style="width:200px;">
      <i class="ti ti-search search-icon" style="font-size:14px;"></i>
      <input type="text" id="table-search" class="form-control" placeholder="Search…" style="padding-left:32px;height:34px;">
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Product</th>
          <th>Category</th>
          <th class="text-right">Cost</th>
          <th class="text-right">Price</th>
          <th class="text-right">Margin %</th>
          <th class="text-right">Units Sold</th>
          <th class="text-right">Revenue</th>
          <th class="text-right">Profit</th>
          <th class="text-right">Velocity/day</th>
          <th style="min-width:120px;">30-day Trend</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p):
          $margin = $p['selling_price'] > 0
            ? (($p['selling_price'] - $p['unit_cost']) / $p['selling_price'] * 100)
            : 0;
          $marginColor = $margin >= 30 ? 'success' : ($margin >= 15 ? 'warning' : 'danger');
          $pSpark      = $sparkData[$p['id']] ?? [];
        ?>
        <tr data-searchable>
          <td>
            <div style="font-weight:600;font-size:.9rem;"><?= e($p['name']) ?></div>
            <div style="font-size:.75rem;color:var(--text-muted);font-family:var(--font-mono);"><?= e($p['sku']) ?></div>
          </td>
          <td style="font-size:.82rem;"><?= e($p['category'] ?? '—') ?></td>
          <td class="text-right text-mono" style="font-size:.85rem;"><?= lsl($p['unit_cost']) ?></td>
          <td class="text-right text-mono fw-600" style="font-size:.85rem;"><?= lsl($p['selling_price']) ?></td>
          <td class="text-right">
            <span class="badge badge-<?= $marginColor ?>"><?= number_format($margin, 1) ?>%</span>
          </td>
          <td class="text-right text-mono"><?= number_format($p['units_sold']) ?></td>
          <td class="text-right text-mono" style="color:var(--primary);"><?= lsl($p['gross_revenue']) ?></td>
          <td class="text-right text-mono fw-600" style="color:var(--<?= $p['gross_profit'] >= 0 ? 'success' : 'danger' ?>);">
            <?= lsl($p['gross_profit']) ?>
          </td>
          <td class="text-right text-mono" style="font-size:.82rem;"><?= number_format($p['daily_velocity'], 1) ?>/day</td>
          <td>
            <?php if (!empty($pSpark)): ?>
            <canvas id="spark-<?= $p['id'] ?>" width="120" height="36"
                    data-spark="<?= e(json_encode(array_column($pSpark, 'profit'))) ?>"></canvas>
            <?php else: ?>
            <span style="font-size:.75rem;color:var(--text-muted);">No sales</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  // Render sparkline charts
  document.querySelectorAll('canvas[data-spark]').forEach(canvas => {
    const data = JSON.parse(canvas.dataset.spark);
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    new Chart(canvas, {
      type: 'line',
      data: {
        labels:   data.map((_, i) => ''),
        datasets: [{
          data,
          borderColor: data[data.length-1] >= 0 ? '#059669' : '#DC2626',
          backgroundColor: 'transparent',
          borderWidth: 1.5,
          pointRadius: 0,
          tension: 0.4,
        }],
      },
      options: {
        responsive: false,
        plugins: { legend: { display: false }, tooltip: { enabled: false } },
        scales: { x: { display: false }, y: { display: false } },
        animation: false,
      },
    });
  });
});
</script>

<?php layout_close(); ?>
