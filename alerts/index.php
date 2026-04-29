<?php
/**
 * Khetla — Alerts Centre
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin','assistant']);
$tenantId = current_tenant();

// Acknowledge all
if (isset($_GET['ack_all'])) {
    db()->prepare("UPDATE alerts SET ack_at = NOW() WHERE tenant_id = ? AND ack_at IS NULL")->execute([$tenantId]);
    flash('success','All alerts acknowledged.');
    header('Location: /khetla/alerts/index.php'); exit;
}

$filterType = $_GET['type'] ?? '';
$filterAck  = $_GET['ack']  ?? '0'; // 0 = unread, 1 = read, '' = all
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 25;
$offset     = ($page - 1) * $perPage;

$where  = "WHERE tenant_id = ?";
$params = [$tenantId];
if ($filterType) { $where .= " AND type = ?"; $params[] = $filterType; }
if ($filterAck === '0') { $where .= " AND ack_at IS NULL"; }
elseif ($filterAck === '1') { $where .= " AND ack_at IS NOT NULL"; }

$totalStmt = db()->prepare("SELECT COUNT(*) FROM alerts $where");
$totalStmt->execute($params);
$total     = (int)$totalStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min($page, $totalPages);

$stmt = db()->prepare("SELECT * FROM alerts $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$alerts = $stmt->fetchAll();

$unread = get_unread_alerts($tenantId);

$typeConfig = [
    'stockout'  => ['🚨', 'danger',  'Stockout Risk'],
    'overstock' => ['📦', 'warning', 'Overstock'],
    'bullwhip'  => ['📊', 'warning', 'Bullwhip Alert'],
    'reorder'   => ['🔁', 'info',    'Reorder Suggestion'],
    'anomaly'   => ['⚡', 'accent',  'Demand Anomaly'],
    'info'      => ['ℹ️', 'muted',   'Info'],
];

layout_open(t('nav.alerts'), $user, 'alerts', $unread);
?>

<div class="page-header">
  <div>
    <h1>🔔 <?= t('nav.alerts') ?></h1>
    <p class="page-subtitle">Supply chain alerts, reorder prompts, and coaching notifications</p>
  </div>
  <div class="page-actions">
    <?php if ($unread > 0): ?>
    <a href="?ack_all=1" class="btn btn-ghost btn-sm">✅ Acknowledge All (<?= $unread ?>)</a>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Bar -->
<div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1.25rem;align-items:center;">
  <a href="?" class="btn btn-sm <?= !$filterType && $filterAck==='0'?'btn-primary':'btn-ghost' ?>">All Unread</a>
  <?php foreach ($typeConfig as $k => [$icon,$color,$label]): ?>
  <a href="?type=<?= $k ?>&ack=<?= $filterAck ?>" class="btn btn-sm <?= $filterType===$k?'btn-primary':'btn-ghost' ?>">
    <?= $icon ?> <?= $label ?>
  </a>
  <?php endforeach; ?>
  <div style="margin-left:auto;display:flex;gap:.4rem;">
    <a href="?type=<?= urlencode($filterType) ?>&ack=0" class="btn btn-sm <?= $filterAck==='0'?'btn-primary':'btn-ghost' ?>">Unread</a>
    <a href="?type=<?= urlencode($filterType) ?>&ack=1" class="btn btn-sm <?= $filterAck==='1'?'btn-primary':'btn-ghost' ?>">Read</a>
    <a href="?type=<?= urlencode($filterType) ?>&ack=" class="btn btn-sm <?= $filterAck===''?'btn-primary':'btn-ghost' ?>">All</a>
  </div>
</div>

<?php if (empty($alerts)): ?>
<div class="card">
  <div class="empty-state">
    <div class="empty-icon">✅</div>
    <div class="empty-title">No alerts here</div>
    <div class="empty-desc">All caught up! The system will notify you of stockouts, reorder suggestions, and bullwhip signals.</div>
  </div>
</div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:.65rem;">
  <?php foreach ($alerts as $al):
    [$icon, $color, $typeName] = $typeConfig[$al['type']] ?? ['ℹ️','muted','Info'];
    $isRead = !empty($al['ack_at']);
  ?>
  <div class="card" data-alert-item style="opacity:<?= $isRead?'.6':'1' ?>;border-left:3px solid var(--<?= $color === 'muted' ? 'border-strong' : $color ?>,var(--border));">
    <div class="card-body" style="padding:1rem 1.25rem;">
      <div style="display:flex;align-items:flex-start;gap:1rem;">
        <!-- Icon -->
        <div style="width:40px;height:40px;border-radius:10px;flex-shrink:0;
             background:var(--<?= $color ?>-dim,var(--card));
             display:flex;align-items:center;justify-content:center;font-size:1.05rem;">
          <?= $icon ?>
        </div>

        <!-- Content -->
        <div style="flex:1;min-width:0;">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.5rem;flex-wrap:wrap;">
            <div>
              <div style="font-weight:700;font-size:.9rem;margin-bottom:.2rem;"><?= e($al['title']) ?></div>
              <span class="badge badge-<?= $color ?>" style="margin-bottom:.5rem;"><?= $typeName ?></span>
            </div>
            <div style="text-align:right;flex-shrink:0;">
              <div class="text-muted" style="font-size:.72rem;"><?= ago($al['created_at']) ?></div>
              <?php if ($isRead): ?>
                <span class="badge badge-muted" style="margin-top:.3rem;">Read</span>
              <?php endif; ?>
            </div>
          </div>
          <p style="font-size:.85rem;color:var(--text-secondary);margin:.25rem 0 .75rem;line-height:1.55;">
            <?= e($al['message']) ?>
          </p>
          <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
            <?php if (!$isRead): ?>
            <button class="btn btn-ghost btn-sm" data-ack-alert="<?= $al['id'] ?>">
              ✓ <?= t('alert.acknowledge') ?>
            </button>
            <?php endif; ?>
            <!-- Context-aware action buttons -->
            <?php if ($al['type'] === 'reorder'): ?>
            <a href="/khetla/orders/create.php" class="btn btn-accent btn-sm">🛒 Create Order</a>
            <?php elseif ($al['type'] === 'stockout'): ?>
            <a href="/khetla/inventory/index.php" class="btn btn-primary btn-sm">📦 View Inventory</a>
            <?php elseif ($al['type'] === 'bullwhip'): ?>
            <a href="/khetla/forecast/index.php" class="btn btn-primary btn-sm">📈 View Forecasts</a>
            <?php elseif ($al['type'] === 'anomaly'): ?>
            <a href="/khetla/sales/index.php" class="btn btn-primary btn-sm">🛒 View Sales</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($totalPages > 1):
  $qBase = http_build_query(array_filter(['type'=>$filterType,'ack'=>$filterAck]));
  $qBase = $qBase ? "&$qBase" : '';
?>
<div class="pagination" style="margin-top:1rem;">
  <a class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>"
     href="?page=<?= $page-1 ?><?= $qBase ?>">‹</a>
  <?php for ($i = max(1,$page-2); $i <= min($totalPages,$page+2); $i++): ?>
  <a class="page-btn <?= $i===$page?'active':'' ?>"
     href="?page=<?= $i ?><?= $qBase ?>"><?= $i ?></a>
  <?php endfor; ?>
  <a class="page-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"
     href="?page=<?= $page+1 ?><?= $qBase ?>">›</a>
  <span class="page-info"><?= $total ?> alerts · page <?= $page ?>/<?= $totalPages ?></span>
</div>
<?php endif; ?>
<?php endif; ?>

<?php layout_close(); ?>
