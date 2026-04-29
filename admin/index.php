<?php
/**
 * Khetla — Admin Dashboard
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user = auth_required(['admin']);
$tenantId = current_tenant();

// Platform stats
$statsStmt = db()->query("SELECT
    (SELECT COUNT(*) FROM tenants) as total_tenants,
    (SELECT COUNT(*) FROM users) as total_users,
    (SELECT COUNT(*) FROM products WHERE is_active=1) as total_products,
    (SELECT COUNT(*) FROM sales) as total_sales,
    (SELECT COALESCE(SUM(total),0) FROM sales WHERE sale_date >= DATE_SUB(CURDATE(),INTERVAL 30 DAY)) as revenue_30d,
    (SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL) as open_alerts
");
$stats = $statsStmt->fetch();

// All tenants
$tenants = db()->query("SELECT t.*, u.name as owner_name, u.email as owner_email,
    (SELECT COUNT(*) FROM users WHERE tenant_id=t.id) as user_count,
    (SELECT COUNT(*) FROM products WHERE tenant_id=t.id AND is_active=1) as product_count,
    (SELECT COALESCE(SUM(total),0) FROM sales WHERE tenant_id=t.id AND sale_date >= DATE_SUB(CURDATE(),INTERVAL 30 DAY)) as rev_30d
    FROM tenants t LEFT JOIN users u ON u.tenant_id=t.id AND u.role='owner' GROUP BY t.id ORDER BY t.created_at DESC")->fetchAll();

layout_open(t('nav.admin'), $user, 'admin', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1>⚙️ Admin Panel</h1>
    <p class="page-subtitle">Platform-wide management: tenants, users, and system health</p>
  </div>
</div>

<!-- Platform KPIs -->
<div class="kpi-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:1.5rem;">
  <div class="kpi-card kpi-accent">
    <div class="kpi-icon accent" style="margin-bottom:.5rem;">🏪</div>
    <div class="kpi-label">Active Tenants</div>
    <div class="kpi-value text-accent"><?= $stats['total_tenants'] ?></div>
  </div>
  <div class="kpi-card kpi-success">
    <div class="kpi-icon success" style="margin-bottom:.5rem;">👤</div>
    <div class="kpi-label">Total Users</div>
    <div class="kpi-value" style="color:var(--success);"><?= $stats['total_users'] ?></div>
  </div>
  <div class="kpi-card kpi-info">
    <div class="kpi-icon info" style="margin-bottom:.5rem;">📦</div>
    <div class="kpi-label">Active Products</div>
    <div class="kpi-value" style="color:var(--info);"><?= $stats['total_products'] ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Total Sales</div>
    <div class="kpi-value"><?= number_format($stats['total_sales']) ?></div>
  </div>
  <div class="kpi-card kpi-accent">
    <div class="kpi-label">Revenue (30d)</div>
    <div class="kpi-value text-accent"><?= lsl($stats['revenue_30d']) ?></div>
  </div>
  <div class="kpi-card kpi-danger">
    <div class="kpi-label">Open Alerts</div>
    <div class="kpi-value" style="color:var(--danger);"><?= $stats['open_alerts'] ?></div>
  </div>
</div>

<!-- Tenant Management -->
<div class="card mb-2">
  <div class="card-header">
    <span class="card-title">🏪 Registered Businesses (Tenants)</span>
    <span class="badge badge-accent"><?= count($tenants) ?> businesses</span>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Business</th><th>Owner</th><th class="text-right">Users</th>
          <th class="text-right">Products</th><th class="text-right">Rev (30d)</th>
          <th>Registered</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tenants as $t): ?>
        <tr>
          <td>
            <div style="font-weight:700;font-size:.9rem;"><?= e($t['name']) ?></div>
            <div class="text-muted" style="font-size:.72rem;"><?= e($t['slug']) ?></div>
          </td>
          <td style="font-size:.85rem;">
            <div><?= e($t['owner_name'] ?? '—') ?></div>
            <div class="text-muted" style="font-size:.72rem;"><?= e($t['owner_email'] ?? '') ?></div>
          </td>
          <td class="text-right text-mono"><?= $t['user_count'] ?></td>
          <td class="text-right text-mono"><?= $t['product_count'] ?></td>
          <td class="text-right text-mono" style="color:var(--accent);"><?= lsl($t['rev_30d']) ?></td>
          <td class="text-muted" style="font-size:.78rem;"><?= date_label($t['created_at']) ?></td>
          <td>
            <a href="/khetla/admin/users.php?tenant=<?= $t['id'] ?>" class="btn btn-ghost btn-sm">👥 Users</a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- System Info -->
<div class="card">
  <div class="card-header"><span class="card-title">🔧 System Information</span></div>
  <div class="card-body">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
      <div>
        <div class="stat-label">PHP Version</div>
        <div class="stat-val text-mono"><?= PHP_VERSION ?></div>
      </div>
      <div>
        <div class="stat-label">Server Time</div>
        <div class="stat-val text-mono"><?= date('Y-m-d H:i:s') ?></div>
      </div>
      <div>
        <div class="stat-label">Database</div>
        <div class="stat-val text-mono">MySQL · khetla_db</div>
      </div>
      <div>
        <div class="stat-label">Platform</div>
        <div class="stat-val text-mono">Khetla v1.0 · Lesotho 🇱🇸</div>
      </div>
    </div>
    <div class="mt-2">
      <a href="/khetla/setup.php" class="btn btn-danger btn-sm">⚠ Re-run Setup (resets DB)</a>
    </div>
  </div>
</div>

<?php layout_close(); ?>
