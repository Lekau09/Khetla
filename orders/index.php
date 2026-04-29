<?php
/**
 * Khetla — Purchase Orders List
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT po.*, s.name as supplier_name, u.name as created_by_name,
               COUNT(poi.id) as item_count,
               SUM(poi.qty_ordered * poi.unit_cost) as po_value
        FROM purchase_orders po
        JOIN suppliers s ON s.id = po.supplier_id
        LEFT JOIN users u ON u.id = po.created_by
        LEFT JOIN po_items poi ON poi.po_id = po.id
        WHERE po.tenant_id = ?";
$params = [$tenantId];
if ($statusFilter) { $sql .= " AND po.status = ?"; $params[] = $statusFilter; }
$sql .= " GROUP BY po.id ORDER BY po.created_at DESC";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$statusColors = [
    'draft'     => 'muted',
    'sent'      => 'info',
    'confirmed' => 'accent',
    'dispatched'=> 'warning',
    'delivered' => 'success',
    'cancelled' => 'danger',
];
$statusIcons = [
    'draft' => '📝', 'sent' => '📤', 'confirmed' => '✅',
    'dispatched' => '🚚', 'delivered' => '📦', 'cancelled' => '❌',
];

$alertCount = get_unread_alerts($tenantId);
layout_open(t('po.title'), $user, 'orders', $alertCount);
?>

<div class="page-header">
  <div>
    <h1><?= t('po.title') ?></h1>
    <p class="page-subtitle">Track purchase orders from creation to delivery</p>
  </div>
  <div class="page-actions">
    <a href="/khetla/orders/create.php" class="btn btn-accent">➕ <?= t('po.new') ?></a>
  </div>
</div>

<!-- Status filter pills -->
<div style="display:flex;gap:.5rem;margin-bottom:1.25rem;flex-wrap:wrap;">
  <?php
  $statuses = ['','draft','sent','confirmed','dispatched','delivered','cancelled'];
  $labels   = ['All','Draft','Sent','Confirmed','Dispatched','Delivered','Cancelled'];
  foreach ($statuses as $i => $s): ?>
  <a href="?status=<?= $s ?>" class="btn btn-sm <?= $statusFilter===$s ? 'btn-primary' : 'btn-ghost' ?>">
    <?= $labels[$i] ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="table-wrap">
    <?php if (empty($orders)): ?>
    <div class="empty-state">
      <div class="empty-icon">📋</div>
      <div class="empty-title">No purchase orders yet</div>
      <div class="empty-desc">Create your first order or let the Forecast page suggest one for you.</div>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>#PO</th>
          <th>Supplier</th>
          <th>Items</th>
          <th class="text-right">Est. Value</th>
          <th>Expected</th>
          <th>Status</th>
          <th>Created</th>
          <th><?= t('lbl.actions') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $po): ?>
        <tr>
          <td class="text-mono fw-600" style="color:var(--accent);">#<?= $po['id'] ?></td>
          <td style="font-weight:600;font-size:.88rem;"><?= e($po['supplier_name']) ?></td>
          <td class="text-muted" style="font-size:.82rem;"><?= $po['item_count'] ?> item<?= $po['item_count']!=1?'s':'' ?></td>
          <td class="text-right text-mono"><?= lsl($po['po_value'] ?? 0) ?></td>
          <td class="text-mono" style="font-size:.8rem;">
            <?= $po['expected_date'] ? date_label($po['expected_date']) : '—' ?>
          </td>
          <td>
            <span class="badge badge-<?= $statusColors[$po['status']] ?? 'muted' ?>">
              <?= $statusIcons[$po['status']] ?? '' ?> <?= ucfirst($po['status']) ?>
            </span>
          </td>
          <td class="text-muted" style="font-size:.78rem;"><?= ago($po['created_at']) ?></td>
          <td>
            <div class="d-flex gap-1">
              <a href="/khetla/orders/view.php?id=<?= $po['id'] ?>" class="btn btn-ghost btn-sm">👁 View</a>
              <?php if ($po['status'] === 'draft'): ?>
              <a href="/khetla/orders/view.php?id=<?= $po['id'] ?>&action=send"
                 class="btn btn-primary btn-sm" data-confirm-send>📤 Send</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<?php layout_close(); ?>
