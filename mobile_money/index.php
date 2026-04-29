<?php
/**
 * Khetla — Mobile Money Reconciliation
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

// Handle reconcile action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reconcile_id'])) {
    csrf_check();
    $txnId  = (int)$_POST['reconcile_id'];
    $saleId = (int)($_POST['sale_id'] ?? 0) ?: null;
    db()->prepare("UPDATE mobile_money_txns SET reconciled=1, sale_id=? WHERE id=? AND tenant_id=?")
       ->execute([$saleId, $txnId, $tenantId]);
    flash('success','Transaction reconciled.');
    header('Location: /khetla/mobile_money/index.php'); exit;
}

// Handle simulate M-Pesa push
if (isset($_GET['simulate'])) {
    $amount   = round(rand(50,500) * 1.5, 2);
    $ref      = 'MPX' . date('Ymd') . rand(100,999);
    $customer = 'Customer ' . chr(rand(65,90)) . rand(1,9);
    db()->prepare("INSERT INTO mobile_money_txns (tenant_id,provider,txn_ref,amount,direction,counterparty,reconciled,txn_at)
                   VALUES (?,'mpesa',?,?,'in',?,0,NOW())")
       ->execute([$tenantId, $ref, $amount, $customer]);
    flash('success', "Simulated M-Pesa receipt: $ref — LSL $amount from $customer.");
    header('Location: /khetla/mobile_money/index.php'); exit;
}

// Fetch transactions
$filterProvider = $_GET['provider'] ?? '';
$filterRecon    = $_GET['recon']    ?? '';
$sql = "SELECT mmt.*, s.total as sale_total, s.sale_date
        FROM mobile_money_txns mmt
        LEFT JOIN sales s ON s.id = mmt.sale_id
        WHERE mmt.tenant_id = ?";
$params = [$tenantId];
if ($filterProvider) { $sql .= " AND mmt.provider = ?"; $params[] = $filterProvider; }
if ($filterRecon !== '') { $sql .= " AND mmt.reconciled = ?"; $params[] = (int)$filterRecon; }
$sql .= " ORDER BY mmt.txn_at DESC LIMIT 100";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$txns = $stmt->fetchAll();

// Stats
$statsStmt = db()->prepare("SELECT
    COALESCE(SUM(amount * (direction='in')),0)  as total_in,
    COALESCE(SUM(amount * (direction='out')),0) as total_out,
    SUM(reconciled=1) as reconciled_count,
    COUNT(*) as total_count
    FROM mobile_money_txns WHERE tenant_id = ? AND DATE(txn_at) >= DATE_SUB(CURDATE(),INTERVAL 7 DAY)");
$statsStmt->execute([$tenantId]);
$stats = $statsStmt->fetch();

// Unreconciled sales today for matching dropdown
$salesForMatch = db()->prepare("SELECT id, total, sale_date FROM sales WHERE tenant_id=? ORDER BY sale_date DESC LIMIT 30");
$salesForMatch->execute([$tenantId]);
$recentSalesForMatch = $salesForMatch->fetchAll();

$alertCount = get_unread_alerts($tenantId);
layout_open(t('nav.mobile_money'), $user, 'mobile_money', $alertCount);
?>

<div class="page-header">
  <div>
    <h1>💳 <?= t('nav.mobile_money') ?></h1>
    <p class="page-subtitle">Reconcile M-Pesa and EcoCash transactions against recorded sales</p>
  </div>
  <div class="page-actions">
    <a href="?simulate=1" class="btn btn-ghost">📲 Simulate M-Pesa Push</a>
  </div>
</div>

<!-- Stats strip -->
<div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.5rem;">
  <div class="kpi-card kpi-success">
    <div class="kpi-label">Inflows (7d)</div>
    <div class="kpi-value" style="color:var(--success);font-size:1.35rem;"><?= lsl($stats['total_in']) ?></div>
    <div class="kpi-change flat">Receipts</div>
  </div>
  <div class="kpi-card kpi-danger">
    <div class="kpi-label">Outflows (7d)</div>
    <div class="kpi-value" style="color:var(--danger);font-size:1.35rem;"><?= lsl($stats['total_out']) ?></div>
    <div class="kpi-change flat">Payments</div>
  </div>
  <div class="kpi-card kpi-accent">
    <div class="kpi-label">Net (7d)</div>
    <div class="kpi-value" style="font-size:1.35rem;"><?= lsl($stats['total_in'] - $stats['total_out']) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Unreconciled</div>
    <div class="kpi-value" style="color:var(--warning);font-size:1.6rem;"><?= $stats['total_count'] - $stats['reconciled_count'] ?></div>
    <div class="kpi-change flat">transactions need matching</div>
  </div>
</div>

<!-- Filters -->
<div class="card mb-2"><div class="card-body" style="padding:.7rem 1.25rem;">
  <form method="GET" style="display:flex;gap:.75rem;align-items:flex-end;flex-wrap:wrap;">
    <div style="flex:1;min-width:140px;">
      <select name="provider" class="form-control" style="height:36px;">
        <option value="">All providers</option>
        <option value="mpesa"   <?= $filterProvider==='mpesa'   ?'selected':'' ?>>📱 M-Pesa</option>
        <option value="ecocash" <?= $filterProvider==='ecocash' ?'selected':'' ?>>📲 EcoCash</option>
      </select>
    </div>
    <div style="flex:1;min-width:140px;">
      <select name="recon" class="form-control" style="height:36px;">
        <option value="">All</option>
        <option value="0" <?= $filterRecon==='0'?'selected':'' ?>>Unreconciled</option>
        <option value="1" <?= $filterRecon==='1'?'selected':'' ?>>Reconciled</option>
      </select>
    </div>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <a href="/khetla/mobile_money/index.php" class="btn btn-ghost btn-sm">Clear</a>
  </form>
</div></div>

<!-- Transaction Table -->
<div class="card">
  <div class="card-header">
    <span class="card-title">📑 Mobile Money Transactions</span>
    <span class="text-muted" style="font-size:.8rem;">Last 100 entries</span>
  </div>
  <div class="table-wrap">
    <?php if (empty($txns)): ?>
    <div class="empty-state">
      <div class="empty-icon">💳</div>
      <div class="empty-title">No transactions found</div>
      <div class="empty-desc">Use "Simulate M-Pesa Push" to generate demo transactions.</div>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>Date</th><th>Provider</th><th>Ref</th><th>Counterparty</th>
          <th>Direction</th><th class="text-right">Amount</th>
          <th>Reconciled</th><th>Match to Sale</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($txns as $txn): ?>
        <tr>
          <td class="text-mono" style="font-size:.78rem;"><?= $txn['txn_at'] ? datetime_label($txn['txn_at']) : '—' ?></td>
          <td>
            <span class="badge <?= $txn['provider']==='mpesa'?'badge-info':'badge-success' ?>">
              <?= $txn['provider']==='mpesa'?'📱 M-Pesa':'📲 EcoCash' ?>
            </span>
          </td>
          <td class="text-mono" style="font-size:.78rem;color:var(--text-muted);"><?= e($txn['txn_ref']) ?></td>
          <td style="font-size:.85rem;"><?= e($txn['counterparty'] ?? '—') ?></td>
          <td>
            <span class="badge <?= $txn['direction']==='in'?'badge-success':'badge-danger' ?>">
              <?= $txn['direction']==='in'?'↓ In':'↑ Out' ?>
            </span>
          </td>
          <td class="text-right text-mono fw-600" style="color:<?= $txn['direction']==='in'?'var(--success)':'var(--danger)' ?>;">
            <?= $txn['direction']==='in'?'+':'-' ?><?= lsl($txn['amount']) ?>
          </td>
          <td>
            <?php if ($txn['reconciled']): ?>
              <span class="badge badge-success">✅ Matched</span>
              <?php if ($txn['sale_id']): ?>
              <div style="font-size:.7rem;color:var(--text-muted);">Sale #<?= $txn['sale_id'] ?></div>
              <?php endif; ?>
            <?php else: ?>
              <span class="badge badge-warning">⏳ Pending</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!$txn['reconciled'] && $txn['direction'] === 'in'): ?>
            <form method="POST" style="display:flex;gap:.4rem;align-items:center;">
              <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="reconcile_id" value="<?= $txn['id'] ?>">
              <select name="sale_id" class="form-control" style="height:30px;font-size:.75rem;padding:.25rem .5rem;">
                <option value="">— No sale —</option>
                <?php foreach ($recentSalesForMatch as $s): ?>
                <option value="<?= $s['id'] ?>" <?= abs($s['total'] - $txn['amount']) < 1 ? 'style="font-weight:700"' : '' ?>>
                  #<?= $s['id'] ?> · <?= lsl($s['total']) ?> · <?= $s['sale_date'] ?>
                </option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-success btn-sm">✓</button>
            </form>
            <?php else: ?>
            <span class="text-muted" style="font-size:.75rem;">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<?php layout_close(); ?>
