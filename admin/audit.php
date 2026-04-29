<?php
/**
 * Khetla — Audit Log
 * Shows all stock movements, sales, and PO status changes.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner', 'admin']);
$tenantId = current_tenant();

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset  = ($page - 1) * $perPage;

$filterType = $_GET['type'] ?? '';
$filterUser = (int)($_GET['user'] ?? 0);
$dateFrom   = $_GET['from'] ?? date('Y-m-01');
$dateTo     = $_GET['to']   ?? date('Y-m-d');

// Build query
$conditions = ["sm.tenant_id = ?", "DATE(sm.created_at) BETWEEN ? AND ?"];
$params     = [$tenantId, $dateFrom, $dateTo];

if ($filterType) { $conditions[] = "sm.type = ?"; $params[] = $filterType; }
if ($filterUser) { $conditions[] = "sm.user_id = ?"; $params[] = $filterUser; }

$where = implode(' AND ', $conditions);

$countStmt = db()->prepare("SELECT COUNT(*) FROM stock_movements sm WHERE $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));

$stmt = db()->prepare("
    SELECT sm.*, p.name AS product_name, p.sku, u.name AS user_name, u.role AS user_role
    FROM stock_movements sm
    LEFT JOIN products p ON p.id = sm.product_id
    LEFT JOIN users    u ON u.id = sm.user_id
    WHERE $where
    ORDER BY sm.created_at DESC
    LIMIT ? OFFSET ?
");
$params[] = $perPage;
$params[] = $offset;
$stmt->execute($params);
$movements = $stmt->fetchAll();

// Users list for filter
$users = db()->prepare("SELECT id, name, role FROM users WHERE tenant_id = ? ORDER BY name");
$users->execute([$tenantId]);
$userList = $users->fetchAll();

// Summary counts for this period
$summaryStmt = db()->prepare("
    SELECT type, COUNT(*) AS cnt, SUM(ABS(qty_change)) AS total_qty
    FROM stock_movements sm
    WHERE sm.tenant_id = ? AND DATE(sm.created_at) BETWEEN ? AND ?
    GROUP BY type
");
$summaryStmt->execute([$tenantId, $dateFrom, $dateTo]);
$summary = $summaryStmt->fetchAll();

$alertCount = get_unread_alerts($tenantId);
layout_open('Audit Log', $user, 'admin', $alertCount);
?>

<div class="page-header">
  <div>
    <h1><i class="ti ti-clipboard-data"></i> Audit Log</h1>
    <p class="page-subtitle">Full record of stock movements, sales, and adjustments</p>
  </div>
  <div class="page-actions">
    <a href="/khetla/reports/export.php?type=audit&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>" class="btn btn-ghost">
      <i class="ti ti-download"></i> Export CSV
    </a>
  </div>
</div>

<!-- Summary Strip -->
<div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));margin-bottom:20px;">
  <?php
  $typeConfig = [
    'sale'               => ['Sale',       'danger',  'ti-shopping-cart'],
    'goods_received'     => ['Received',   'success', 'ti-package-import'],
    'adjustment_damage'  => ['Damage',     'danger',  'ti-alert-triangle'],
    'adjustment_theft'   => ['Theft',      'danger',  'ti-lock'],
    'adjustment_return'  => ['Return',     'info',    'ti-package-export'],
    'adjustment_other'   => ['Adjustment', 'muted',   'ti-adjustments'],
  ];
  foreach ($summary as $s):
    [$label, $color, $icon] = $typeConfig[$s['type']] ?? [$s['type'], 'muted', 'ti-activity'];
  ?>
  <div class="kpi-card kpi-<?= $color ?>">
    <div class="kpi-header">
      <div class="kpi-icon <?= $color ?>"><i class="ti <?= $icon ?>"></i></div>
    </div>
    <div class="kpi-label"><?= $label ?></div>
    <div class="kpi-value" style="font-size:1.6rem;"><?= $s['cnt'] ?></div>
    <div class="kpi-change flat" style="font-size:.8rem;"><?= $s['total_qty'] ?> units</div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="card mb-2">
  <div class="card-body" style="padding:.85rem 1.25rem;">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
      <div class="form-group" style="margin:0;flex:1;min-width:130px;">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= e($dateFrom) ?>">
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:130px;">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= e($dateTo) ?>">
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:140px;">
        <label class="form-label">Movement Type</label>
        <select name="type" class="form-control">
          <option value="">All types</option>
          <?php foreach (array_keys($typeConfig) as $t): ?>
          <option value="<?= $t ?>" <?= $filterType===$t?'selected':'' ?>><?= $typeConfig[$t][0] ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:140px;">
        <label class="form-label">Staff Member</label>
        <select name="user" class="form-control">
          <option value="">All staff</option>
          <?php foreach ($userList as $u): ?>
          <option value="<?= $u['id'] ?>" <?= $filterUser===$u['id']?'selected':'' ?>><?= e($u['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary" style="flex-shrink:0;"><i class="ti ti-filter"></i> Filter</button>
      <a href="/khetla/admin/audit.php" class="btn btn-ghost" style="flex-shrink:0;"><i class="ti ti-x"></i> Clear</a>
    </form>
  </div>
</div>

<!-- Log Table -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Movement Log</span>
    <span class="text-muted" style="font-size:12px;">
      <?= number_format($total) ?> records
      <?php if ($totalPages > 1): ?>
        — page <?= $page ?> of <?= $totalPages ?>
      <?php endif; ?>
    </span>
  </div>
  <div class="table-wrap">
    <?php if (empty($movements)): ?>
    <div class="empty-state">
      <div class="empty-icon"><i class="ti ti-clipboard-data" style="font-size:24px;"></i></div>
      <div class="empty-title">No events in this period</div>
      <div class="empty-desc">Adjust the date range or filters to see activity.</div>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>Date & Time</th>
          <th>Product</th>
          <th>Type</th>
          <th class="text-right">Qty Change</th>
          <th class="text-right">Stock After</th>
          <th>Reference</th>
          <th>Note</th>
          <th>Staff</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($movements as $m):
          [$typeLabel, $typeColor, $typeIcon] = $typeConfig[$m['type']] ?? [$m['type'], 'muted', 'ti-activity'];
        ?>
        <tr>
          <td class="text-mono" style="font-size:.78rem;color:var(--text-muted);">
            <?= date('d M Y', strtotime($m['created_at'])) ?><br>
            <span style="color:var(--text-muted);font-size:.7rem;"><?= date('H:i:s', strtotime($m['created_at'])) ?></span>
          </td>
          <td>
            <div style="font-weight:600;font-size:.88rem;"><?= e($m['product_name'] ?? '—') ?></div>
            <div style="font-size:.72rem;color:var(--text-muted);font-family:var(--font-mono);"><?= e($m['sku'] ?? '') ?></div>
          </td>
          <td>
            <span class="badge badge-<?= $typeColor ?>">
              <i class="ti <?= $typeIcon ?>"></i> <?= $typeLabel ?>
            </span>
          </td>
          <td class="text-right text-mono fw-600" style="color:<?= $m['qty_change'] > 0 ? 'var(--success)' : 'var(--danger)' ?>;">
            <?= $m['qty_change'] > 0 ? '+' : '' ?><?= $m['qty_change'] ?>
          </td>
          <td class="text-right text-mono"><?= $m['stock_after'] ?></td>
          <td class="text-muted" style="font-size:.78rem;font-family:var(--font-mono);"><?= e($m['reference'] ?? '—') ?></td>
          <td style="font-size:.78rem;color:var(--text-muted);max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($m['note'] ?? '') ?>">
            <?= e($m['note'] ?? '—') ?>
          </td>
          <td>
            <div style="font-size:.82rem;"><?= e($m['user_name'] ?? 'System') ?></div>
            <?php if ($m['user_role']): ?>
            <div style="font-size:.7rem;color:var(--text-muted);"><?= e($m['user_role']) ?></div>
            <?php endif; ?>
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
    <a href="?page=<?= $page-1 ?>&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>&type=<?= urlencode($filterType) ?>&user=<?= $filterUser ?>" class="page-btn">
      <i class="ti ti-chevron-left"></i>
    </a>
    <?php else: ?>
    <button class="page-btn" disabled><i class="ti ti-chevron-left"></i></button>
    <?php endif; ?>

    <?php
    $start = max(1, $page - 2);
    $end   = min($totalPages, $page + 2);
    if ($start > 1) echo '<span class="page-info">…</span>';
    for ($i = $start; $i <= $end; $i++):
    ?>
    <a href="?page=<?= $i ?>&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>&type=<?= urlencode($filterType) ?>&user=<?= $filterUser ?>"
       class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($end < $totalPages) echo '<span class="page-info">…</span>'; ?>

    <?php if ($page < $totalPages): ?>
    <a href="?page=<?= $page+1 ?>&from=<?= urlencode($dateFrom) ?>&to=<?= urlencode($dateTo) ?>&type=<?= urlencode($filterType) ?>&user=<?= $filterUser ?>" class="page-btn">
      <i class="ti ti-chevron-right"></i>
    </a>
    <?php else: ?>
    <button class="page-btn" disabled><i class="ti ti-chevron-right"></i></button>
    <?php endif; ?>
    <span class="page-info"><?= number_format($total) ?> records</span>
  </div>
  <?php endif; ?>
</div>

<?php layout_close(); ?>
