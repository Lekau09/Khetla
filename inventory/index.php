<?php
/**
 * Khetla — Inventory Management
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','assistant','admin']);
$tenantId = current_tenant();

$filterCat = $_GET['cat']  ?? '';
$search    = $_GET['q']    ?? '';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 30;
$offset    = ($page - 1) * $perPage;

$baseWhere  = "p.tenant_id = ? AND p.is_active = 1";
$baseParams = [$tenantId];
if ($filterCat) { $baseWhere .= " AND p.category_id = ?"; $baseParams[] = $filterCat; }
if ($search)    { $baseWhere .= " AND (p.name LIKE ? OR p.sku LIKE ?)"; $baseParams[] = "%$search%"; $baseParams[] = "%$search%"; }

$countStmt = db()->prepare("SELECT COUNT(*) FROM products p WHERE $baseWhere");
$countStmt->execute($baseParams);
$totalProducts = (int)$countStmt->fetchColumn();
$totalPages    = max(1, (int)ceil($totalProducts / $perPage));

$sql = "SELECT p.*, c.name as category_name, s.name as supplier_name,
               ROUND((p.current_stock / GREATEST(p.reorder_threshold,1)) * 100, 0) as stock_pct
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN suppliers  s ON s.id = p.supplier_id
        WHERE $baseWhere
        ORDER BY p.name
        LIMIT ? OFFSET ?";

$stmt = db()->prepare($sql);
$stmt->execute(array_merge($baseParams, [$perPage, $offset]));
$products = $stmt->fetchAll();

$categories = get_categories();
$suppliers  = get_suppliers($tenantId);

// Recent movements
$movStmt = db()->prepare("SELECT sm.*, p.name as product_name, u.name as user_name
    FROM stock_movements sm
    LEFT JOIN products p ON p.id = sm.product_id
    LEFT JOIN users u    ON u.id = sm.user_id
    WHERE sm.tenant_id = ?
    ORDER BY sm.created_at DESC LIMIT 15");
$movStmt->execute([$tenantId]);
$movements = $movStmt->fetchAll();

$alertCount = get_unread_alerts($tenantId);
layout_open(t('inv.title'), $user, 'inventory', $alertCount);
?>

<div class="page-header">
  <div>
    <h1><?= t('inv.title') ?></h1>
    <p class="page-subtitle">Product catalogue, stock levels, and movement audit log</p>
  </div>
  <div class="page-actions">
    <?php if (is_role('owner','admin')): ?>
    <a href="/khetla/inventory/product_form.php" class="btn btn-accent">➕ <?= t('inv.add_product') ?></a>
    <?php endif; ?>
    <a href="/khetla/reports/export.php?type=inventory" class="btn btn-ghost">📥 Export CSV</a>
  </div>
</div>

<!-- Quick Stats -->
<?php
$totalValue = array_sum(array_map(fn($p) => $p['current_stock'] * $p['unit_cost'], $products));
$outOfStock = count(array_filter($products, fn($p) => $p['current_stock'] === 0));
$lowStock   = count(array_filter($products, fn($p) => $p['current_stock'] > 0 && $p['current_stock'] <= $p['reorder_threshold']));
?>
<div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.5rem;">
  <div class="kpi-card">
    <div class="kpi-label">Total SKUs</div>
    <div class="kpi-value" style="font-size:1.6rem;"><?= count($products) ?></div>
  </div>
  <div class="kpi-card kpi-accent">
    <div class="kpi-label">Stock Value</div>
    <div class="kpi-value text-accent" style="font-size:1.3rem;"><?= lsl($totalValue) ?></div>
    <div class="kpi-change flat" style="font-size:.72rem;">At cost price</div>
  </div>
  <div class="kpi-card kpi-danger">
    <div class="kpi-label">Out of Stock</div>
    <div class="kpi-value" style="color:var(--danger);font-size:1.6rem;"><?= $outOfStock ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Below Reorder</div>
    <div class="kpi-value" style="color:var(--warning);font-size:1.6rem;"><?= $lowStock ?></div>
  </div>
</div>

<!-- Tabs -->
<div class="tab-list" id="inv-tabs">
  <button class="tab-item active" onclick="switchTab('catalogue')">📦 Catalogue</button>
  <button class="tab-item" onclick="switchTab('movements')">🔄 <?= t('inv.movements') ?></button>
</div>

<!-- ── Catalogue Tab ── -->
<div id="tab-catalogue">
  <!-- Filter -->
  <div class="card mb-2">
    <div class="card-body" style="padding:.7rem 1.25rem;">
      <form method="GET" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:flex-end;">
        <div class="search-wrap" style="flex:2;min-width:180px;">
          <span class="search-icon">🔍</span>
          <input type="text" name="q" class="form-control" value="<?= e($search) ?>"
                 placeholder="Search by name or SKU…" style="padding-left:2.3rem;height:36px;">
        </div>
        <div style="flex:1;min-width:140px;">
          <select name="cat" class="form-control" style="height:36px;">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $filterCat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="/khetla/inventory/index.php" class="btn btn-ghost btn-sm">Clear</a>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="table-wrap">
      <?php if (empty($products)): ?>
      <div class="empty-state">
        <div class="empty-icon">📦</div>
        <div class="empty-title">No products found</div>
        <div class="empty-desc">Add your first product to start tracking inventory.</div>
      </div>
      <?php else: ?>
      <table class="data-table">
        <thead>
          <tr>
            <th><?= t('inv.sku') ?></th>
            <th><?= t('inv.name') ?></th>
            <th><?= t('inv.category') ?></th>
            <th><?= t('inv.supplier') ?></th>
            <th class="text-right"><?= t('inv.cost') ?></th>
            <th class="text-right"><?= t('inv.price') ?></th>
            <th>Stock Level</th>
            <th class="text-right"><?= t('inv.reorder') ?></th>
            <th><?= t('lbl.actions') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($products as $p):
            $pct = min(100, max(0, (int)$p['stock_pct']));
            if ($p['current_stock'] == 0)                $stockClass = 'critical';
            elseif ($p['current_stock'] <= $p['reorder_threshold']) $stockClass = 'low';
            else $stockClass = 'ok';
            $barClass = $stockClass === 'ok' ? 'success' : ($stockClass === 'low' ? 'warning' : 'danger');
          ?>
          <tr data-searchable>
            <td class="text-mono" style="font-size:.8rem;color:var(--text-muted);"><?= e($p['sku']) ?></td>
            <td style="font-weight:600;font-size:.9rem;"><?= e($p['name']) ?>
              <div style="font-size:.72rem;color:var(--text-muted);"><?= e($p['unit']) ?></div>
            </td>
            <td style="font-size:.82rem;"><?= e($p['category_name'] ?? '—') ?></td>
            <td style="font-size:.82rem;"><?= e($p['supplier_name'] ?? '—') ?></td>
            <td class="text-right text-mono" style="font-size:.85rem;"><?= lsl($p['unit_cost']) ?></td>
            <td class="text-right text-mono fw-600" style="font-size:.85rem;color:var(--accent);"><?= lsl($p['selling_price']) ?></td>
            <td style="min-width:160px;">
              <div class="stock-indicator" style="margin-bottom:.3rem;">
                <div class="stock-dot <?= $stockClass ?>"></div>
                <span class="text-mono fw-600" style="font-size:.88rem;"><?= $p['current_stock'] ?></span>
                <span class="text-muted" style="font-size:.75rem;"><?= e($p['unit']) ?></span>
              </div>
              <div class="progress" style="height:4px;">
                <div class="progress-bar <?= $barClass ?>" style="width:<?= $pct ?>%"></div>
              </div>
            </td>
            <td class="text-right text-mono" style="font-size:.82rem;"><?= $p['reorder_threshold'] ?></td>
            <td>
              <div class="d-flex gap-1">
                <?php if (is_role('owner','admin')): ?>
                <a href="/khetla/inventory/product_form.php?id=<?= $p['id'] ?>" class="btn btn-ghost btn-sm btn-icon" title="Edit">✏️</a>
                <?php endif; ?>
                <a href="/khetla/inventory/adjust.php?id=<?= $p['id'] ?>" class="btn btn-ghost btn-sm btn-icon" title="Adjust Stock">🔧</a>
                <a href="/khetla/forecast/index.php?product=<?= $p['id'] ?>" class="btn btn-ghost btn-sm btn-icon" title="Forecast">📈</a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
      <?php if ($page > 1): ?>
      <a href="?page=<?= $page-1 ?>&cat=<?= urlencode($filterCat) ?>&q=<?= urlencode($search) ?>" class="page-btn"><i class="ti ti-chevron-left"></i></a>
      <?php else: ?><button class="page-btn" disabled><i class="ti ti-chevron-left"></i></button><?php endif; ?>
      <?php
      $start = max(1, $page-2); $end = min($totalPages, $page+2);
      if ($start > 1) echo '<span class="page-info">…</span>';
      for ($i = $start; $i <= $end; $i++):
      ?>
      <a href="?page=<?= $i ?>&cat=<?= urlencode($filterCat) ?>&q=<?= urlencode($search) ?>"
         class="page-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
      <?php endfor; if ($end < $totalPages) echo '<span class="page-info">…</span>'; ?>
      <?php if ($page < $totalPages): ?>
      <a href="?page=<?= $page+1 ?>&cat=<?= urlencode($filterCat) ?>&q=<?= urlencode($search) ?>" class="page-btn"><i class="ti ti-chevron-right"></i></a>
      <?php else: ?><button class="page-btn" disabled><i class="ti ti-chevron-right"></i></button><?php endif; ?>
      <span class="page-info"><?= number_format($totalProducts) ?> products · <?= $perPage ?>/page</span>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ── Movements Tab ── -->
<div id="tab-movements" style="display:none;">
  <div class="card">
    <div class="card-header">
      <span class="card-title">🔄 Stock Movement Audit Log</span>
      <span class="text-muted" style="font-size:.8rem;">Last 15 movements</span>
    </div>
    <div class="table-wrap">
      <?php if (empty($movements)): ?>
      <div class="empty-state">
        <div class="empty-icon">🔄</div>
        <div class="empty-title">No movements yet</div>
      </div>
      <?php else: ?>
      <table class="data-table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Product</th>
            <th>Type</th>
            <th>Change</th>
            <th>Stock After</th>
            <th>Reference</th>
            <th>User</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($movements as $m):
            $typeMap = [
              'sale'                => ['🛒 Sale',         'danger'],
              'goods_received'      => ['📥 Received',     'success'],
              'adjustment_damage'   => ['💔 Damage',       'danger'],
              'adjustment_theft'    => ['🚨 Theft',        'danger'],
              'adjustment_return'   => ['↩ Return',        'info'],
              'adjustment_other'    => ['🔧 Adjustment',   'muted'],
            ];
            [$typeLabel, $typeColor] = $typeMap[$m['type']] ?? ['Unknown','muted'];
          ?>
          <tr>
            <td class="text-mono" style="font-size:.78rem;"><?= datetime_label($m['created_at']) ?></td>
            <td style="font-size:.85rem;font-weight:500;"><?= e($m['product_name']) ?></td>
            <td><span class="badge badge-<?= $typeColor ?>"><?= $typeLabel ?></span></td>
            <td class="text-mono fw-600" style="color:<?= $m['qty_change'] > 0 ? 'var(--success)' : 'var(--danger)' ?>;">
              <?= $m['qty_change'] > 0 ? '+' : '' ?><?= $m['qty_change'] ?>
            </td>
            <td class="text-mono" style="font-size:.88rem;"><?= $m['stock_after'] ?></td>
            <td class="text-muted" style="font-size:.78rem;"><?= e($m['reference'] ?? '—') ?></td>
            <td style="font-size:.82rem;"><?= e($m['user_name'] ?? '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
function switchTab(name) {
  document.querySelectorAll('[id^="tab-"]').forEach(t => t.style.display = 'none');
  document.getElementById('tab-' + name).style.display = '';
  document.querySelectorAll('#inv-tabs .tab-item').forEach(t => t.classList.remove('active'));
  event.target.classList.add('active');
}
</script>

<?php layout_close(); ?>
