<?php
/**
 * Khetla — Stock Adjustment
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$productId = (int)($_GET['id'] ?? 0);
$product   = get_product($productId, $tenantId);
if (!$product) { flash('danger','Product not found.'); header('Location: /khetla/inventory/index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $type      = $_POST['type']      ?? '';
    $qtyRaw    = (int)($_POST['qty_change'] ?? 0);
    $note      = trim($_POST['note'] ?? '');
    $ref       = trim($_POST['reference'] ?? '');

    $validTypes = ['goods_received','adjustment_damage','adjustment_theft','adjustment_return','adjustment_other'];
    if (!in_array($type, $validTypes) || $qtyRaw <= 0) {
        flash('danger','Invalid adjustment type or quantity.');
        header('Location: /khetla/inventory/adjust.php?id=' . $productId); exit;
    }

    // Negative for damage/theft
    $qtyChange = in_array($type, ['adjustment_damage','adjustment_theft']) ? -$qtyRaw : $qtyRaw;

    $newStock = $product['current_stock'] + $qtyChange;
    if ($newStock < 0) {
        flash('danger', "Cannot reduce stock below 0. Current stock: {$product['current_stock']}.");
        header('Location: /khetla/inventory/adjust.php?id=' . $productId); exit;
    }

    record_stock_movement($tenantId, $productId, $user['id'], $type, $qtyChange, $ref, $note);

    $typeName = str_replace(['adjustment_','_'], ['','  '], $type);
    flash('success', "Stock adjustment recorded. {$product['name']} new stock: $newStock.");
    header('Location: /khetla/inventory/index.php'); exit;
}

layout_open("Adjust Stock: {$product['name']}", $user, 'inventory', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1>🔧 Stock Adjustment</h1>
    <p class="page-subtitle"><?= e($product['name']) ?> — SKU: <?= e($product['sku']) ?></p>
  </div>
  <a href="/khetla/inventory/index.php" class="btn btn-ghost">← Back</a>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;align-items:start;">

  <!-- Form -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">📝 Record Adjustment</span>
    </div>
    <div class="card-body">
      <form id="adjust-form" method="POST">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

        <!-- Current Stock Display -->
        <div style="background:var(--surface-3);border-radius:var(--radius);padding:1rem 1.25rem;margin-bottom:1.5rem;display:flex;justify-content:space-between;align-items:center;">
          <div>
            <div style="font-size:.75rem;color:var(--text-muted);margin-bottom:.25rem;">Current Stock</div>
            <div style="font-family:var(--font-mono);font-size:2rem;font-weight:700;"><?= $product['current_stock'] ?></div>
          </div>
          <div style="text-align:right;">
            <div style="font-size:.75rem;color:var(--text-muted);margin-bottom:.25rem;"><?= e($product['unit']) ?></div>
            <div class="badge <?= $product['current_stock'] <= $product['reorder_threshold'] ? 'badge-danger' : 'badge-success' ?>">
              Reorder at <?= $product['reorder_threshold'] ?>
            </div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Adjustment Type *</label>
          <select name="type" id="adj-type" class="form-control" required onchange="updateAdjUIText()">
            <option value="">— Select type —</option>
            <option value="goods_received">📥 Goods Received (+ increase stock)</option>
            <option value="adjustment_return">↩ Customer Return (+ increase stock)</option>
            <option value="adjustment_damage">💔 Damage / Spoilage (− reduce stock)</option>
            <option value="adjustment_theft">🚨 Theft / Shrinkage (− reduce stock)</option>
            <option value="adjustment_other">🔧 Other Adjustment</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" id="qty-label">Quantity *</label>
          <input type="number" name="qty_change" id="adj-qty" min="1" class="form-control" placeholder="e.g. 20" required>
          <div class="form-hint" id="adj-hint">Enter the quantity being adjusted.</div>
        </div>

        <div class="form-group">
          <label class="form-label">Reference / Invoice No.</label>
          <input type="text" name="reference" class="form-control" placeholder="e.g. INV-2024-123 or DO-456">
        </div>

        <div class="form-group">
          <label class="form-label">Note</label>
          <input type="text" name="note" class="form-control" placeholder="Reason for adjustment…">
        </div>

        <!-- Preview -->
        <div id="adj-preview" style="background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius-sm);padding:.85rem 1rem;display:none;margin-bottom:1rem;">
          <div style="font-size:.8rem;color:var(--text-muted);margin-bottom:.5rem;">Preview</div>
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <span><?= $product['current_stock'] ?> → <strong id="preview-new">?</strong></span>
            <span id="preview-change" style="font-family:var(--font-mono);font-weight:700;font-size:1.1rem;"></span>
          </div>
        </div>

        <button type="submit" class="btn btn-accent" style="width:100%;justify-content:center;">
          💾 Record Adjustment
        </button>
      </form>
    </div>
  </div>

  <!-- Recent adjustments for this product -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">📜 Recent Movements</span>
    </div>
    <div class="table-wrap">
      <?php
      $mStmt = db()->prepare("SELECT sm.*, u.name as uname FROM stock_movements sm LEFT JOIN users u ON u.id=sm.user_id
          WHERE sm.product_id=? AND sm.tenant_id=? ORDER BY sm.created_at DESC LIMIT 10");
      $mStmt->execute([$productId, $tenantId]);
      $moves = $mStmt->fetchAll();
      ?>
      <?php if (empty($moves)): ?>
      <div class="empty-state" style="padding:2rem;">
        <div class="empty-icon" style="font-size:2rem;">📜</div>
        <div class="empty-title">No movements yet</div>
      </div>
      <?php else: ?>
      <table class="data-table">
        <thead><tr><th>Date</th><th>Type</th><th>Change</th><th>Stock</th><th>Ref</th></tr></thead>
        <tbody>
          <?php foreach ($moves as $m):
            $up = $m['qty_change'] > 0;
          ?>
          <tr>
            <td class="text-mono" style="font-size:.76rem;"><?= date('d M, H:i', strtotime($m['created_at'])) ?></td>
            <td style="font-size:.78rem;"><?= str_replace(['adjustment_','_'],['','  '], $m['type']) ?></td>
            <td class="text-mono fw-600" style="color:<?= $up?'var(--success)':'var(--danger)' ?>;">
              <?= $up?'+':'' ?><?= $m['qty_change'] ?>
            </td>
            <td class="text-mono" style="font-size:.85rem;"><?= $m['stock_after'] ?></td>
            <td class="text-muted" style="font-size:.72rem;"><?= e($m['reference']??'—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
const currentStock = <?= $product['current_stock'] ?>;
function updateAdjUIText() {
  const type = document.getElementById('adj-type').value;
  const isNeg = ['adjustment_damage','adjustment_theft'].includes(type);
  const label = document.getElementById('qty-label');
  const hint  = document.getElementById('adj-hint');
  label.textContent = isNeg ? 'Quantity to REMOVE *' : 'Quantity to ADD *';
  hint.textContent  = isNeg
    ? 'This will decrease your stock count.'
    : 'This will increase your stock count.';
  updatePreview();
}
document.getElementById('adj-qty').addEventListener('input', updatePreview);
document.getElementById('adj-type').addEventListener('change', updatePreview);
function updatePreview() {
  const type = document.getElementById('adj-type').value;
  const qty  = parseInt(document.getElementById('adj-qty').value) || 0;
  if (!type || !qty) { document.getElementById('adj-preview').style.display='none'; return; }
  const isNeg = ['adjustment_damage','adjustment_theft'].includes(type);
  const change = isNeg ? -qty : qty;
  const newStock = currentStock + change;
  document.getElementById('adj-preview').style.display = '';
  document.getElementById('preview-new').textContent     = newStock;
  document.getElementById('preview-change').textContent  = (change > 0 ? '+' : '') + change;
  document.getElementById('preview-change').style.color  = change > 0 ? 'var(--success)' : 'var(--danger)';
}
</script>

<?php layout_close(); ?>
