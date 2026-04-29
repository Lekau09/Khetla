<?php
/**
 * Khetla — Staff Performance Dashboard
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner', 'admin']);
$tenantId = current_tenant();

$days   = max(1, min(365, (int)($_GET['days'] ?? 30)));
$fromDate = date('Y-m-d', strtotime("-{$days} days"));
$toDate   = date('Y-m-d');

// Staff performance summary
$stmt = db()->prepare("
    SELECT
        u.id,
        u.name,
        u.role,
        COUNT(s.id)               AS txn_count,
        COALESCE(SUM(s.total), 0) AS total_revenue,
        COALESCE(AVG(s.total), 0) AS avg_basket,
        COALESCE(MAX(s.total), 0) AS max_sale,
        SUM(s.payment_method = 'cash')    AS cash_count,
        SUM(s.payment_method = 'mpesa')   AS mpesa_count,
        SUM(s.payment_method = 'ecocash') AS eco_count,
        COUNT(DISTINCT s.sale_date)       AS active_days
    FROM users u
    LEFT JOIN sales s ON s.user_id = u.id
        AND s.tenant_id = ?
        AND s.sale_date BETWEEN ? AND ?
    WHERE u.tenant_id = ? AND u.role IN ('owner','assistant','admin')
    GROUP BY u.id, u.name, u.role
    ORDER BY total_revenue DESC
");
$stmt->execute([$tenantId, $fromDate, $toDate, $tenantId]);
$staff = $stmt->fetchAll();

// Daily sales by cashier for chart (last 14 days)
$dailyStmt = db()->prepare("
    SELECT u.name, s.sale_date, SUM(s.total) as daily_total
    FROM sales s
    JOIN users u ON u.id = s.user_id
    WHERE s.tenant_id = ? AND s.sale_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
    GROUP BY u.name, s.sale_date
    ORDER BY s.sale_date ASC
");
$dailyStmt->execute([$tenantId]);
$dailyRows = $dailyStmt->fetchAll();

// Build chart data
$dateRange = [];
for ($i = 13; $i >= 0; $i--) {
    $dateRange[] = date('Y-m-d', strtotime("-{$i} days"));
}
$staffNames  = array_unique(array_column($dailyRows, 'name'));
$chartColors = ['#2563EB','#D97706','#059669','#DC2626','#0284C7','#7C3AED'];
$datasets    = [];
foreach ($staffNames as $idx => $sName) {
    $data = [];
    foreach ($dateRange as $d) {
        $found = array_filter($dailyRows, fn($r) => $r['name'] === $sName && $r['sale_date'] === $d);
        $data[] = $found ? round(array_values($found)[0]['total'], 2) : 0;
    }
    $datasets[] = [
        'label'       => $sName,
        'data'        => $data,
        'borderColor' => $chartColors[$idx % count($chartColors)],
        'backgroundColor' => 'transparent',
        'borderWidth' => 2,
        'tension'     => 0.3,
        'pointRadius' => 3,
    ];
}

$chartLabels   = json_encode(array_map(fn($d) => date('d M', strtotime($d)), $dateRange));
$chartDatasets = json_encode($datasets);

$maxRevenue = max(1, ...array_column($staff, 'total_revenue'));

$alertCount = get_unread_alerts($tenantId);
layout_open('Staff Performance', $user, 'reports', $alertCount);
?>

<div class="page-header">
  <div>
    <h1><i class="ti ti-users"></i> Staff Performance</h1>
    <p class="page-subtitle">Sales activity and cashier metrics</p>
  </div>
  <div class="page-actions">
    <form method="GET" style="display:flex;gap:8px;align-items:center;">
      <label class="form-label" style="margin:0;white-space:nowrap;">Last</label>
      <select name="days" class="form-control" style="width:110px;" onchange="this.form.submit()">
        <?php foreach ([7,14,30,60,90] as $d): ?>
        <option value="<?= $d ?>" <?= $days==$d?'selected':'' ?>><?= $d ?> days</option>
        <?php endforeach; ?>
      </select>
    </form>
    <a href="/khetla/reports/index.php" class="btn btn-ghost"><i class="ti ti-arrow-left"></i> Reports</a>
  </div>
</div>

<!-- KPI Row -->
<div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:20px;">
  <div class="kpi-card">
    <div class="kpi-label">Active Staff</div>
    <div class="kpi-value" style="font-size:2rem;"><?= count(array_filter($staff, fn($s) => $s['txn_count'] > 0)) ?></div>
    <div class="kpi-change flat"><?= $days ?>-day window</div>
  </div>
  <div class="kpi-card kpi-primary">
    <div class="kpi-label">Total Revenue</div>
    <div class="kpi-value" style="font-size:1.4rem;color:var(--primary);"><?= lsl(array_sum(array_column($staff, 'total_revenue'))) ?></div>
  </div>
  <div class="kpi-card kpi-accent">
    <div class="kpi-label">Total Transactions</div>
    <div class="kpi-value" style="color:var(--accent);font-size:1.8rem;"><?= array_sum(array_column($staff, 'txn_count')) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Avg Basket Size</div>
    <?php $totalTxn = array_sum(array_column($staff, 'txn_count')); $totalRev = array_sum(array_column($staff, 'total_revenue')); ?>
    <div class="kpi-value" style="font-size:1.4rem;"><?= lsl($totalTxn > 0 ? $totalRev / $totalTxn : 0) ?></div>
  </div>
</div>

<!-- Leaderboard -->
<div style="display:grid;grid-template-columns:1fr 360px;gap:20px;">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Cashier Leaderboard</span>
      <span class="text-muted" style="font-size:12px;">By revenue, last <?= $days ?> days</span>
    </div>
    <div class="table-wrap">
      <?php if (empty($staff)): ?>
      <div class="empty-state">
        <div class="empty-icon"><i class="ti ti-users"></i></div>
        <div class="empty-title">No staff data</div>
      </div>
      <?php else: ?>
      <table class="data-table">
        <thead>
          <tr>
            <th>Rank</th><th>Name</th><th>Role</th>
            <th class="text-right">Transactions</th>
            <th class="text-right">Revenue</th>
            <th class="text-right">Avg Basket</th>
            <th class="text-right">Max Sale</th>
            <th>Payment Mix</th>
            <th class="text-right">Active Days</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($staff as $rank => $s): ?>
          <tr>
            <td style="font-weight:700;font-size:.9rem;color:<?= $rank===0?'var(--accent)':($rank===1?'var(--text-tertiary)':'var(--text-muted)') ?>;">
              <?= ['🥇','🥈','🥉'][$rank] ?? '#'.($rank+1) ?>
            </td>
            <td style="font-weight:600;"><?= e($s['name']) ?></td>
            <td><span class="badge badge-muted"><?= e($s['role']) ?></span></td>
            <td class="text-right text-mono fw-600"><?= $s['txn_count'] ?></td>
            <td class="text-right">
              <div class="text-mono fw-600" style="color:var(--primary);"><?= lsl($s['total_revenue']) ?></div>
              <div style="height:4px;background:var(--surface-4);border-radius:2px;margin-top:4px;">
                <div style="height:4px;background:var(--primary);border-radius:2px;width:<?= round($s['total_revenue']/$maxRevenue*100) ?>%;"></div>
              </div>
            </td>
            <td class="text-right text-mono"><?= lsl($s['avg_basket']) ?></td>
            <td class="text-right text-mono"><?= lsl($s['max_sale']) ?></td>
            <td>
              <?php
              $total = max(1, $s['cash_count'] + $s['mpesa_count'] + $s['eco_count']);
              $bars  = [
                ['cash',   $s['cash_count'],   '#64748B'],
                ['mpesa',  $s['mpesa_count'],  'var(--info)'],
                ['ecocash',$s['eco_count'],    'var(--success)'],
              ];
              ?>
              <div style="display:flex;gap:2px;height:12px;border-radius:3px;overflow:hidden;min-width:80px;">
                <?php foreach ($bars as [$label, $count, $color]): ?>
                <?php if ($count > 0): ?>
                <div style="background:<?= $color ?>;flex:<?= $count ?>;height:100%;" title="<?= $label ?>: <?= $count ?>"></div>
                <?php endif; ?>
                <?php endforeach; ?>
              </div>
              <div style="font-size:.72rem;color:var(--text-muted);margin-top:2px;">
                <?= $s['cash_count'] ?> cash · <?= $s['mpesa_count'] ?> mpesa · <?= $s['eco_count'] ?> eco
              </div>
            </td>
            <td class="text-right text-mono"><?= $s['active_days'] ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- 14-day trend chart -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">14-Day Sales Trend</span>
      <span class="text-muted" style="font-size:12px;">By cashier</span>
    </div>
    <div class="card-body">
      <div style="height:260px;">
        <canvas id="staff-chart"></canvas>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const ctx = document.getElementById('staff-chart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'line',
    data: {
      labels:   <?= $chartLabels ?>,
      datasets: <?= $chartDatasets ?>,
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
      scales: {
        x: { ticks: { font: { size: 10 }, color: '#94A3B8' }, grid: { display: false } },
        y: { ticks: { callback: v => 'LSL ' + v.toLocaleString(), font: { size: 10 }, color: '#94A3B8' }, grid: { color: '#E2E8F0' } },
      },
    },
  });
});
</script>

<?php layout_close(); ?>
