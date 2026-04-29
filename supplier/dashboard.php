<?php
/**
 * Khetla — Supplier Dashboard Portal
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['supplier','admin','owner']);
$tenantId = current_tenant();

// For supplier user: find their supplier record
$supplierId = null;
if ($user['role'] === 'supplier') {
    $sStmt = db()->prepare("SELECT id FROM suppliers WHERE user_id = ?");
    $sStmt->execute([$user['id']]);
    $sRow = $sStmt->fetch();
    $supplierId = $sRow['id'] ?? null;
}

// Active orders directed to this supplier
$ordSql = "SELECT po.*, u.name as created_by_name,
                  COUNT(poi.id) as item_count,
                  SUM(poi.qty_ordered * poi.unit_cost) as po_value
           FROM purchase_orders po
           JOIN suppliers s ON s.id = po.supplier_id
           LEFT JOIN users u ON u.id = po.created_by
           LEFT JOIN po_items poi ON poi.po_id = po.id
           WHERE po.tenant_id = ?
             AND po.status NOT IN ('delivered','cancelled')";
$ordParams = [$tenantId];
if ($supplierId) { $ordSql .= " AND po.supplier_id = ?"; $ordParams[] = $supplierId; }
$ordSql .= " GROUP BY po.id ORDER BY po.created_at DESC";

$ordStmt = db()->prepare($ordSql);
$ordStmt->execute($ordParams);
$activeOrders = $ordStmt->fetchAll();

// Aggregate demand view (anonymised for supplier) — weekly totals per product
$demandSql = "SELECT p.name as product_name, p.sku,
                     SUM(si.qty) as total_sold, s.id as supplier_id,
                     s.name as supplier_name
              FROM sale_items si
              JOIN products p ON p.id = si.product_id
              JOIN suppliers s ON s.id = p.supplier_id
              JOIN sales sale ON sale.id = si.sale_id
              WHERE sale.tenant_id = ?
                AND sale.sale_date >= DATE_SUB(CURDATE(), INTERVAL 4 WEEK)";
$demandParams = [$tenantId];
if ($supplierId) { $demandSql .= " AND p.supplier_id = ?"; $demandParams[] = $supplierId; }
$demandSql .= " GROUP BY p.id ORDER BY total_sold DESC";
$demandStmt = db()->prepare($demandSql);
$demandStmt->execute($demandParams);
$demandData = $demandStmt->fetchAll();

// Performance metrics
$perfSql = "SELECT s.name, s.avg_lead_time_days, s.fill_rate,
                   COUNT(po.id) as total_orders,
                   SUM(po.status='delivered') as delivered_count
            FROM suppliers s
            LEFT JOIN purchase_orders po ON po.supplier_id = s.id AND po.tenant_id = ?
            WHERE s.tenant_id = ?";
$perfParams = [$tenantId, $tenantId];
if ($supplierId) { $perfSql .= " AND s.id = ?"; $perfParams[] = $supplierId; }
$perfSql .= " GROUP BY s.id";
$perfStmt = db()->prepare($perfSql);
$perfStmt->execute($perfParams);
$perfData = $perfStmt->fetchAll();

$statusColors = ['draft'=>'muted','sent'=>'info','confirmed'=>'accent','dispatched'=>'warning','delivered'=>'success','cancelled'=>'danger'];

$alertCount = get_unread_alerts($tenantId);
layout_open(t('nav.supplier'), $user, 'supplier', $alertCount);
?>

<div class="page-header">
  <div>
    <h1>🏭 <?= t('nav.supplier') ?></h1>
    <p class="page-subtitle">Manage incoming orders and track demand trends</p>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:1.25rem;align-items:start;">
  <div>

    <!-- Active Orders -->
    <div class="card mb-2">
      <div class="card-header">
        <span class="card-title">📋 Active Purchase Orders</span>
        <span class="badge badge-accent"><?= count($activeOrders) ?> active</span>
      </div>
      <?php if (empty($activeOrders)): ?>
      <div class="empty-state"><div class="empty-icon">📋</div><div class="empty-title">No active orders</div></div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>#PO</th><th>From</th><th>Items</th><th class="text-right">Value</th><th>Expected</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            <?php foreach ($activeOrders as $po): ?>
            <tr>
              <td class="text-mono fw-600" style="color:var(--accent);">#<?= $po['id'] ?></td>
              <td style="font-weight:500;"><?= e($po['created_by_name']) ?></td>
              <td class="text-muted"><?= $po['item_count'] ?> item(s)</td>
              <td class="text-right text-mono"><?= lsl($po['po_value']??0) ?></td>
              <td class="text-mono" style="font-size:.8rem;"><?= $po['expected_date'] ? date_label($po['expected_date']) : '—' ?></td>
              <td><span class="badge badge-<?= $statusColors[$po['status']] ?>"><?= ucfirst($po['status']) ?></span></td>
              <td>
                <form method="POST" action="/khetla/supplier/update_order.php" style="display:flex;gap:.4rem;">
                  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                  <input type="hidden" name="po_id" value="<?= $po['id'] ?>">
                  <?php
                  $nextStatus = ['sent'=>'confirmed','confirmed'=>'dispatched','dispatched'=>'delivered'];
                  $nextLabel  = ['sent'=>'✅ Confirm','confirmed'=>'🚚 Dispatch','dispatched'=>'📦 Deliver'];
                  $n = $nextStatus[$po['status']] ?? null;
                  if ($n):
                  ?>
                  <input type="hidden" name="new_status" value="<?= $n ?>">
                  <button type="submit" class="btn btn-primary btn-sm"><?= $nextLabel[$po['status']] ?></button>
                  <?php endif; ?>
                  <a href="/khetla/orders/view.php?id=<?= $po['id'] ?>" class="btn btn-ghost btn-sm">View</a>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Aggregate Demand Trends -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">📊 Demand Trends (Last 4 Weeks)</span>
        <span class="badge badge-info" style="font-size:.7rem;">Aggregated · Anonymised</span>
      </div>
      <?php if (empty($demandData)): ?>
      <div class="empty-state" style="padding:2rem;"><div class="empty-title">No demand data yet</div></div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Product</th><th>SKU</th><th class="text-right">Units Sold (4wk)</th><th>Trend</th></tr></thead>
          <tbody>
            <?php
            $maxSold = max(array_column($demandData,'total_sold')) ?: 1;
            foreach ($demandData as $d):
              $pct = round($d['total_sold']/$maxSold*100);
            ?>
            <tr>
              <td style="font-weight:500;font-size:.88rem;"><?= e($d['product_name']) ?></td>
              <td class="text-mono text-muted" style="font-size:.78rem;"><?= e($d['sku']) ?></td>
              <td class="text-right text-mono fw-600"><?= $d['total_sold'] ?></td>
              <td style="width:160px;">
                <div class="progress"><div class="progress-bar accent" style="width:<?= $pct ?>%"></div></div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /left col -->

  <!-- Performance Panel -->
  <div class="card">
    <div class="card-header"><span class="card-title">🏆 Supplier Performance</span></div>
    <div class="card-body">
      <?php foreach ($perfData as $perf):
        $ontime = $perf['total_orders'] > 0 ? round($perf['delivered_count']/$perf['total_orders']*100,0) : 0;
      ?>
      <div style="margin-bottom:1.5rem;padding-bottom:1.5rem;border-bottom:1px solid var(--border);">
        <div style="font-weight:700;margin-bottom:.75rem;font-size:.95rem;"><?= e($perf['name']) ?></div>
        <div class="stat-row mb-1">
          <div class="stat-item"><div class="stat-label">Lead Time</div><div class="stat-val"><?= $perf['avg_lead_time_days'] ?>d</div></div>
          <div class="stat-item"><div class="stat-label">Fill Rate</div><div class="stat-val"><?= $perf['fill_rate'] ?>%</div></div>
          <div class="stat-item"><div class="stat-label">Orders</div><div class="stat-val"><?= $perf['total_orders'] ?></div></div>
        </div>
        <div class="form-label" style="margin-bottom:.3rem;">On-Time Delivery Rate</div>
        <div class="progress mb-1"><div class="progress-bar <?= $ontime >= 90?'success':($ontime>=70?'warning':'danger') ?>" style="width:<?= $ontime ?>%"></div></div>
        <div style="font-size:.75rem;color:var(--text-muted);"><?= $ontime ?>% (<?= $perf['delivered_count'] ?> / <?= $perf['total_orders'] ?> delivered)</div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

</div>

<?php layout_close(); ?>
