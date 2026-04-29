<?php
/**
 * Khetla — Sales Entry & History
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','assistant','admin']);
$tenantId = current_tenant();

// Filters
$dateFrom = $_GET['from']   ?? date('Y-m-01');
$dateTo   = $_GET['to']     ?? date('Y-m-d');
$method   = $_GET['method'] ?? '';
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 25;
$offset   = ($page - 1) * $perPage;

$baseWhere  = "s.tenant_id = ? AND s.sale_date BETWEEN ? AND ?";
$baseParams = [$tenantId, $dateFrom, $dateTo];
if ($method) { $baseWhere .= " AND s.payment_method = ?"; $baseParams[] = $method; }

// Total count for pagination
$countStmt = db()->prepare("SELECT COUNT(DISTINCT s.id) FROM sales s WHERE $baseWhere");
$countStmt->execute($baseParams);
$totalSales = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalSales / $perPage));

$sql = "SELECT s.*, u.name as cashier,
               COUNT(si.id) as item_count,
               GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ', ') as items
        FROM sales s
        LEFT JOIN users u      ON u.id = s.user_id
        LEFT JOIN sale_items si ON si.sale_id = s.id
        LEFT JOIN products p   ON p.id = si.product_id
        WHERE $baseWhere
        GROUP BY s.id ORDER BY s.created_at DESC
        LIMIT ? OFFSET ?";
$params = array_merge($baseParams, [$perPage, $offset]);

$stmt = db()->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Summary stats for the period
$sumStmt = db()->prepare("SELECT COALESCE(SUM(total),0) as total, COUNT(*) as cnt,
    SUM(total * (payment_method='cash'))    as cash_total,
    SUM(total * (payment_method='mpesa'))   as mpesa_total,
    SUM(total * (payment_method='ecocash')) as eco_total
    FROM sales WHERE tenant_id = ? AND sale_date BETWEEN ? AND ?");
$sumStmt->execute([$tenantId, $dateFrom, $dateTo]);
$summary = $sumStmt->fetch();

$products = get_products($tenantId);

layout_open(t('sales.title'), $user, 'sales', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1><?= t('sales.title') ?></h1>
    <p class="page-subtitle">Record sales and view transaction history</p>
  </div>
  <div class="page-actions">
    <button class="btn btn-ghost" onclick="openBarcodeScanner(function(r){ if(r.product){ /* auto-fill */ } })" title="Scan barcode to find product">
      <i class="ti ti-scan"></i> Scan
    </button>
    <button class="btn btn-ghost" onclick="window.location='/khetla/sales/import.php'" title="Import sales from CSV">
      <i class="ti ti-upload"></i> Import CSV
    </button>
    <button class="btn btn-accent" data-open-modal="sale-modal">
      <i class="ti ti-plus"></i> <?= t('sales.new') ?>
    </button>
    <a href="/khetla/reports/export.php?type=sales&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>" class="btn btn-ghost">
      <i class="ti ti-download"></i> Export CSV
    </a>
  </div>
</div>

<!-- Period Stats -->
<div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.5rem;">
  <div class="kpi-card kpi-accent">
    <div class="kpi-label">Period Revenue</div>
    <div class="kpi-value text-accent" style="font-size:1.4rem;"><?= lsl($summary['total']) ?></div>
    <div class="kpi-change flat"><?= $summary['cnt'] ?> transactions</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Cash</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--success);"><?= lsl($summary['cash_total']) ?></div>
    <div class="kpi-change flat" style="font-size:.72rem;">💵 Cash payments</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">M-Pesa</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--info);"><?= lsl($summary['mpesa_total']) ?></div>
    <div class="kpi-change flat" style="font-size:.72rem;">📱 M-Pesa payments</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">EcoCash</div>
    <div class="kpi-value" style="font-size:1.3rem;color:var(--warning);"><?= lsl($summary['eco_total']) ?></div>
    <div class="kpi-change flat" style="font-size:.72rem;">📲 EcoCash payments</div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-2">
  <div class="card-body" style="padding:.85rem 1.25rem;">
    <form method="GET" style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end;">
      <div class="form-group" style="margin:0;flex:1;min-width:140px;">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= e($dateFrom) ?>">
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:140px;">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= e($dateTo) ?>">
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:140px;">
        <label class="form-label">Payment Method</label>
        <select name="method" class="form-control">
          <option value="">All methods</option>
          <option value="cash"    <?= $method==='cash'    ?'selected':'' ?>>Cash</option>
          <option value="mpesa"   <?= $method==='mpesa'   ?'selected':'' ?>>M-Pesa</option>
          <option value="ecocash" <?= $method==='ecocash' ?'selected':'' ?>>EcoCash</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary" style="flex-shrink:0;">🔍 Filter</button>
      <a href="/khetla/sales/index.php" class="btn btn-ghost" style="flex-shrink:0;">✕ Clear</a>
    </form>
  </div>
</div>

<!-- Sales Table -->
<div class="card">
  <div class="card-header">
    <span class="card-title">🧾 <?= t('sales.history') ?></span>
    <div class="search-wrap" style="width:220px;">
      <span class="search-icon">🔍</span>
      <input type="text" id="table-search" class="form-control" placeholder="<?= t('lbl.search') ?>" style="padding-left:2.3rem;height:36px;">
    </div>
  </div>
  <div class="table-wrap">
    <?php if (empty($sales)): ?>
    <div class="empty-state">
      <div class="empty-icon">🛒</div>
      <div class="empty-title">No sales in this period</div>
      <div class="empty-desc">Try changing the date range or record a new sale.</div>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>#ID</th>
          <th>Date & Time</th>
          <th>Items</th>
          <th>Cashier</th>
          <th>Payment</th>
          <th>Source</th>
          <th class="text-right">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sales as $s):
          $pm = $s['payment_method'];
          $pmColors = ['cash'=>'muted','mpesa'=>'info','ecocash'=>'success','credit'=>'warning'];
          $pmIcons  = ['cash'=>'💵','mpesa'=>'📱','ecocash'=>'📲','credit'=>'💳'];
        ?>
        <tr data-searchable>
          <td class="text-mono text-muted" style="font-size:.8rem;">#<?= $s['id'] ?></td>
          <td class="text-mono" style="font-size:.82rem;">
            <?= date('d M Y', strtotime($s['sale_date'])) ?><br>
            <span class="text-muted" style="font-size:.72rem;"><?= date('H:i', strtotime($s['created_at'])) ?></span>
          </td>
          <td style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= e($s['items']) ?>">
            <?= e(mb_strimwidth($s['items'] ?? '—', 0, 50, '…')) ?>
            <span class="text-muted" style="font-size:.72rem;">(<?= $s['item_count'] ?> item<?= $s['item_count'] != 1 ? 's' : '' ?>)</span>
          </td>
          <td style="font-size:.85rem;"><?= e($s['cashier'] ?? 'Unknown') ?></td>
          <td><span class="badge badge-<?= $pmColors[$pm] ?? 'muted' ?>"><?= $pmIcons[$pm] ?? '' ?> <?= ucfirst($pm) ?></span></td>
          <td>
            <?php $srcMap = ['web'=>'🖥 Web','sms'=>'📩 SMS','ussd'=>'📟 USSD']; ?>
            <span class="text-muted" style="font-size:.78rem;"><?= $srcMap[$s['source']] ?? '🖥 Web' ?></span>
          </td>
          <td class="text-right text-mono fw-600" style="color:var(--accent);"><?= lsl($s['total']) ?></td>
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
    <a href="?page=<?= $page-1 ?>&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>&method=<?= urlencode($method) ?>" class="page-btn">
      <i class="ti ti-chevron-left"></i>
    </a>
    <?php else: ?>
    <button class="page-btn" disabled><i class="ti ti-chevron-left"></i></button>
    <?php endif; ?>
    <?php
    $start = max(1, $page - 2); $end = min($totalPages, $page + 2);
    if ($start > 1) echo '<span class="page-info">…</span>';
    for ($i = $start; $i <= $end; $i++):
    ?>
    <a href="?page=<?= $i ?>&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>&method=<?= urlencode($method) ?>"
       class="page-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; if ($end < $totalPages) echo '<span class="page-info">…</span>'; ?>
    <?php if ($page < $totalPages): ?>
    <a href="?page=<?= $page+1 ?>&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>&method=<?= urlencode($method) ?>" class="page-btn">
      <i class="ti ti-chevron-right"></i>
    </a>
    <?php else: ?>
    <button class="page-btn" disabled><i class="ti ti-chevron-right"></i></button>
    <?php endif; ?>
    <span class="page-info"><?= number_format($totalSales) ?> sales · <?= $perPage ?>/page</span>
  </div>
  <?php endif; ?>
</div>

<!-- ── New Sale Modal ── -->
<div class="modal-overlay" id="sale-modal">
  <div class="modal" style="max-width:640px;">
    <div class="modal-header">
      <span class="modal-title">➕ <?= t('sales.new') ?></span>
      <button class="modal-close" data-close-modal="sale-modal">✕</button>
    </div>
    <form id="sale-form" action="/khetla/sales/record.php" method="POST">
      <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <div class="modal-body">
        <!-- Item rows -->
        <div style="display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:.5rem;margin-bottom:.5rem;">
          <div class="form-label">Product</div>
          <div class="form-label">Qty</div>
          <div class="form-label">Unit Price (LSL)</div>
          <div></div>
        </div>
        <div id="sale-items-container">
          <div class="sale-item-row form-row mb-1" data-row="1" style="grid-template-columns:2fr 1fr 1fr auto;gap:.5rem;">
            <div class="form-group" style="margin:0;">
              <select name="items[1][product_id]" class="form-control product-select" required>
                <option value="">— Select product —</option>
                <?php foreach ($products as $p): ?>
                <option value="<?= $p['id'] ?>" data-price="<?= $p['selling_price'] ?>">
                  <?= e($p['name']) ?> (<?= e($p['sku']) ?>)
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" style="margin:0;">
              <input type="number" name="items[1][qty]" min="1" value="1" class="form-control qty-input" required>
            </div>
            <div class="form-group" style="margin:0;">
              <div class="input-group">
                <span class="input-addon">LSL</span>
                <input type="number" name="items[1][price]" step="0.01" min="0" class="form-control price-input" required>
              </div>
            </div>
            <div class="form-group" style="margin:0;display:flex;align-items:center;">
              <button type="button" onclick="removeSaleRow(this)" class="btn btn-danger btn-sm btn-icon">✕</button>
            </div>
          </div>
        </div>
        <button type="button" onclick="addSaleRow()" class="btn btn-ghost btn-sm mt-1">➕ <?= t('sales.add_item') ?></button>

        <hr style="border-color:var(--border);margin:1.25rem 0;">

        <div class="form-row">
          <div class="form-group">
            <label class="form-label"><?= t('sales.method') ?></label>
            <select name="payment_method" class="form-control" required>
              <option value="cash">💵 <?= t('sales.cash') ?></option>
              <option value="mpesa">📱 <?= t('sales.mpesa') ?></option>
              <option value="ecocash">📲 <?= t('sales.ecocash') ?></option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Sale Date</label>
            <input type="date" name="sale_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Note (optional)</label>
          <input type="text" name="note" class="form-control" placeholder="e.g. Bulk purchase, customer name…">
        </div>

        <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem 1rem;margin-top:.5rem;display:flex;justify-content:space-between;align-items:center;">
          <span style="font-size:.88rem;color:var(--text-muted);">Order Total</span>
          <span id="sale-total-display" style="font-family:var(--font-mono);font-size:1.35rem;font-weight:700;color:var(--accent);">LSL 0.00</span>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-close-modal="sale-modal">Cancel</button>
        <button type="submit" class="btn btn-accent">✔ <?= t('sales.record') ?></button>
      </div>
    </form>
  </div>
</div>

<script>
window.KHETLA_PRODUCTS = <?= json_encode(array_map(fn($p) => ['id'=>$p['id'],'name'=>$p['name'],'sku'=>$p['sku'],'selling_price'=>$p['selling_price']], $products)) ?>;
</script>

<?php layout_close(['barcode.js']); ?>
