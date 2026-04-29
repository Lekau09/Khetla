<?php
/**
 * Khetla — Shared layout helper (v2 — Professional light theme, Tabler Icons)
 */

// ── head() ────────────────────────────────────────────────────────
function layout_head(string $title, array $extraCss = []): void { ?>
<!DOCTYPE html>
<html lang="<?= user_lang() ?>" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Khetla — Supply Chain Visibility Platform for Lesotho SMEs">
  <meta name="theme-color" content="#2563EB">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="Khetla">
  <title><?= e($title) ?> · Khetla</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="manifest" href="/khetla/manifest.json">
  <link rel="icon" href="/khetla/assets/icons/icon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="/khetla/assets/icons/icon.svg">
  <link rel="stylesheet" href="/khetla/assets/css/main.css">
  <?php foreach ($extraCss as $css): ?>
  <link rel="stylesheet" href="/khetla/assets/css/<?= e($css) ?>">
  <?php endforeach; ?>
  <script>
    // Apply saved theme before paint to avoid flash
    (function() {
      const t = localStorage.getItem('khetla-theme') || 'light';
      document.documentElement.setAttribute('data-theme', t);
    })();
  </script>
</head>
<body>
<?php } // end layout_head

// ── sidebar() ─────────────────────────────────────────────────────
function layout_sidebar(array $user, string $active, int $alertCount = 0): void {
  $initials = strtoupper(implode('', array_map(fn($w) => $w[0], explode(' ', $user['name']))));
  $initials = substr($initials, 0, 2);
?>
<aside class="sidebar">
  <div class="sidebar-logo">
    <a href="/khetla/index.php" class="logo-mark">
      <div class="logo-icon">
        <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
          <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
          <polyline points="9 22 9 12 15 12 15 22" fill="none" stroke="rgba(255,255,255,0.6)" stroke-width="1.5"/>
        </svg>
      </div>
      <div class="logo-wordmark">
        <div class="logo-name">Khetla</div>
        <div class="logo-tagline">Supply Chain</div>
      </div>
    </a>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section">Main</div>

    <a href="/khetla/index.php" class="nav-item <?= $active==='dashboard' ? 'active':'' ?>">
      <i class="ti ti-layout-dashboard"></i>Dashboard
    </a>
    <a href="/khetla/sales/index.php" class="nav-item <?= $active==='sales' ? 'active':'' ?>">
      <i class="ti ti-shopping-cart"></i>Sales
    </a>
    <a href="/khetla/inventory/index.php" class="nav-item <?= $active==='inventory' ? 'active':'' ?>">
      <i class="ti ti-package"></i>Inventory
    </a>
    <a href="/khetla/forecast/index.php" class="nav-item <?= $active==='forecast' ? 'active':'' ?>">
      <i class="ti ti-trending-up"></i>Demand Forecast
    </a>
    <a href="/khetla/orders/index.php" class="nav-item <?= $active==='orders' ? 'active':'' ?>">
      <i class="ti ti-clipboard-list"></i>Purchase Orders
    </a>

    <div class="nav-section" style="margin-top:4px;">Finance</div>
    <a href="/khetla/mobile_money/index.php" class="nav-item <?= $active==='mobile_money' ? 'active':'' ?>">
      <i class="ti ti-credit-card"></i>Mobile Money
    </a>
    <a href="/khetla/reports/index.php" class="nav-item <?= $active==='reports' ? 'active':'' ?>">
      <i class="ti ti-chart-bar"></i>Reports
    </a>

    <?php if (in_array($user['role'], ['owner','admin'])): ?>
    <a href="/khetla/reports/profitability.php" class="nav-item <?= $active==='profitability' ? 'active':'' ?>">
      <i class="ti ti-chart-area"></i>Profitability
    </a>
    <a href="/khetla/reports/staff.php" class="nav-item <?= $active==='staff' ? 'active':'' ?>">
      <i class="ti ti-users"></i>Staff Performance
    </a>
    <?php endif; ?>

    <div class="nav-section" style="margin-top:4px;">Tools</div>
    <a href="/khetla/alerts/index.php" class="nav-item <?= $active==='alerts' ? 'active':'' ?>">
      <i class="ti ti-bell"></i>Alerts
      <?php if ($alertCount > 0): ?>
        <span class="nav-badge"><?= $alertCount ?></span>
      <?php endif; ?>
    </a>
    <a href="/khetla/simulator/index.php" class="nav-item <?= $active==='simulator' ? 'active':'' ?>">
      <i class="ti ti-device-mobile"></i>Feature Phone
    </a>
    <a href="/khetla/sales/import.php" class="nav-item <?= $active==='import' ? 'active':'' ?>">
      <i class="ti ti-upload"></i>Import CSV
    </a>
    <?php if (in_array($user['role'], ['owner','admin'])): ?>
    <a href="/khetla/settings/index.php" class="nav-item <?= $active==='settings' ? 'active':'' ?>">
      <i class="ti ti-settings"></i>Settings
    </a>
    <?php endif; ?>

    <?php if (in_array($user['role'], ['supplier','admin','owner'])): ?>
    <div class="nav-section" style="margin-top:4px;">Portal</div>
    <?php if ($user['role'] === 'supplier' || $user['role'] === 'admin'): ?>
    <a href="/khetla/supplier/dashboard.php" class="nav-item <?= $active==='supplier' ? 'active':'' ?>">
      <i class="ti ti-building-warehouse"></i>Supplier Portal
    </a>
    <?php endif; ?>
    <?php if (in_array($user['role'], ['owner','admin'])): ?>
    <a href="/khetla/admin/audit.php" class="nav-item <?= $active==='audit' ? 'active':'' ?>">
      <i class="ti ti-clipboard-data"></i>Audit Log
    </a>
    <?php endif; ?>
    <?php if ($user['role'] === 'admin'): ?>
    <a href="/khetla/admin/index.php" class="nav-item <?= $active==='admin' ? 'active':'' ?>">
      <i class="ti ti-shield"></i>Admin
    </a>
    <?php endif; ?>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="user-chip">
      <div class="user-avatar"><?= e($initials) ?></div>
      <div>
        <div class="user-name"><?= e($user['name']) ?></div>
        <div class="user-role"><?= e($user['role']) ?></div>
      </div>
    </div>
  </div>
</aside>
<?php } // end layout_sidebar

// ── topbar() ──────────────────────────────────────────────────────
function layout_topbar(string $pageTitle, array $user, int $alertCount = 0): void {
  $lang = user_lang();
?>
<div class="sidebar-overlay" id="sidebar-overlay" onclick="closeSidebar()"></div>
<header class="topbar">
  <button class="hamburger-btn" onclick="toggleSidebar()" aria-label="Toggle menu">
    <i class="ti ti-menu-2"></i>
  </button>
  <div class="topbar-title"><?= e($pageTitle) ?></div>
  <div class="topbar-actions">

    <div class="lang-toggle">
      <button class="lang-btn <?= $lang==='en'?'active':'' ?>" onclick="setLang('en')">EN</button>
      <button class="lang-btn <?= $lang==='st'?'active':'' ?>" onclick="setLang('st')">ST</button>
    </div>

    <button class="icon-btn" id="theme-toggle" title="Toggle dark mode" onclick="toggleTheme()">
      <i class="ti ti-moon" style="font-size:17px;" id="theme-icon"></i>
    </button>

    <a href="/khetla/alerts/index.php" class="icon-btn" title="Alerts">
      <i class="ti ti-bell" style="font-size:17px;"></i>
      <?php if ($alertCount > 0): ?><span class="badge-dot"></span><?php endif; ?>
    </a>

    <a href="/khetla/auth/logout.php" class="icon-btn" title="Sign out">
      <i class="ti ti-logout" style="font-size:17px;"></i>
    </a>
  </div>
</header>
<?php } // end layout_topbar

// ── flash messages ─────────────────────────────────────────────────
function layout_flash(): void {
  $iconMap = [
    'success' => '<i class="ti ti-circle-check"></i>',
    'danger'  => '<i class="ti ti-alert-circle"></i>',
    'warning' => '<i class="ti ti-alert-triangle"></i>',
    'info'    => '<i class="ti ti-info-circle"></i>',
  ];
  foreach (['success','danger','info','warning'] as $type) {
    $msg = get_flash($type);
    if ($msg): ?>
    <div class="alert-banner <?= $type ?>" data-auto-dismiss>
      <?= $iconMap[$type] ?? '' ?>
      <div class="alert-text"><?= e($msg) ?></div>
      <button class="alert-close"><i class="ti ti-x"></i></button>
    </div>
    <?php
    endif;
  }
}

// ── layout_open / close ────────────────────────────────────────────
function layout_open(string $title, array $user, string $active, int $alertCount, array $extraCss = []): void {
  layout_head($title, $extraCss);
  echo '<div class="layout">';
  layout_sidebar($user, $active, $alertCount);
  layout_topbar($title, $user, $alertCount);
  echo '<main class="main-content">';
  layout_flash();
}

function layout_close(array $extraJs = []): void { ?>
    </main>
  </div>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script src="/khetla/assets/js/app.js"></script>
  <script src="/khetla/assets/js/charts.js"></script>
  <?php foreach ($extraJs as $js): ?>
  <script src="/khetla/assets/js/<?= e($js) ?>"></script>
  <?php endforeach; ?>
  <script>
    // Service Worker registration
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', () => {
        navigator.serviceWorker.register('/khetla/sw.js', { scope: '/khetla/' })
          .catch(() => {}); // fail silently — non-critical
      });
    }
    // Sync theme icon on load
    (function() {
      const t = localStorage.getItem('khetla-theme') || 'light';
      const icon = document.getElementById('theme-icon');
      if (icon) icon.className = t === 'dark' ? 'ti ti-sun' : 'ti ti-moon';
    })();
  </script>
</body>
</html>
<?php
} // end layout_close
