<?php
/**
 * Khetla — Add / Edit Product
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$productId = isset($_GET['id']) ? (int)$_GET['id'] : null;
$product   = null;
if ($productId) {
    $product = get_product($productId, $tenantId);
    if (!$product) { flash('danger','Product not found.'); header('Location: /khetla/inventory/index.php'); exit; }
}

$categories = get_categories();
$suppliers  = get_suppliers($tenantId);
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $data = [
        'sku'               => strtoupper(trim($_POST['sku'] ?? '')),
        'name'              => trim($_POST['name'] ?? ''),
        'category_id'       => (int)($_POST['category_id'] ?? 0) ?: null,
        'supplier_id'       => (int)($_POST['supplier_id'] ?? 0) ?: null,
        'unit'              => trim($_POST['unit'] ?? 'unit'),
        'unit_cost'         => (float)($_POST['unit_cost'] ?? 0),
        'selling_price'     => (float)($_POST['selling_price'] ?? 0),
        'reorder_threshold' => (int)($_POST['reorder_threshold'] ?? 10),
        'barcode'           => trim($_POST['barcode'] ?? '') ?: null,
    ];

    if (!$data['sku'])  $errors[] = 'SKU is required.';
    if (!$data['name']) $errors[] = 'Product name is required.';
    if ($data['unit_cost'] < 0)     $errors[] = 'Unit cost cannot be negative.';
    if ($data['selling_price'] < 0) $errors[] = 'Selling price cannot be negative.';

    if (empty($errors)) {
        $db = db();
        if ($productId) {
            $db->prepare("UPDATE products SET sku=?,name=?,category_id=?,supplier_id=?,unit=?,unit_cost=?,selling_price=?,reorder_threshold=?,barcode=?
                          WHERE id=? AND tenant_id=?")
               ->execute(array_merge(array_values($data), [$productId, $tenantId]));
            flash('success', "Product '{$data['name']}' updated.");
        } else {
            $initStock = (int)($_POST['initial_stock'] ?? 0);
            $db->prepare("INSERT INTO products (tenant_id,sku,name,category_id,supplier_id,unit,unit_cost,selling_price,reorder_threshold,barcode,current_stock)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?)")
               ->execute([$tenantId, $data['sku'],$data['name'],$data['category_id'],$data['supplier_id'],
                          $data['unit'],$data['unit_cost'],$data['selling_price'],$data['reorder_threshold'],$data['barcode'],$initStock]);
            $newId = $db->lastInsertId();
            if ($initStock > 0) {
                record_stock_movement($tenantId,$newId,$user['id'],'goods_received',$initStock,'INITIAL');
            }
            flash('success', "Product '{$data['name']}' created.");
        }
        header('Location: /khetla/inventory/index.php'); exit;
    }
}

$title = $productId ? "Edit: {$product['name']}" : t('inv.add_product');
layout_open($title, $user, 'inventory', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1><?= e($title) ?></h1>
    <p class="page-subtitle"><?= $productId ? 'Edit product details and pricing' : 'Add a new product to your catalogue' ?></p>
  </div>
  <a href="/khetla/inventory/index.php" class="btn btn-ghost">← Back to Inventory</a>
</div>

<?php foreach ($errors as $err): ?>
<div class="alert-banner danger animate-slide">
  <span class="alert-icon">❌</span>
  <div class="alert-text"><?= e($err) ?></div>
  <button class="alert-close">✕</button>
</div>
<?php endforeach; ?>

<div class="card" style="max-width:760px;">
  <div class="card-header">
    <span class="card-title"><?= $productId ? '✏️ Edit Product' : '➕ New Product' ?></span>
  </div>
  <div class="card-body">
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

      <div class="form-row">
        <div class="form-group">
          <label class="form-label"><?= t('inv.sku') ?> *</label>
          <input type="text" name="sku" class="form-control" placeholder="e.g. GRN-001"
                 value="<?= e($_POST['sku'] ?? $product['sku'] ?? '') ?>" required>
          <div class="form-hint">Unique product code for SMS command (e.g. SALE GRN-001 2 55)</div>
        </div>
        <div class="form-group">
          <label class="form-label">Unit</label>
          <select name="unit" class="form-control">
            <?php foreach (['unit','bag','bottle','box','litre','kg','pack','jar','piece'] as $u): ?>
            <option value="<?= $u ?>" <?= ($product['unit'] ?? 'unit') === $u ? 'selected' : '' ?>><?= ucfirst($u) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label"><?= t('inv.name') ?> *</label>
        <input type="text" name="name" class="form-control" placeholder="e.g. Maize Meal 5kg"
               value="<?= e($_POST['name'] ?? $product['name'] ?? '') ?>" required>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label"><?= t('inv.category') ?></label>
          <select name="category_id" class="form-control">
            <option value="">— None —</option>
            <?php foreach ($categories as $c): ?>
            <option value="<?= $c['id'] ?>" <?= ($product['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label"><?= t('inv.supplier') ?></label>
          <select name="supplier_id" class="form-control">
            <option value="">— None —</option>
            <?php foreach ($suppliers as $s): ?>
            <option value="<?= $s['id'] ?>" <?= ($product['supplier_id'] ?? '') == $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label"><?= t('inv.cost') ?> (LSL)</label>
          <div class="input-group">
            <span class="input-addon">LSL</span>
            <input type="number" name="unit_cost" step="0.01" min="0" class="form-control"
                   value="<?= e($_POST['unit_cost'] ?? $product['unit_cost'] ?? '0') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label"><?= t('inv.price') ?> (LSL)</label>
          <div class="input-group">
            <span class="input-addon">LSL</span>
            <input type="number" name="selling_price" step="0.01" min="0" class="form-control"
                   value="<?= e($_POST['selling_price'] ?? $product['selling_price'] ?? '0') ?>">
          </div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label"><?= t('inv.reorder') ?> (units)</label>
          <input type="number" name="reorder_threshold" min="0" class="form-control"
                 value="<?= e($_POST['reorder_threshold'] ?? $product['reorder_threshold'] ?? '10') ?>">
          <div class="form-hint">Alert when stock drops to this level</div>
        </div>
        <div class="form-group">
          <label class="form-label">Barcode (optional)</label>
          <div class="input-group">
            <input type="text" name="barcode" id="barcode-field" class="form-control"
                   placeholder="EAN-13, Code128, or QR"
                   value="<?= e($_POST['barcode'] ?? $product['barcode'] ?? '') ?>"
                   style="border-radius:var(--radius-sm) 0 0 var(--radius-sm);">
            <button type="button" onclick="scanProductBarcode()"
                    class="btn btn-ghost"
                    style="border-radius:0 var(--radius-sm) var(--radius-sm) 0;border:1px solid var(--border);border-left:none;padding:0 12px;"
                    title="Scan barcode with camera">
              <i class="ti ti-camera" style="font-size:16px;"></i>
            </button>
          </div>
          <div class="form-hint">Scan with camera or type manually</div>
        </div>
      </div>

      <?php if (!$productId): ?>
      <div class="form-group">
        <label class="form-label">Initial Stock Count</label>
        <input type="number" name="initial_stock" min="0" value="0" class="form-control">
        <div class="form-hint">Opening stock to record as 'goods received' movement</div>
      </div>
      <?php else: ?>
      <div class="alert-banner info" style="font-size:.85rem;">
        <span class="alert-icon">ℹ️</span>
        <div class="alert-text">Current stock: <strong><?= $product['current_stock'] ?> <?= e($product['unit']) ?></strong>.
          To adjust stock, use the <a href="/khetla/inventory/adjust.php?id=<?= $productId ?>" style="color:var(--accent);">Stock Adjustment</a> tool.</div>
      </div>
      <?php endif; ?>

      <div class="modal-footer" style="padding:1.25rem 0 0;border-top:1px solid var(--border);margin-top:1.5rem;display:flex;justify-content:flex-end;gap:.75rem;">
        <a href="/khetla/inventory/index.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-accent">💾 <?= t('btn.save') ?></button>
      </div>
    </form>
  </div>
</div>

<?php layout_close(['barcode.js']); ?>
<script>
function scanProductBarcode() {
  openBarcodeScanner(code => {
    document.getElementById('barcode-field').value = code;
  });
}
</script>
