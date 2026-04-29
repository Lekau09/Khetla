<?php
/**
 * Khetla — View Purchase Order
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/sms.php';

$user     = auth_required(['owner','admin','supplier']);
$tenantId = current_tenant();

$poId = (int)($_GET['id'] ?? 0);
$po   = db()->prepare("SELECT po.*, s.name as supplier_name, s.email as supplier_email, s.phone as supplier_phone,
                               u.name as created_by_name
                        FROM purchase_orders po
                        JOIN suppliers s ON s.id = po.supplier_id
                        LEFT JOIN users u ON u.id = po.created_by
                        WHERE po.id = ? AND po.tenant_id = ?");
$po->execute([$poId, $tenantId]);
$order = $po->fetch();
if (!$order) { flash('danger','Order not found.'); header('Location: /khetla/orders/index.php'); exit; }

// Handle send action
if (isset($_GET['action']) && $_GET['action'] === 'send' && $order['status'] === 'draft') {
    db()->prepare("UPDATE purchase_orders SET status='sent' WHERE id=? AND tenant_id=?")->execute([$poId,$tenantId]);
    // Get PO items summary
    $itemsStmt = db()->prepare("SELECT p.name, poi.qty_ordered, poi.unit_cost FROM po_items poi JOIN products p ON p.id = poi.product_id WHERE poi.po_id = ?");
    $itemsStmt->execute([$poId]);
    $poItemsSummary = $itemsStmt->fetchAll();
    $itemsText = implode(', ', array_map(fn($i) => "{$i['name']} x{$i['qty_ordered']}", $poItemsSummary));
    $poTotal   = array_sum(array_map(fn($i) => $i['qty_ordered'] * $i['unit_cost'], $poItemsSummary));
    // Real SMS to supplier
    if ($order['supplier_phone']) {
        $tenantName = db()->prepare("SELECT name FROM tenants WHERE id = ?")->execute([$tenantId]) ?
            db()->query("SELECT name FROM tenants WHERE id = $tenantId")->fetchColumn() : 'Khetla Customer';
        $tenantStmt = db()->prepare("SELECT name FROM tenants WHERE id = ?");
        $tenantStmt->execute([$tenantId]);
        $tenantName = $tenantStmt->fetchColumn() ?: 'Khetla Customer';
        sms_po_notification($tenantId, $order['supplier_phone'], $poId, $tenantName, $itemsText, $poTotal);
    }
    db()->prepare("INSERT INTO alerts (tenant_id,user_id,type,title,message) VALUES (?,?,'info',?,?)")
       ->execute([$tenantId,$user['id'],"PO #$poId Sent to {$order['supplier_name']}","Order is now awaiting supplier confirmation."]);
    flash('success',"Purchase Order #$poId sent to {$order['supplier_name']}.");
    header("Location: /khetla/orders/view.php?id=$poId"); exit;
}

// PO Items
$items = db()->prepare("SELECT poi.*, p.name as product_name, p.sku, p.unit
    FROM po_items poi JOIN products p ON p.id = poi.product_id WHERE poi.po_id = ?");
$items->execute([$poId]);
$lineItems = $items->fetchAll();
$totalValue = array_sum(array_map(fn($i) => $i['qty_ordered'] * $i['unit_cost'], $lineItems));

$statusColors = ['draft'=>'muted','sent'=>'info','confirmed'=>'accent','dispatched'=>'warning','delivered'=>'success','cancelled'=>'danger'];
$statusIcons  = ['draft'=>'📝','sent'=>'📤','confirmed'=>'✅','dispatched'=>'🚚','delivered'=>'📦','cancelled'=>'❌'];

layout_open("PO #$poId — {$order['supplier_name']}", $user, 'orders', get_unread_alerts($tenantId));
?>

<!-- Print Header (hidden on screen, visible when printing) -->
<div class="print-only" style="margin-bottom:20px;border-bottom:2px solid #000;padding-bottom:12px;">
  <div style="display:flex;justify-content:space-between;align-items:center;">
    <div>
      <div style="font-size:22px;font-weight:800;color:#000;">KHETLA</div>
      <div style="font-size:11px;color:#666;">Supply Chain Platform · Lesotho</div>
    </div>
    <div style="text-align:right;">
      <div style="font-size:16px;font-weight:700;">PURCHASE ORDER #<?= $poId ?></div>
      <div style="font-size:11px;color:#666;">Printed: <?= date('d M Y H:i') ?></div>
    </div>
  </div>
</div>

<div class="page-header">
  <div>
    <h1>Purchase Order <span style="color:var(--accent);">#<?= $poId ?></span></h1>
    <p class="page-subtitle">
      <span class="badge badge-<?= $statusColors[$order['status']] ?>">
        <?= $statusIcons[$order['status']] ?> <?= ucfirst($order['status']) ?>
      </span>
      &nbsp;·&nbsp; Created <?= ago($order['created_at']) ?> by <?= e($order['created_by_name']) ?>
    </p>
  </div>
  <div class="page-actions">
    <?php if ($order['status'] === 'draft'): ?>
    <a href="?id=<?= $poId ?>&action=send" class="btn btn-primary" data-confirm-send>
      <i class="ti ti-send"></i> Send to Supplier
    </a>
    <?php endif; ?>
    <button class="btn btn-ghost" onclick="window.print()">
      <i class="ti ti-printer"></i> Print / PDF
    </button>
    <a href="/khetla/orders/index.php" class="btn btn-ghost"><i class="ti ti-arrow-left"></i> Back</a>
  </div>
</div>

<!-- Order Header Info -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.5rem;">
  <div class="card">
    <div class="card-header"><span class="card-title">🏭 Supplier</span></div>
    <div class="card-body">
      <div style="font-size:1.05rem;font-weight:700;margin-bottom:.5rem;"><?= e($order['supplier_name']) ?></div>
      <?php if ($order['supplier_email']): ?>
      <div style="font-size:.85rem;color:var(--text-muted);">📧 <?= e($order['supplier_email']) ?></div>
      <?php endif; ?>
      <?php if ($order['supplier_phone']): ?>
      <div style="font-size:.85rem;color:var(--text-muted);">📞 <?= e($order['supplier_phone']) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><span class="card-title">📅 Dates & Notes</span></div>
    <div class="card-body">
      <div class="stat-row">
        <div class="stat-item"><div class="stat-label">Order Date</div><div class="stat-val" style="font-size:.95rem;"><?= date_label($order['created_at']) ?></div></div>
        <div class="stat-item"><div class="stat-label">Expected</div><div class="stat-val" style="font-size:.95rem;"><?= $order['expected_date'] ? date_label($order['expected_date']) : '—' ?></div></div>
      </div>
      <?php if ($order['note']): ?>
      <div style="font-size:.82rem;color:var(--text-muted);margin-top:.75rem;padding:.65rem;background:var(--surface-3);border-radius:var(--radius-sm);">
        <em><?= e($order['note']) ?></em>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Order Items -->
<div class="card mb-2">
  <div class="card-header">
    <span class="card-title">📦 Order Items</span>
    <span style="font-family:var(--font-mono);font-size:.88rem;color:var(--accent);"><?= lsl($totalValue) ?> total</span>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>SKU</th><th>Product</th><th class="text-right">Qty Ordered</th>
          <th class="text-right">Qty Received</th><th class="text-right">Unit Cost</th><th class="text-right">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($lineItems as $li): ?>
        <tr>
          <td class="text-mono text-muted" style="font-size:.8rem;"><?= e($li['sku']) ?></td>
          <td style="font-weight:500;"><?= e($li['product_name']) ?> <span class="text-muted" style="font-size:.75rem;">(<?= e($li['unit']) ?>)</span></td>
          <td class="text-right text-mono fw-600"><?= $li['qty_ordered'] ?></td>
          <td class="text-right text-mono" style="color:<?= $li['qty_received']>0?'var(--success)':'var(--text-muted)' ?>;">
            <?= $li['qty_received'] ?>
          </td>
          <td class="text-right text-mono"><?= lsl($li['unit_cost'] ?? 0) ?></td>
          <td class="text-right text-mono fw-600" style="color:var(--accent);"><?= lsl($li['qty_ordered'] * $li['unit_cost']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="5" class="text-right fw-600" style="padding:.85rem 1rem;font-size:.88rem;color:var(--text-muted);">TOTAL</td>
          <td class="text-right text-mono fw-600" style="padding:.85rem 1rem;font-size:1rem;color:var(--accent);"><?= lsl($totalValue) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- Status progression -->
<div class="card">
  <div class="card-header"><span class="card-title">📍 Order Status Timeline</span></div>
  <div class="card-body">
    <?php
    $allStatuses = ['draft','sent','confirmed','dispatched','delivered'];
    $currentIdx  = array_search($order['status'], $allStatuses);
    ?>
    <div style="display:flex;align-items:center;gap:0;flex-wrap:nowrap;overflow-x:auto;padding:.5rem 0;">
      <?php foreach ($allStatuses as $idx => $s):
        $done    = $currentIdx !== false && $idx <= $currentIdx;
        $current = $currentIdx !== false && $idx === $currentIdx;
      ?>
      <div style="display:flex;align-items:center;flex-shrink:0;">
        <div style="text-align:center;min-width:90px;">
          <div style="width:36px;height:36px;border-radius:50%;margin:0 auto .5rem;display:flex;align-items:center;justify-content:center;
               background:<?= $done ? ($current ? 'var(--accent)' : 'var(--success)') : 'var(--surface-3)' ?>;
               border:2px solid <?= $done ? ($current ? 'var(--accent)' : 'var(--success)') : 'var(--border)' ?>;
               font-size:.85rem;">
            <?= $done ? ($current ? '●' : '✓') : '○' ?>
          </div>
          <div style="font-size:.72rem;font-weight:<?= $current?'700':'400' ?>;color:<?= $current?'var(--accent)':($done?'var(--success)':'var(--text-muted)') ?>;">
            <?= ucfirst($s) ?>
          </div>
        </div>
        <?php if ($idx < count($allStatuses)-1): ?>
        <div style="width:60px;height:2px;background:<?= ($currentIdx !== false && $idx < $currentIdx)?'var(--success)':'var(--border)' ?>;flex-shrink:0;"></div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php layout_close(); ?>
