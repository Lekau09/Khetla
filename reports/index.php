<?php
/**
 * Khetla — Reports Hub
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');

// ── Sales by Product ───────────────────────────────────────────────
$salesByProduct = db()->prepare("
    SELECT p.name, p.sku, p.unit, SUM(si.qty) as total_qty,
           SUM(si.qty * si.unit_price) as revenue,
           SUM(si.qty * p.unit_cost) as cost,
           SUM(si.qty * (si.unit_price - p.unit_cost)) as profit
    FROM sale_items si
    JOIN products p ON p.id = si.product_id
    JOIN sales s ON s.id = si.sale_id
    WHERE s.tenant_id = ? AND s.sale_date BETWEEN ? AND ?
    GROUP BY p.id ORDER BY revenue DESC
");
$salesByProduct->execute([$tenantId, $from, $to]);
$productSales = $salesByProduct->fetchAll();

// ── Payment methods ────────────────────────────────────────────────
$pmStmt = db()->prepare("
    SELECT payment_method, COUNT(*) as cnt, SUM(total) as total
    FROM sales WHERE tenant_id=? AND sale_date BETWEEN ? AND ?
    GROUP BY payment_method ORDER BY total DESC
");
$pmStmt->execute([$tenantId,$from,$to]);
$paymentMethods = $pmStmt->fetchAll();

// ── Inventory Turnover ─────────────────────────────────────────────
$turnoverStmt = db()->prepare("
    SELECT p.name, p.sku, p.unit,
           COALESCE(SUM(CASE WHEN sm.type='sale' THEN ABS(sm.qty_change) ELSE 0 END),0) as sold_qty,
           p.current_stock,
           p.unit_cost,
           CASE WHEN p.current_stock > 0
                THEN ROUND(SUM(CASE WHEN sm.type='sale' THEN ABS(sm.qty_change) ELSE 0 END) / p.current_stock, 2)
                ELSE NULL END as turnover_ratio
    FROM products p
    LEFT JOIN stock_movements sm ON sm.product_id=p.id AND sm.tenant_id=? AND sm.created_at >= DATE_SUB(CURDATE(),INTERVAL 30 DAY)
    WHERE p.tenant_id=? AND p.is_active=1
    GROUP BY p.id ORDER BY ISNULL(turnover_ratio), turnover_ratio DESC
");
$turnoverStmt->execute([$tenantId,$tenantId]);
$turnover = $turnoverStmt->fetchAll();

// ── Supplier Performance ───────────────────────────────────────────
$supPerfStmt = db()->prepare("
    SELECT s.name, s.avg_lead_time_days, s.fill_rate,
           COUNT(po.id) as total_pos,
           SUM(po.status='delivered') as delivered,
           SUM(poi.qty_ordered) as ordered_qty,
           SUM(poi.qty_received) as received_qty
    FROM suppliers s
    LEFT JOIN purchase_orders po ON po.supplier_id=s.id AND po.tenant_id=?
    LEFT JOIN po_items poi        ON poi.po_id=po.id
    WHERE s.tenant_id=?
    GROUP BY s.id ORDER BY s.name
");
$supPerfStmt->execute([$tenantId,$tenantId]);
$supPerf = $supPerfStmt->fetchAll();

// Period summary
$periodStmt = db()->prepare("SELECT COALESCE(SUM(total),0) as revenue, COUNT(*) as txns FROM sales WHERE tenant_id=? AND sale_date BETWEEN ? AND ?");
$periodStmt->execute([$tenantId,$from,$to]);
$period = $periodStmt->fetch();
$totalCost   = array_sum(array_column($productSales,'cost'));
$totalProfit = array_sum(array_column($productSales,'profit'));

$alertCount = get_unread_alerts($tenantId);
layout_open(t('nav.reports'), $user, 'reports', $alertCount);
?>

<div class="page-header">
  <div>
    <h1>📄 <?= t('nav.reports') ?></h1>
    <p class="page-subtitle">Sales, inventory, and supplier performance analytics</p>
  </div>
  <div class="page-actions">
    <a href="/khetla/reports/export.php?type=sales&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>" class="btn btn-ghost btn-sm">📥 Sales CSV</a>
    <a href="/khetla/reports/export.php?type=inventory" class="btn btn-ghost btn-sm">📥 Inventory CSV</a>
    <a href="/khetla/reports/export.php?type=supplier" class="btn btn-ghost btn-sm">📥 Supplier CSV</a>
  </div>
</div>

<!-- Quick links to advanced reports -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-bottom:1.25rem;">
  <a href="/khetla/reports/profitability.php" style="text-decoration:none;">
    <div class="card" style="cursor:pointer;transition:border-color var(--t-fast),box-shadow var(--t-fast);"
         onmouseover="this.style.borderColor='var(--primary)';this.style.boxShadow='var(--shadow-md)'"
         onmouseout="this.style.borderColor='';this.style.boxShadow=''">
      <div class="card-body" style="padding:1.1rem 1.25rem;display:flex;align-items:center;gap:.9rem;">
        <div style="width:42px;height:42px;border-radius:10px;background:var(--primary-light);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i class="ti ti-chart-area" style="font-size:20px;color:var(--primary);"></i>
        </div>
        <div>
          <div style="font-weight:600;font-size:.9rem;color:var(--text-primary);">Product Profitability</div>
          <div style="font-size:.75rem;color:var(--text-muted);margin-top:1px;">Margin, velocity, sparklines</div>
        </div>
        <i class="ti ti-arrow-right" style="margin-left:auto;color:var(--text-muted);"></i>
      </div>
    </div>
  </a>
  <a href="/khetla/reports/staff.php" style="text-decoration:none;">
    <div class="card" style="cursor:pointer;transition:border-color var(--t-fast),box-shadow var(--t-fast);"
         onmouseover="this.style.borderColor='var(--success)';this.style.boxShadow='var(--shadow-md)'"
         onmouseout="this.style.borderColor='';this.style.boxShadow=''">
      <div class="card-body" style="padding:1.1rem 1.25rem;display:flex;align-items:center;gap:.9rem;">
        <div style="width:42px;height:42px;border-radius:10px;background:var(--success-light);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i class="ti ti-users" style="font-size:20px;color:var(--success);"></i>
        </div>
        <div>
          <div style="font-weight:600;font-size:.9rem;color:var(--text-primary);">Staff Performance</div>
          <div style="font-size:.75rem;color:var(--text-muted);margin-top:1px;">Leaderboard & 14-day trends</div>
        </div>
        <i class="ti ti-arrow-right" style="margin-left:auto;color:var(--text-muted);"></i>
      </div>
    </div>
  </a>
  <a href="/khetla/admin/audit.php" style="text-decoration:none;">
    <div class="card" style="cursor:pointer;transition:border-color var(--t-fast),box-shadow var(--t-fast);"
         onmouseover="this.style.borderColor='var(--warning)';this.style.boxShadow='var(--shadow-md)'"
         onmouseout="this.style.borderColor='';this.style.boxShadow=''">
      <div class="card-body" style="padding:1.1rem 1.25rem;display:flex;align-items:center;gap:.9rem;">
        <div style="width:42px;height:42px;border-radius:10px;background:var(--warning-light);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i class="ti ti-clipboard-data" style="font-size:20px;color:var(--warning);"></i>
        </div>
        <div>
          <div style="font-weight:600;font-size:.9rem;color:var(--text-primary);">Audit Log</div>
          <div style="font-size:.75rem;color:var(--text-muted);margin-top:1px;">Stock movements history</div>
        </div>
        <i class="ti ti-arrow-right" style="margin-left:auto;color:var(--text-muted);"></i>
      </div>
    </div>
  </a>
</div>

<!-- Date filter -->
<div class="card mb-2"><div class="card-body" style="padding:.7rem 1.25rem;">
  <form method="GET" style="display:flex;gap:.75rem;align-items:flex-end;flex-wrap:wrap;">
    <div class="form-group" style="margin:0;flex:1;min-width:140px;"><label class="form-label">From</label>
      <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
    </div>
    <div class="form-group" style="margin:0;flex:1;min-width:140px;"><label class="form-label">To</label>
      <input type="date" name="to"   class="form-control" value="<?= e($to) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Apply</button>
  </form>
</div></div>

<!-- Period KPIs -->
<div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.5rem;">
  <div class="kpi-card kpi-accent">
    <div class="kpi-label">Revenue</div>
    <div class="kpi-value text-accent" style="font-size:1.3rem;"><?= lsl($period['revenue']) ?></div>
    <div class="kpi-change flat"><?= $period['txns'] ?> transactions</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Cost of Goods</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--danger);"><?= lsl($totalCost) ?></div>
  </div>
  <div class="kpi-card kpi-success">
    <div class="kpi-label">Gross Profit</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--success);"><?= lsl($totalProfit) ?></div>
    <div class="kpi-change up"><?= $period['revenue'] > 0 ? pct($totalProfit / $period['revenue'] * 100) : '0%' ?> margin</div>
  </div>
  <div class="kpi-card kpi-info">
    <div class="kpi-label">Products Sold</div>
    <div class="kpi-value" style="color:var(--info);font-size:1.6rem;"><?= count($productSales) ?></div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 300px;gap:1.25rem;margin-bottom:1.25rem;">

  <!-- Sales by Product -->
  <div class="card">
    <div class="card-header"><span class="card-title">🛒 Sales by Product</span></div>
    <div class="table-wrap">
      <?php if (empty($productSales)): ?>
      <div class="empty-state" style="padding:2rem;"><div class="empty-title">No sales in this period</div></div>
      <?php else: ?>
      <table class="data-table">
        <thead><tr><th>Product</th><th class="text-right">Units</th><th class="text-right">Revenue</th><th class="text-right">Cost</th><th class="text-right">Profit</th><th>Margin</th></tr></thead>
        <tbody>
          <?php foreach ($productSales as $ps):
            $margin = $ps['revenue'] > 0 ? $ps['profit'] / $ps['revenue'] * 100 : 0;
          ?>
          <tr>
            <td><div style="font-weight:500;font-size:.88rem;"><?= e($ps['name']) ?></div>
                <div class="text-muted" style="font-size:.72rem;"><?= e($ps['sku']) ?></div></td>
            <td class="text-right text-mono"><?= $ps['total_qty'] ?></td>
            <td class="text-right text-mono" style="color:var(--accent);"><?= lsl($ps['revenue']) ?></td>
            <td class="text-right text-mono text-muted"><?= lsl($ps['cost']) ?></td>
            <td class="text-right text-mono" style="color:var(--success);"><?= lsl($ps['profit']) ?></td>
            <td style="width:80px;">
              <div class="progress"><div class="progress-bar <?= $margin>=40?'success':($margin>=20?'warning':'danger') ?>" style="width:<?= min(100,$margin) ?>%"></div></div>
              <div style="font-size:.68rem;color:var(--text-muted);margin-top:.2rem;"><?= pct($margin) ?></div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- Payment Method Breakdown -->
  <div class="card">
    <div class="card-header"><span class="card-title">💳 Payment Methods</span></div>
    <div class="card-body">
      <div style="height:180px;"><canvas id="pm-donut"></canvas></div>
      <div style="margin-top:1rem;">
        <?php foreach ($paymentMethods as $pm):
          $pmIcons = ['cash'=>'💵','mpesa'=>'📱','ecocash'=>'📲','credit'=>'💳'];
        ?>
        <div style="display:flex;justify-content:space-between;padding:.4rem 0;border-bottom:1px solid var(--border);font-size:.85rem;">
          <span><?= $pmIcons[$pm['payment_method']] ?? '' ?> <?= ucfirst($pm['payment_method']) ?></span>
          <span class="text-mono fw-600" style="color:var(--accent);"><?= lsl($pm['total']) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

</div>

<!-- Inventory Turnover -->
<div class="card mb-2">
  <div class="card-header">
    <span class="card-title">🔄 Inventory Turnover (30 days)</span>
    <span class="text-muted" style="font-size:.75rem;">Higher = faster-selling. Below 1 = dead stock risk.</span>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Product</th><th class="text-right">Sold (30d)</th><th class="text-right">In Stock</th><th>Turnover</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($turnover as $t):
          $tr = $t['turnover_ratio'] ?? 0;
        ?>
        <tr>
          <td><div style="font-weight:500;font-size:.88rem;"><?= e($t['name']) ?></div>
              <div class="text-muted" style="font-size:.72rem;"><?= e($t['sku']) ?></div></td>
          <td class="text-right text-mono"><?= $t['sold_qty'] ?></td>
          <td class="text-right text-mono"><?= $t['current_stock'] ?></td>
          <td style="width:160px;">
            <div class="d-flex align-center gap-1">
              <div class="progress" style="flex:1;"><div class="progress-bar <?= $tr>=3?'success':($tr>=1?'warning':'danger') ?>" style="width:<?= min(100,$tr*25) ?>%"></div></div>
              <span class="text-mono" style="font-size:.82rem;width:32px;text-align:right;"><?= $tr ? number_format($tr,1).'×' : '—' ?></span>
            </div>
          </td>
          <td>
            <?php if ($t['current_stock'] == 0): ?>
              <span class="badge badge-danger">Out of Stock</span>
            <?php elseif ($tr < 1): ?>
              <span class="badge badge-warning">⚠ Slow Moving</span>
            <?php elseif ($tr >= 3): ?>
              <span class="badge badge-success">🚀 Fast Moving</span>
            <?php else: ?>
              <span class="badge badge-muted">Normal</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Supplier Scorecard -->
<div class="card">
  <div class="card-header"><span class="card-title">🏆 Supplier Performance Scorecard</span></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Supplier</th><th class="text-right">Lead Time</th><th class="text-right">Fill Rate</th><th class="text-right">Orders</th><th class="text-right">Delivered</th><th>Delivery Rate</th></tr></thead>
      <tbody>
        <?php foreach ($supPerf as $sp):
          $dRate = $sp['total_pos'] > 0 ? round($sp['delivered']/$sp['total_pos']*100,0) : 0;
        ?>
        <tr>
          <td style="font-weight:600;font-size:.9rem;"><?= e($sp['name']) ?></td>
          <td class="text-right text-mono"><?= $sp['avg_lead_time_days'] ?> days</td>
          <td class="text-right text-mono"><?= pct($sp['fill_rate']) ?></td>
          <td class="text-right text-mono"><?= $sp['total_pos'] ?></td>
          <td class="text-right text-mono"><?= $sp['delivered'] ?></td>
          <td style="width:160px;">
            <div class="d-flex align-center gap-1">
              <div class="progress" style="flex:1;"><div class="progress-bar <?= $dRate>=90?'success':($dRate>=70?'warning':'danger') ?>" style="width:<?= $dRate ?>%"></div></div>
              <span class="text-mono" style="font-size:.8rem;width:36px;text-align:right;"><?= $dRate ?>%</span>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const pmData = <?= json_encode(array_map(fn($r)=>round($r['total'],2), $paymentMethods)) ?>;
  initPaymentDonut('pm-donut', pmData.length ? pmData : [0,0,0,0]);
});
</script>

<?php layout_close(); ?>
