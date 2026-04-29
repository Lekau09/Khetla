<?php
/**
 * Khetla — Bulk Sales Import via CSV
 * Step 1: Upload & preview | Step 2: Confirm & commit
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner', 'admin']);
$tenantId = current_tenant();

$errors   = [];
$preview  = [];
$products = get_products($tenantId);
$productMap = [];
foreach ($products as $p) {
    $productMap[strtolower(trim($p['sku']))]  = $p;
    $productMap[strtolower(trim($p['name']))] = $p;
}

$step = 1;
$csvData = null;

// ── STEP 2: Commit ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['commit'])) {
    csrf_check();
    $rows = json_decode($_POST['csv_rows'] ?? '[]', true);
    if (empty($rows)) { flash('danger', 'No data to import.'); header('Location: /khetla/sales/import.php'); exit; }

    $db = db();
    $imported = 0;
    $skipped  = 0;
    try {
        $db->beginTransaction();
        foreach ($rows as $row) {
            $productId = (int)$row['product_id'];
            $qty       = (int)$row['qty'];
            $price     = (float)$row['price'];
            $saleDate  = $row['sale_date'];
            $method    = $row['payment_method'];

            if (!$productId || $qty <= 0 || $price < 0) { $skipped++; continue; }
            $total = $qty * $price;
            $db->prepare("INSERT INTO sales (tenant_id, user_id, payment_method, total, source, sale_date) VALUES (?,?,?,?,'csv',?)")
               ->execute([$tenantId, $user['id'], $method, $total, $saleDate]);
            $saleId = $db->lastInsertId();
            $db->prepare("INSERT INTO sale_items (sale_id, product_id, qty, unit_price) VALUES (?,?,?,?)")
               ->execute([$saleId, $productId, $qty, $price]);
            record_stock_movement($tenantId, $productId, $user['id'], 'sale', -$qty, "CSV-IMPORT#$saleId");
            $imported++;
        }
        $db->commit();
        flash('success', "$imported sale(s) imported successfully" . ($skipped > 0 ? " ($skipped rows skipped)" : '.'));
    } catch (Exception $e) {
        $db->rollBack();
        flash('danger', 'Import failed: ' . $e->getMessage());
    }
    header('Location: /khetla/sales/index.php'); exit;
}

// ── STEP 1: Parse uploaded CSV ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    csrf_check();
    $file = $_FILES['csv_file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Upload failed. Please try again.';
    } elseif (!in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), ['csv', 'txt'])) {
        $errors[] = 'Only .csv files are accepted.';
    } else {
        $handle = fopen($file['tmp_name'], 'r');
        $header = fgetcsv($handle); // Skip header row
        $header = array_map('strtolower', array_map('trim', $header ?? []));

        $rowNum = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (count($row) < 3) continue;
            // Expected columns: date, product (name or SKU), qty, price, payment_method
            // Try to be flexible with column order
            $mapped = [];
            if ($header) {
                foreach ($header as $idx => $col) {
                    $mapped[$col] = $row[$idx] ?? '';
                }
            } else {
                // No header: assume date, product, qty, price, [method]
                $mapped = [
                    'date'    => $row[0] ?? '',
                    'product' => $row[1] ?? '',
                    'qty'     => $row[2] ?? '',
                    'price'   => $row[3] ?? '',
                    'method'  => $row[4] ?? 'cash',
                ];
            }

            $rawDate    = trim($mapped['date'] ?? $mapped['sale_date'] ?? date('Y-m-d'));
            $rawProduct = trim($mapped['product'] ?? $mapped['product_name'] ?? $mapped['sku'] ?? '');
            $rawQty     = trim($mapped['qty'] ?? $mapped['quantity'] ?? '1');
            $rawPrice   = trim($mapped['price'] ?? $mapped['unit_price'] ?? $mapped['selling_price'] ?? '0');
            $rawMethod  = strtolower(trim($mapped['method'] ?? $mapped['payment_method'] ?? 'cash'));

            // Validate date
            $parsedDate = date('Y-m-d', strtotime($rawDate));
            if (!$parsedDate || $parsedDate === '1970-01-01') $parsedDate = date('Y-m-d');

            // Validate method
            $validMethods = ['cash', 'mpesa', 'ecocash', 'credit'];
            if (!in_array($rawMethod, $validMethods)) $rawMethod = 'cash';

            // Lookup product
            $productKey = strtolower($rawProduct);
            $product    = $productMap[$productKey] ?? null;

            $qty   = max(1, (int)$rawQty);
            $price = max(0, (float)$rawPrice);
            if ($price == 0 && $product) $price = (float)$product['selling_price'];

            $preview[] = [
                'row'            => $rowNum,
                'sale_date'      => $parsedDate,
                'product_name'   => $rawProduct,
                'product_id'     => $product ? $product['id'] : null,
                'product_found'  => (bool)$product,
                'qty'            => $qty,
                'price'          => $price,
                'total'          => $qty * $price,
                'payment_method' => $rawMethod,
            ];
        }
        fclose($handle);

        if (empty($preview)) {
            $errors[] = 'No valid rows found in the CSV. Check the format.';
        } else {
            $step = 2;
        }
    }
}

layout_open('Import Sales CSV', $user, 'sales', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1><i class="ti ti-upload"></i> Import Sales from CSV</h1>
    <p class="page-subtitle">Upload historical sales data to populate Khetla records</p>
  </div>
  <div class="page-actions">
    <a href="/khetla/sales/index.php" class="btn btn-ghost"><i class="ti ti-arrow-left"></i> Back to Sales</a>
  </div>
</div>

<?php foreach ($errors as $e): ?>
<div class="alert-banner danger mb-2">
  <i class="ti ti-alert-circle"></i>
  <div class="alert-text"><?= e($e) ?></div>
  <button class="alert-close"><i class="ti ti-x"></i></button>
</div>
<?php endforeach; ?>

<?php if ($step === 1): ?>
<!-- ── Step 1: Upload ── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start;">
  <div class="card">
    <div class="card-header"><span class="card-title">Upload CSV File</span></div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="form-group">
          <label class="form-label">Select CSV file</label>
          <input type="file" name="csv_file" class="form-control" accept=".csv,.txt" required>
          <div class="form-hint">Max 5MB. Encoding: UTF-8 recommended.</div>
        </div>
        <button type="submit" class="btn btn-primary w-full">
          <i class="ti ti-upload"></i> Upload & Preview
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">Expected CSV Format</span></div>
    <div class="card-body">
      <p style="font-size:13px;color:var(--text-tertiary);margin-bottom:12px;">
        The first row should be a header row. Supported column names:
      </p>
      <table class="data-table" style="font-size:12px;">
        <thead><tr><th>Column</th><th>Example</th><th>Required?</th></tr></thead>
        <tbody>
          <tr><td class="text-mono">date / sale_date</td><td>2024-01-15</td><td><span class="badge badge-warning">Yes</span></td></tr>
          <tr><td class="text-mono">product / sku</td><td>MAIZE-001 or Maize Meal</td><td><span class="badge badge-warning">Yes</span></td></tr>
          <tr><td class="text-mono">qty / quantity</td><td>5</td><td><span class="badge badge-warning">Yes</span></td></tr>
          <tr><td class="text-mono">price / unit_price</td><td>45.00</td><td><span class="badge badge-muted">Optional</span></td></tr>
          <tr><td class="text-mono">method / payment_method</td><td>cash / mpesa / ecocash</td><td><span class="badge badge-muted">Optional</span></td></tr>
        </tbody>
      </table>
      <div class="info-box mt-2" style="font-size:12.5px;">
        <i class="ti ti-info-circle"></i>
        <div>If <strong>price</strong> is omitted, the product's default selling price is used.<br>
        Products are matched by SKU or name (case-insensitive).</div>
      </div>

      <div style="margin-top:14px;">
        <a href="data:text/csv;charset=utf-8,date%2Cproduct%2Cqty%2Cprice%2Cmethod%0A2024-01-15%2CMAIZE-001%2C5%2C45.00%2Ccash%0A2024-01-15%2CSugar%2C10%2C28.50%2Cmpesa"
           download="khetla_sales_template.csv" class="btn btn-ghost btn-sm">
          <i class="ti ti-download"></i> Download template
        </a>
      </div>
    </div>
  </div>
</div>

<?php elseif ($step === 2): ?>
<!-- ── Step 2: Preview & Confirm ── -->
<?php
  $validRows   = array_filter($preview, fn($r) => $r['product_found']);
  $invalidRows = array_filter($preview, fn($r) => !$r['product_found']);
  $totalValue  = array_sum(array_column($validRows, 'total'));
?>
<div class="alert-banner <?= empty($invalidRows) ? 'success' : 'warning' ?> mb-2">
  <i class="ti ti-<?= empty($invalidRows) ? 'circle-check' : 'alert-triangle' ?>"></i>
  <div class="alert-text">
    <strong><?= count($validRows) ?> row(s) ready to import</strong>
    <?php if (!empty($invalidRows)): ?>
      — <strong><?= count($invalidRows) ?> row(s)</strong> skipped (product not found).
    <?php endif; ?>
    Total value: <strong><?= lsl($totalValue) ?></strong>
  </div>
</div>

<div class="card mb-2">
  <div class="card-header">
    <span class="card-title">Import Preview</span>
    <span class="text-muted" style="font-size:12px;"><?= count($preview) ?> rows parsed</span>
  </div>
  <div class="table-wrap" style="max-height:400px;overflow-y:auto;">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th><th>Date</th><th>Product</th><th>Qty</th>
          <th class="text-right">Unit Price</th><th class="text-right">Total</th>
          <th>Method</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($preview as $r): ?>
        <tr style="<?= !$r['product_found'] ? 'opacity:.5;' : '' ?>">
          <td class="text-muted text-mono" style="font-size:.78rem;"><?= $r['row'] ?></td>
          <td class="text-mono" style="font-size:.82rem;"><?= e($r['sale_date']) ?></td>
          <td style="font-size:.88rem;">
            <?= e($r['product_name']) ?>
            <?php if ($r['product_found']): ?>
              <span class="badge badge-success" style="font-size:.7rem;">matched</span>
            <?php else: ?>
              <span class="badge badge-danger" style="font-size:.7rem;">not found</span>
            <?php endif; ?>
          </td>
          <td class="text-mono"><?= $r['qty'] ?></td>
          <td class="text-right text-mono"><?= lsl($r['price']) ?></td>
          <td class="text-right text-mono fw-600"><?= lsl($r['total']) ?></td>
          <td><span class="badge badge-muted"><?= e($r['payment_method']) ?></span></td>
          <td>
            <?php if ($r['product_found']): ?>
              <i class="ti ti-check" style="color:var(--success);"></i>
            <?php else: ?>
              <i class="ti ti-x" style="color:var(--danger);"></i>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!empty($validRows)): ?>
<div style="display:flex;gap:12px;justify-content:flex-end;">
  <a href="/khetla/sales/import.php" class="btn btn-ghost">
    <i class="ti ti-arrow-left"></i> Upload Different File
  </a>
  <form method="POST" id="import-commit-form">
    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="commit" value="1">
    <input type="hidden" name="csv_rows" value="<?= e(json_encode(array_values($validRows))) ?>">
    <button type="submit" class="btn btn-accent" onclick="this.disabled=true;this.innerHTML='<i class=\'ti ti-loader-2\'></i> Importing…';this.form.submit();">
      <i class="ti ti-database-import"></i> Import <?= count($validRows) ?> Sale(s)
    </button>
  </form>
</div>
<?php else: ?>
<div class="alert-banner danger">
  <i class="ti ti-alert-circle"></i>
  <div class="alert-text">No valid rows to import. Check that product names/SKUs match your inventory.</div>
</div>
<a href="/khetla/sales/import.php" class="btn btn-ghost mt-2">Try Again</a>
<?php endif; ?>

<?php endif; ?>

<?php layout_close(); ?>
