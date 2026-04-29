<?php
/**
 * Khetla — Demand Forecast & Reorder Suggestions
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/forecasting.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$focusProduct = isset($_GET['product']) ? (int)$_GET['product'] : null;
$horizon      = (int)($_GET['horizon'] ?? 7);
$modelChoice  = $_GET['model'] ?? 'sma';
if (!in_array($horizon, [7,14,30])) $horizon = 7;

$products  = get_products($tenantId);
$suppliers = get_suppliers($tenantId);

// Compute forecasts for all products
$forecasts = [];
foreach ($products as $p) {
    $daily = load_daily_sales($p['id'], $tenantId, 60);
    $sma   = forecast_sma($daily, 14, $horizon);
    $hw    = forecast_holt_winters($daily, 0.3, 0.1, $horizon);

    // Lead time from supplier
    $leadTime = 3.0;
    if ($p['supplier_id']) {
        $ltStmt = db()->prepare("SELECT avg_lead_time_days FROM suppliers WHERE id=?");
        $ltStmt->execute([$p['supplier_id']]);
        $lt = $ltStmt->fetchColumn();
        if ($lt) $leadTime = (float)$lt;
    }

    $rop = calculate_rop($daily, $leadTime);
    $predicted = $modelChoice === 'hw' ? $hw['predicted'] : $sma['predicted'];
    $suggestQty = max(0, ceil($predicted - $p['current_stock'] + $rop['safety_stock']));

    $forecasts[] = [
        'product'    => $p,
        'sma'        => $sma,
        'hw'         => $hw,
        'rop'        => $rop,
        'predicted'  => $predicted,
        'lead_time'  => $leadTime,
        'suggest_qty'=> $suggestQty,
        'needs_order'=> $p['current_stock'] <= $rop['rop'],
        'daily_data' => $daily,
    ];
}

// Detail for focused product
$focusForecast = null;
if ($focusProduct) {
    foreach ($forecasts as $f) {
        if ($f['product']['id'] === $focusProduct) { $focusForecast = $f; break; }
    }
}

$alertCount = get_unread_alerts($tenantId);
layout_open(t('fc.title'), $user, 'forecast', $alertCount);
?>

<div class="page-header">
  <div>
    <h1><?= t('fc.title') ?></h1>
    <p class="page-subtitle">AI-assisted demand predictions and reorder suggestions</p>
  </div>
  <div class="page-actions">
    <form method="GET" style="display:flex;gap:.5rem;align-items:center;">
      <select name="model" class="form-control" style="height:38px;width:180px;">
        <option value="sma" <?= $modelChoice==='sma'?'selected':'' ?>>📊 <?= t('fc.sma') ?></option>
        <option value="hw"  <?= $modelChoice==='hw' ?'selected':'' ?>>📈 <?= t('fc.hw') ?></option>
      </select>
      <select name="horizon" class="form-control" style="height:38px;width:130px;">
        <option value="7"  <?= $horizon===7  ?'selected':'' ?>>7 <?= t('fc.days') ?></option>
        <option value="14" <?= $horizon===14 ?'selected':'' ?>>14 <?= t('fc.days') ?></option>
        <option value="30" <?= $horizon===30 ?'selected':'' ?>>30 <?= t('fc.days') ?></option>
      </select>
      <?php if ($focusProduct): ?>
        <input type="hidden" name="product" value="<?= $focusProduct ?>">
      <?php endif; ?>
      <button type="submit" class="btn btn-primary">Update</button>
    </form>
  </div>
</div>

<!-- Forecasts Summary Table -->
<div class="card mb-2">
  <div class="card-header">
    <span class="card-title">📦 All Products — <?= $horizon ?>-Day Forecast</span>
    <span class="text-muted" style="font-size:.8rem;">Model: <?= $modelChoice === 'hw' ? 'Holt-Winters' : 'Simple Moving Average' ?></span>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Product</th>
          <th class="text-right">In Stock</th>
          <th class="text-right"><?= t('fc.prediction') ?> (<?= $horizon ?>d)</th>
          <th class="text-right"><?= t('fc.rop') ?></th>
          <th class="text-right"><?= t('fc.safety') ?></th>
          <th class="text-right">Suggest Order</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($forecasts as $fc):
          $p = $fc['product'];
        ?>
        <tr style="<?= $fc['needs_order'] ? 'background:rgba(196,75,58,0.04)' : '' ?>">
          <td>
            <div style="font-weight:600;font-size:.88rem;"><?= e($p['name']) ?></div>
            <div class="text-muted" style="font-size:.72rem;"><?= e($p['sku']) ?> · <?= e($p['supplier_name'] ?? 'No supplier') ?></div>
          </td>
          <td class="text-right text-mono fw-600" style="color:<?= $p['current_stock'] <= $p['reorder_threshold'] ? 'var(--danger)' : 'var(--text-primary)' ?>;">
            <?= $p['current_stock'] ?>
          </td>
          <td class="text-right text-mono" style="color:var(--accent);"><?= number_format($fc['predicted'],1) ?></td>
          <td class="text-right text-mono"><?= number_format($fc['rop']['rop'],1) ?></td>
          <td class="text-right text-mono text-muted"><?= number_format($fc['rop']['safety_stock'],1) ?></td>
          <td class="text-right text-mono fw-600" style="color:<?= $fc['suggest_qty'] > 0 ? 'var(--accent)' : 'var(--success)' ?>;">
            <?= $fc['suggest_qty'] > 0 ? $fc['suggest_qty'] : '✓ OK' ?>
          </td>
          <td>
            <?php if ($fc['needs_order']): ?>
              <span class="badge badge-danger">🔴 Reorder Now</span>
            <?php elseif ($fc['suggest_qty'] > 0): ?>
              <span class="badge badge-warning">🟡 Plan Order</span>
            <?php else: ?>
              <span class="badge badge-success">✅ Adequate</span>
            <?php endif; ?>
          </td>
          <td>
            <div class="d-flex gap-1">
              <a href="?product=<?= $p['id'] ?>&horizon=<?= $horizon ?>&model=<?= $modelChoice ?>" class="btn btn-ghost btn-sm">📈 Detail</a>
              <?php if ($fc['suggest_qty'] > 0 && $p['supplier_id']): ?>
              <a href="/khetla/orders/create.php?product=<?= $p['id'] ?>&qty=<?= $fc['suggest_qty'] ?>&supplier=<?= $p['supplier_id'] ?>"
                 class="btn btn-accent btn-sm">🛒 Order</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Detail Panel (if product selected) -->
<?php if ($focusForecast):
  $fp = $focusForecast['product'];
  $daily = $focusForecast['daily_data'];
  $last14 = array_slice($daily, -14);
  $labels = [];
  for ($i = 13; $i >= 0; $i--) $labels[] = date('d M', strtotime("-$i days"));
  $smaLine = [];
  $runAvg = 0;
  foreach ($last14 as $idx => $v) {
      $window = array_slice($last14, max(0,$idx-6), 7);
      $smaLine[] = round(array_sum($window)/count($window), 2);
  }
?>
<div class="card">
  <div class="card-header">
    <span class="card-title">📈 Detail: <?= e($fp['name']) ?></span>
    <a href="?horizon=<?= $horizon ?>&model=<?= $modelChoice ?>" class="btn btn-ghost btn-sm">✕ Close</a>
  </div>
  <div class="card-body">
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:1rem;margin-bottom:1.5rem;">
      <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;text-align:center;">
        <div class="stat-label">Avg Daily Demand</div>
        <div class="text-mono fw-600" style="font-size:1.2rem;"><?= number_format($focusForecast['rop']['avg_daily'],2) ?></div>
        <div class="text-muted" style="font-size:.72rem;">units/day (14-day avg)</div>
      </div>
      <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;text-align:center;">
        <div class="stat-label"><?= $horizon ?>-Day Forecast</div>
        <div class="text-mono fw-600 text-accent" style="font-size:1.2rem;"><?= number_format($focusForecast['predicted'],1) ?></div>
        <div class="text-muted" style="font-size:.72rem;">units expected</div>
      </div>
      <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;text-align:center;">
        <div class="stat-label">Reorder Point</div>
        <div class="text-mono fw-600" style="font-size:1.2rem;color:var(--warning);"><?= number_format($focusForecast['rop']['rop'],1) ?></div>
        <div class="text-muted" style="font-size:.72rem;">incl. <?= $focusForecast['lead_time'] ?>-day lead time</div>
      </div>
      <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;text-align:center;">
        <div class="stat-label">Suggested Order</div>
        <div class="text-mono fw-600 text-accent" style="font-size:1.2rem;"><?= $focusForecast['suggest_qty'] ?: '—' ?></div>
        <div class="text-muted" style="font-size:.72rem;">units recommended</div>
      </div>
    </div>

    <!-- Explanation in plain language -->
    <div class="alert-banner info mb-2" style="font-size:.85rem;">
      <span class="alert-icon">💡</span>
      <div class="alert-text">
        <strong>Plain-language explanation:</strong> Over the last 14 days, <em><?= e($fp['name']) ?></em>
        averaged <strong><?= number_format($focusForecast['rop']['avg_daily'],1) ?> units/day</strong>
        (std dev: <?= number_format($focusForecast['rop']['std_dev'],1) ?>).
        With a <?= $focusForecast['lead_time'] ?>-day supplier lead time, your reorder point is
        <strong><?= number_format($focusForecast['rop']['rop'],1) ?> units</strong>
        (including <?= number_format($focusForecast['rop']['safety_stock'],1) ?> safety stock at 95% service level).
        The <?= $horizon ?>-day demand forecast is
        <strong><?= number_format($focusForecast['predicted'],1) ?> units</strong>.
        <?php if ($focusForecast['suggest_qty'] > 0): ?>
          <strong>Recommended order: <?= $focusForecast['suggest_qty'] ?> units</strong> from
          <?= e($fp['supplier_name'] ?? 'your supplier') ?>.
        <?php else: ?>
          Current stock of <?= $fp['current_stock'] ?> units is sufficient for the forecast period.
        <?php endif; ?>
      </div>
    </div>

    <!-- Chart -->
    <div class="chart-wrap" style="height:240px;">
      <canvas id="forecast-chart"></canvas>
    </div>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  initForecastChart('forecast-chart',
    <?= json_encode($labels) ?>,
    <?= json_encode(array_values($last14)) ?>,
    <?= json_encode(array_values($smaLine)) ?>
  );
});
</script>
<?php endif; ?>

<?php layout_close(); ?>
