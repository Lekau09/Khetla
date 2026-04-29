<?php
/**
 * Khetla — Create Purchase Order
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$preselectProduct  = (int)($_GET['product']  ?? 0);
$preselectQty      = (int)($_GET['qty']      ?? 0);
$preselectSupplier = (int)($_GET['supplier'] ?? 0);

$products  = get_products($tenantId);
$suppliers = get_suppliers($tenantId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $supplierId   = (int)($_POST['supplier_id']   ?? 0);
    $expectedDate = $_POST['expected_date']        ?? null;
    $note         = trim($_POST['note']            ?? '');
    $items        = $_POST['po_items']             ?? [];

    if (!$supplierId) { flash('danger','Please select a supplier.'); header('Location: /khetla/orders/create.php'); exit; }

    $validItems = [];
    foreach ($items as $item) {
        $pid = (int)($item['product_id'] ?? 0);
        $qty = (int)($item['qty']        ?? 0);
        $cost= (float)($item['unit_cost'] ?? 0);
        if ($pid && $qty > 0) $validItems[] = ['pid'=>$pid,'qty'=>$qty,'cost'=>$cost];
    }
    if (empty($validItems)) { flash('danger','Add at least one item.'); header('Location: /khetla/orders/create.php'); exit; }

    $db = db();
    $db->prepare("INSERT INTO purchase_orders (tenant_id,supplier_id,created_by,status,expected_date,note) VALUES (?,?,?,'draft',?,?)")
       ->execute([$tenantId,$supplierId,$user['id'],$expectedDate ?: null,$note]);
    $poId = $db->lastInsertId();

    $iStmt = $db->prepare("INSERT INTO po_items (po_id,product_id,qty_ordered,unit_cost) VALUES (?,?,?,?)");
    foreach ($validItems as $vi) $iStmt->execute([$poId,$vi['pid'],$vi['qty'],$vi['cost']]);

    // Alert notification
    $db->prepare("INSERT INTO alerts (tenant_id,user_id,type,title,message) VALUES (?,?,'info',?,?)")
       ->execute([$tenantId,$user['id'],"Draft PO #$poId Created","Purchase order #$poId with ".count($validItems)." item(s) is ready to send."]);

    flash('success', "Purchase Order #$poId created successfully.");
    header("Location: /khetla/orders/view.php?id=$poId"); exit;
}

layout_open(t('po.new'), $user, 'orders', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1>➕ <?= t('po.new') ?></h1>
    <p class="page-subtitle">Create a purchase order to send to a supplier</p>
  </div>
  <a href="/khetla/orders/index.php" class="btn btn-ghost">← Back to Orders</a>
</div>

<form method="POST" style="display:grid;grid-template-columns:1fr 340px;gap:1.25rem;align-items:start;">
  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

  <!-- Items card -->
  <div>
    <div class="card mb-2">
      <div class="card-header">
        <span class="card-title">📦 Order Items</span>
        <button type="button" onclick="addPORow()" class="btn btn-ghost btn-sm">➕ Add Item</button>
      </div>
      <div class="card-body">
        <!-- Header -->
        <div style="display:grid;grid-template-columns:3fr 1fr 1.5fr auto;gap:.5rem;margin-bottom:.5rem;">
          <div class="form-label">Product</div>
          <div class="form-label">Qty</div>
          <div class="form-label">Unit Cost (LSL)</div>
          <div></div>
        </div>
        <!-- Rows -->
        <div id="po-items-container"></div>
        <!-- Total -->
        <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.75rem 1rem;margin-top:1rem;display:flex;justify-content:space-between;align-items:center;">
          <span style="color:var(--text-muted);font-size:.88rem;">Estimated Total</span>
          <span id="po-total" style="font-family:var(--font-mono);font-size:1.25rem;font-weight:700;color:var(--accent);">LSL 0.00</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Supplier & Settings -->
  <div class="card">
    <div class="card-header"><span class="card-title">🏭 Order Details</span></div>
    <div class="card-body">
      <div class="form-group">
        <label class="form-label">Supplier *</label>
        <select name="supplier_id" id="po-supplier" class="form-control" required onchange="updateSupplierInfo()">
          <option value="">— Select supplier —</option>
          <?php foreach ($suppliers as $s): ?>
          <option value="<?= $s['id'] ?>"
                  data-lead="<?= $s['avg_lead_time_days'] ?>"
                  data-fill="<?= $s['fill_rate'] ?>"
                  data-phone="<?= e($s['phone']) ?>"
                  <?= $preselectSupplier == $s['id'] ? 'selected' : '' ?>>
            <?= e($s['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Supplier info panel -->
      <div id="supplier-info" style="display:none;background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;margin-bottom:1rem;">
        <div class="stat-row">
          <div class="stat-item"><div class="stat-label">Avg Lead Time</div><div class="stat-val" id="si-lead">—</div></div>
          <div class="stat-item"><div class="stat-label">Fill Rate</div><div class="stat-val" id="si-fill">—</div></div>
        </div>
        <div style="font-size:.75rem;color:var(--text-muted);margin-top:.5rem;" id="si-phone"></div>
      </div>

      <div class="form-group">
        <label class="form-label">Expected Delivery Date</label>
        <input type="date" name="expected_date" class="form-control" min="<?= date('Y-m-d') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Note to Supplier</label>
        <textarea name="note" class="form-control" rows="3" placeholder="Any special instructions…"></textarea>
      </div>
      <button type="submit" class="btn btn-accent" style="width:100%;justify-content:center;">
        💾 Create Purchase Order
      </button>
    </div>
  </div>

</form>

<script>
const PO_PRODUCTS = <?= json_encode(array_map(fn($p) => ['id'=>$p['id'],'name'=>$p['name'],'sku'=>$p['sku'],'unit_cost'=>$p['unit_cost'],'unit'=>$p['unit']], $products)) ?>;
let poRowCount = 0;

function addPORow(pid = '', qty = '', cost = '') {
  poRowCount++;
  const container = document.getElementById('po-items-container');
  const opts = PO_PRODUCTS.map(p =>
    `<option value="${p.id}" data-cost="${p.unit_cost}" ${p.id==pid?'selected':''}>${p.name} (${p.sku})</option>`
  ).join('');
  const row = document.createElement('div');
  row.style.cssText = 'display:grid;grid-template-columns:3fr 1fr 1.5fr auto;gap:.5rem;margin-bottom:.5rem;';
  row.dataset.poRow = poRowCount;
  row.innerHTML = `
    <select name="po_items[${poRowCount}][product_id]" class="form-control po-product-sel" onchange="fillCost(this)" required>
      <option value="">— Product —</option>${opts}
    </select>
    <input type="number" name="po_items[${poRowCount}][qty]" min="1" value="${qty||1}" class="form-control po-qty" oninput="updateTotal()" required>
    <div class="input-group">
      <span class="input-addon">LSL</span>
      <input type="number" name="po_items[${poRowCount}][unit_cost]" step="0.01" min="0" value="${cost}" class="form-control po-cost" oninput="updateTotal()" required>
    </div>
    <button type="button" onclick="this.closest('[data-po-row]').remove();updateTotal();" class="btn btn-danger btn-sm btn-icon">✕</button>
  `;
  container.appendChild(row);
  if (pid) updateTotal();
}

function fillCost(sel) {
  const opt = sel.selectedOptions[0];
  const cost = opt?.dataset.cost || '';
  sel.closest('[data-po-row]').querySelector('.po-cost').value = cost;
  updateTotal();
}

function updateTotal() {
  let total = 0;
  document.querySelectorAll('[data-po-row]').forEach(row => {
    const qty  = parseFloat(row.querySelector('.po-qty')?.value)  || 0;
    const cost = parseFloat(row.querySelector('.po-cost')?.value) || 0;
    total += qty * cost;
  });
  document.getElementById('po-total').textContent = `LSL ${total.toFixed(2)}`;
}

function updateSupplierInfo() {
  const sel = document.getElementById('po-supplier');
  const opt = sel.selectedOptions[0];
  const panel = document.getElementById('supplier-info');
  if (!opt || !opt.value) { panel.style.display='none'; return; }
  panel.style.display = '';
  document.getElementById('si-lead').textContent  = `${opt.dataset.lead} days`;
  document.getElementById('si-fill').textContent  = `${opt.dataset.fill}%`;
  document.getElementById('si-phone').textContent = opt.dataset.phone ? `📞 ${opt.dataset.phone}` : '';
}

// Pre-fill from forecast suggestion
document.addEventListener('DOMContentLoaded', () => {
  const pid = <?= $preselectProduct ?>;
  const qty = <?= $preselectQty ?>;
  if (pid && qty) {
    const p = PO_PRODUCTS.find(x => x.id == pid);
    addPORow(pid, qty, p?.unit_cost || '');
  } else {
    addPORow();
  }
  updateSupplierInfo();
});
</script>

<?php layout_close(); ?>
