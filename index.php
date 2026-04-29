<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
require_once __DIR__ . '/includes/layout.php';

// Redirect suppliers to their portal
if (is_logged_in() && current_user()['role'] === 'supplier') {
    header('Location: /khetla/supplier/dashboard.php');
    exit;
}

$user     = auth_required(['owner','assistant','admin']);
$tenantId = current_tenant();

$todaySales    = get_today_sales($tenantId);
$stockAlerts   = get_stock_alerts($tenantId);
$alertCount    = get_unread_alerts($tenantId);
$recentSales   = get_recent_sales($tenantId, 8);
$pendingOrders = get_pending_orders($tenantId);
$salesSeries   = get_weekly_sales_series($tenantId, 28);
$bullwhip      = compute_bullwhip($tenantId);

$yestStmt = db()->prepare("SELECT COALESCE(SUM(total),0) FROM sales WHERE tenant_id=? AND sale_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY)");
$yestStmt->execute([$tenantId]);
$yestTotal  = (float)$yestStmt->fetchColumn();
$todayTotal = (float)$todaySales['total'];
$salesDelta = $yestTotal > 0 ? round(($todayTotal - $yestTotal) / $yestTotal * 100, 1) : null;

$totalProducts = db()->prepare("SELECT COUNT(*) FROM products WHERE tenant_id=? AND is_active=1");
$totalProducts->execute([$tenantId]);
$prodCount = (int)$totalProducts->fetchColumn();

$alertsStmt = db()->prepare("SELECT * FROM alerts WHERE tenant_id=? AND ack_at IS NULL ORDER BY created_at DESC LIMIT 5");
$alertsStmt->execute([$tenantId]);
$sideAlerts = $alertsStmt->fetchAll();

$chartLabels = json_encode(array_map(fn($r) => date('d M', strtotime($r['d'])), $salesSeries));
$chartData   = json_encode(array_map(fn($r) => round($r['total'], 2), $salesSeries));

$bwHealthy = $bullwhip < 1.3;
$bwCaution = $bullwhip >= 1.3 && $bullwhip < 2.0;
$bwColor   = $bwHealthy ? 'success' : ($bwCaution ? 'warning' : 'danger');
$bwLabel   = $bwHealthy ? 'Healthy' : ($bwCaution ? 'Caution' : 'Critical');
$lowCount  = count($stockAlerts);

// Revenue by day of week (last 30 days)
$dowStmt = db()->prepare("
    SELECT DAYOFWEEK(sale_date) as dow, COALESCE(SUM(total),0) as revenue
    FROM sales WHERE tenant_id=? AND sale_date >= DATE_SUB(CURDATE(),INTERVAL 30 DAY)
    GROUP BY dow ORDER BY dow
");
$dowStmt->execute([$tenantId]);
$dowRows = $dowStmt->fetchAll();
$dowNames = [1=>'Sun',2=>'Mon',3=>'Tue',4=>'Wed',5=>'Thu',6=>'Fri',7=>'Sat'];
$dowLabels = []; $dowData = [];
foreach ($dowNames as $d => $n) {
    $dowLabels[] = $n;
    $r = array_filter($dowRows, fn($x) => (int)$x['dow'] === $d);
    $dowData[] = round((float)($r ? array_values($r)[0]['revenue'] : 0), 2);
}
$dowLabelsJson = json_encode($dowLabels);
$dowDataJson   = json_encode($dowData);

$alertIconMap = [
    'stockout'  => ['ti-alert-triangle', 'danger'],
    'overstock' => ['ti-package',        'warning'],
    'bullwhip'  => ['ti-activity',       'warning'],
    'reorder'   => ['ti-refresh-alert',  'info'],
    'anomaly'   => ['ti-bolt',           'accent'],
    'info'      => ['ti-info-circle',    'muted'],
];

layout_open(t('dash.title'), $user, 'dashboard', $alertCount, ['dashboard.css']);
?>

<?php if (isset($_GET['welcome'])): ?>
<div class="alert-banner success" data-auto-dismiss>
  <i class="ti ti-circle-check"></i>
  <div class="alert-text">Welcome to Khetla, <strong><?= e($user['name']) ?></strong>! Your account is ready.</div>
  <button class="alert-close"><i class="ti ti-x"></i></button>
</div>
<?php endif; ?>

<!-- Page Header -->
<div class="page-header">
  <div>
    <h1>Dashboard</h1>
    <p class="page-subtitle"><?= date('l, d F Y') ?> &nbsp;·&nbsp; <?= e($user['name']) ?></p>
  </div>
  <div class="page-actions">
    <a href="/khetla/sales/index.php" class="btn btn-primary">
      <i class="ti ti-plus"></i> New Sale
    </a>
    <a href="/khetla/reports/index.php" class="btn btn-ghost">
      <i class="ti ti-chart-bar"></i> Reports
    </a>
  </div>
</div>

<!-- KPI Grid -->
<div class="kpi-grid">
  <!-- Revenue Today -->
  <div class="kpi-card kpi-primary">
    <div class="kpi-header">
      <div class="kpi-icon primary"><i class="ti ti-coins"></i></div>
      <?php if ($salesDelta !== null): ?>
      <span class="badge <?= $salesDelta >= 0 ? 'badge-success' : 'badge-danger' ?>" style="font-size:11px;">
        <i class="ti <?= $salesDelta >= 0 ? 'ti-trending-up' : 'ti-trending-down' ?>"></i>
        <?= abs($salesDelta) ?>%
      </span>
      <?php endif; ?>
    </div>
    <div class="kpi-label">Today's Revenue</div>
    <div class="kpi-value" id="kpi-today-sales" style="color:var(--primary);"><?= lsl($todayTotal) ?></div>
    <div class="kpi-change <?= ($salesDelta !== null && $salesDelta >= 0) ? 'up' : 'down' ?>">
      <span id="kpi-txn-count"><?= $todaySales['txn_count'] ?> transaction<?= $todaySales['txn_count'] != 1 ? 's' : '' ?></span>
      <?= $salesDelta !== null ? '· ' . ($salesDelta >= 0 ? '+' : '') . $salesDelta . '% vs yesterday' : '' ?>
    </div>
  </div>

  <!-- Stock -->
  <div class="kpi-card kpi-<?= $lowCount > 0 ? 'warning' : 'success' ?>">
    <div class="kpi-header">
      <div class="kpi-icon <?= $lowCount > 0 ? 'warning' : 'success' ?>"><i class="ti ti-package"></i></div>
      <?php if ($lowCount > 0): ?>
        <span class="badge badge-warning" style="font-size:11px;"><?= $lowCount ?> low</span>
      <?php else: ?>
        <span class="badge badge-success" style="font-size:11px;"><i class="ti ti-check"></i> OK</span>
      <?php endif; ?>
    </div>
    <div class="kpi-label">Active Products</div>
    <div class="kpi-value"><?= $prodCount ?></div>
    <div class="kpi-change <?= $lowCount > 0 ? 'down' : 'up' ?>">
      <?= $lowCount > 0 ? "$lowCount below reorder point" : "All items adequately stocked" ?>
    </div>
  </div>

  <!-- Pending Orders -->
  <div class="kpi-card kpi-accent">
    <div class="kpi-header">
      <div class="kpi-icon accent"><i class="ti ti-truck"></i></div>
    </div>
    <div class="kpi-label">Pending Orders</div>
    <div class="kpi-value" style="color:var(--accent);"><?= $pendingOrders ?></div>
    <div class="kpi-change flat">
      <a href="/khetla/orders/index.php" style="color:var(--text-muted);font-size:12px;">
        View purchase orders <i class="ti ti-arrow-right"></i>
      </a>
    </div>
  </div>

  <!-- Bullwhip Index -->
  <div class="kpi-card kpi-<?= $bwColor ?>">
    <div class="kpi-header">
      <div class="kpi-icon <?= $bwColor ?>"><i class="ti ti-activity"></i></div>
      <span class="badge badge-<?= $bwColor ?>" style="font-size:11px;"><?= $bwLabel ?></span>
    </div>
    <div class="kpi-label">Bullwhip Index</div>
    <div class="kpi-value" style="color:var(--<?= $bwColor ?>);"><?= number_format($bullwhip, 2) ?>×</div>
    <div class="kpi-change flat" style="font-size:11.5px;color:var(--text-muted);">
      <?php if ($bullwhip >= 2.0): ?>
        Order variance is <?= number_format($bullwhip,1) ?>× sales variance
      <?php elseif ($bullwhip >= 1.3): ?>
        Some order amplification detected
      <?php else: ?>
        Orders closely match real demand
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Main Grid -->
<div class="dashboard-grid">

  <!-- Left Column: Charts + Recent Sales -->
  <div style="display:flex;flex-direction:column;gap:16px;">

    <!-- Sales Trend -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">28-Day Sales Trend</span>
        <div class="chart-legend">
          <div class="chart-legend-item">
            <div class="chart-legend-dot" style="background:var(--primary);width:10px;height:3px;border-radius:2px;"></div>
            Revenue (LSL)
          </div>
        </div>
      </div>
      <div class="card-body" style="padding-bottom:16px;">
        <div class="chart-wrap" style="height:200px;">
          <canvas id="sales-trend-chart"></canvas>
        </div>
      </div>
    </div>

    <!-- Day-of-Week Revenue -->
    <div class="card">
      <div class="card-header">
        <span class="card-title"><i class="ti ti-calendar-week" style="margin-right:5px;color:var(--accent);"></i>Revenue by Day of Week</span>
        <span class="text-muted" style="font-size:.72rem;">Last 30 days</span>
      </div>
      <div class="card-body" style="padding-bottom:16px;">
        <div class="chart-wrap" style="height:150px;">
          <canvas id="dow-bar-chart"></canvas>
        </div>
      </div>
    </div>

    <!-- Recent Sales -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">Recent Sales</span>
        <a href="/khetla/sales/index.php" class="btn btn-ghost btn-sm">
          View all <i class="ti ti-arrow-right"></i>
        </a>
      </div>
      <div class="table-wrap">
        <?php if (empty($recentSales)): ?>
        <div class="empty-state">
          <div class="empty-icon"><i class="ti ti-shopping-cart" style="font-size:22px;"></i></div>
          <div class="empty-title">No sales recorded yet</div>
          <div class="empty-desc">Record your first sale to see activity here.</div>
          <a href="/khetla/sales/index.php" class="btn btn-primary">
            <i class="ti ti-plus"></i> Record a Sale
          </a>
        </div>
        <?php else: ?>
        <table class="data-table">
          <thead>
            <tr>
              <th>Date & Time</th>
              <th>Items</th>
              <th>Payment</th>
              <th class="text-right">Total</th>
              <th>Channel</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentSales as $sale):
              $pm = $sale['payment_method'];
              $pmBadge = ['cash'=>'badge-muted','mpesa'=>'badge-info','ecocash'=>'badge-success','credit'=>'badge-warning'];
              $pmLabel = ['cash'=>'Cash','mpesa'=>'M-Pesa','ecocash'=>'EcoCash','credit'=>'Credit'];
              $srcLabel = ['web'=>'Web','sms'=>'SMS','ussd'=>'USSD'];
            ?>
            <tr>
              <td style="font-family:var(--font-mono);font-size:12px;color:var(--text-tertiary);">
                <?= date('d M', strtotime($sale['created_at'])) ?><br>
                <span style="color:var(--text-muted);"><?= date('H:i', strtotime($sale['created_at'])) ?></span>
              </td>
              <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px;" title="<?= e($sale['items']) ?>">
                <?= e(mb_strimwidth($sale['items'] ?? '—', 0, 45, '…')) ?>
              </td>
              <td>
                <span class="badge <?= $pmBadge[$pm] ?? 'badge-muted' ?>">
                  <?= $pmLabel[$pm] ?? ucfirst($pm) ?>
                </span>
              </td>
              <td class="text-right" style="font-family:var(--font-mono);font-weight:600;color:var(--primary);">
                <?= lsl($sale['total']) ?>
              </td>
              <td style="font-size:12px;color:var(--text-muted);"><?= $srcLabel[$sale['source']] ?? 'Web' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Right Sidebar -->
  <div class="sidebar-panel">

    <!-- Bullwhip Gauge -->
    <div class="bullwhip-panel">
      <div class="bullwhip-header">
        <div class="bullwhip-icon-wrap"><i class="ti ti-activity"></i></div>
        <div>
          <div class="bullwhip-title">Bullwhip Indicator</div>
          <div class="bullwhip-subtitle">Var(Orders) ÷ Var(Sales)</div>
        </div>
      </div>
      <div class="bullwhip-body">
        <svg class="gauge-svg" viewBox="0 0 200 110">
          <path class="gauge-track" d="M 20 100 A 80 80 0 0 1 180 100" stroke-dasharray="251" stroke-dashoffset="0"/>
          <path class="gauge-fill" id="gauge-fill" d="M 20 100 A 80 80 0 0 1 180 100" stroke-dasharray="251" stroke-dashoffset="251"/>
          <circle cx="100" cy="100" r="5" fill="var(--surface-4)" stroke="var(--border-strong)" stroke-width="1.5"/>
          <text x="14"  y="116" font-size="8" fill="var(--text-muted)" font-family="Inter,sans-serif">1.0</text>
          <text x="90"  y="24"  font-size="8" fill="var(--text-muted)" font-family="Inter,sans-serif">2.5</text>
          <text x="172" y="116" font-size="8" fill="var(--text-muted)" font-family="Inter,sans-serif">4.0</text>
        </svg>
        <div class="gauge-value-label" id="gauge-value">—</div>
        <div class="gauge-status-label" id="gauge-status" style="color:var(--text-muted);">Loading…</div>
        <div class="gauge-explanation" id="gauge-explanation">
          <?php if ($bullwhip >= 2.0): ?>
            <strong>High Bullwhip Effect:</strong> Orders fluctuate <strong><?= number_format($bullwhip,1) ?>×</strong>
            more than actual sales. Smaller, more frequent orders can significantly reduce this.
          <?php elseif ($bullwhip >= 1.3): ?>
            <strong>Moderate amplification</strong> detected (<?= number_format($bullwhip,2) ?>×). Review batch order patterns.
          <?php else: ?>
            <strong>Healthy:</strong> Order patterns closely reflect real demand (<?= number_format($bullwhip,2) ?>×).
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Active Alerts -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">Active Alerts</span>
        <?php if ($alertCount > 0): ?>
        <span class="badge badge-danger"><?= $alertCount ?></span>
        <?php endif; ?>
      </div>
      <div class="card-body" style="padding:8px 12px;">
        <?php if (empty($sideAlerts)): ?>
        <div style="text-align:center;padding:20px;color:var(--text-muted);font-size:13px;">
          <i class="ti ti-circle-check" style="font-size:24px;display:block;margin-bottom:6px;color:var(--success);"></i>
          All clear — no active alerts
        </div>
        <?php else: ?>
        <div class="alert-list">
          <?php foreach ($sideAlerts as $al):
            [$icon, $color] = $alertIconMap[$al['type']] ?? ['ti-info-circle','info'];
          ?>
          <div class="alert-item">
            <div class="alert-item-icon <?= $color ?>">
              <i class="ti <?= $icon ?>"></i>
            </div>
            <div class="text">
              <div class="title"><?= e($al['title']) ?></div>
              <div class="desc"><?= e(mb_strimwidth($al['message'], 0, 60, '…')) ?></div>
            </div>
            <div class="time"><?= ago($al['created_at']) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
        <div style="padding:8px 0 4px;">
          <a href="/khetla/alerts/index.php" class="btn btn-ghost btn-sm btn-block">
            View all alerts <i class="ti ti-arrow-right"></i>
          </a>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Low Stock -->
    <?php if (!empty($stockAlerts)): ?>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Low Stock</span>
        <a href="/khetla/inventory/index.php" class="btn btn-ghost btn-sm">Manage</a>
      </div>
      <div class="card-body" style="padding:16px;">
        <div class="stock-strip">
          <?php foreach (array_slice($stockAlerts, 0, 6) as $item):
            $pct = min(100, max(0, (int)($item['stock_pct'] ?? 0)));
            $barClass = $pct < 30 ? 'danger' : ($pct < 60 ? 'warning' : 'success');
          ?>
          <div class="stock-row">
            <div class="stock-row-name" title="<?= e($item['name']) ?>"><?= e($item['name']) ?></div>
            <div class="progress thin" style="margin-top:1px;">
              <div class="progress-bar <?= $barClass ?>" style="width:<?= $pct ?>%"></div>
            </div>
            <div class="stock-row-qty" style="color:var(--<?= $pct < 30 ? 'danger' : 'warning' ?>);">
              <?= $item['current_stock'] ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /sidebar-panel -->
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  initSalesTrendChart('sales-trend-chart', <?= $chartLabels ?>, <?= $chartData ?>);
  initBarChart('dow-bar-chart', <?= $dowLabelsJson ?>, <?= $dowDataJson ?>);
  updateBullwhipGauge(<?= $bullwhip ?>);
  startLiveRefresh(30000);
});
</script>

<?php layout_close(); ?>
