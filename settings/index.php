<?php
/**
 * Khetla — Business Settings
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();
$db       = db();

// Auto-create settings table
$db->exec("CREATE TABLE IF NOT EXISTS tenant_settings (
    tenant_id INT NOT NULL,
    `key`     VARCHAR(64) NOT NULL,
    value     TEXT,
    PRIMARY KEY (tenant_id, `key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Load all current settings
$rows = $db->prepare("SELECT `key`, value FROM tenant_settings WHERE tenant_id = ?");
$rows->execute([$tenantId]);
$cfg = [];
foreach ($rows->fetchAll() as $r) { $cfg[$r['key']] = $r['value']; }

$s = function(string $key, string $default = '') use ($cfg): string {
    return htmlspecialchars($cfg[$key] ?? $default, ENT_QUOTES, 'UTF-8');
};

$errors  = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $fields = [
        'business_name', 'business_phone', 'business_email',
        'currency', 'timezone',
        'at_username', 'at_api_key', 'at_sender',
        'at_sandbox', 'sms_low_stock', 'sms_po',
    ];

    $upsert = $db->prepare("INSERT INTO tenant_settings (tenant_id, `key`, value)
                            VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE value = VALUES(value)");

    foreach ($fields as $k) {
        // Checkboxes come through only when checked
        $val = $_POST[$k] ?? ($k === 'at_sandbox' || $k === 'sms_low_stock' || $k === 'sms_po' ? '0' : '');
        $upsert->execute([$tenantId, $k, trim($val)]);
    }

    flash('success', 'Settings saved.');
    header('Location: /khetla/settings/index.php'); exit;
}

layout_open('Settings', $user, 'settings', get_unread_alerts($tenantId));
?>

<div class="page-header">
  <div>
    <h1><i class="ti ti-settings" style="margin-right:8px;color:var(--primary);"></i>Business Settings</h1>
    <p class="page-subtitle">Configure your business profile, notifications, and integrations</p>
  </div>
</div>

<form method="POST" style="max-width:760px;">
  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

  <!-- ── Business Profile ── -->
  <div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header">
      <span class="card-title"><i class="ti ti-building-store"></i> Business Profile</span>
    </div>
    <div class="card-body">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Business Name</label>
          <input type="text" name="business_name" class="form-control"
                 placeholder="My Shop" value="<?= $s('business_name') ?>">
          <div class="form-hint">Shown on reports and printed documents</div>
        </div>
        <div class="form-group">
          <label class="form-label">Contact Phone</label>
          <input type="tel" name="business_phone" class="form-control"
                 placeholder="+26650000000" value="<?= $s('business_phone') ?>">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="business_email" class="form-control"
                 placeholder="owner@shop.co.ls" value="<?= $s('business_email') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Currency</label>
          <select name="currency" class="form-control">
            <?php foreach (['LSL'=>'LSL — Lesotho Loti','ZAR'=>'ZAR — South African Rand','USD'=>'USD — US Dollar'] as $code=>$label): ?>
            <option value="<?= $code ?>" <?= ($cfg['currency'] ?? 'LSL') === $code ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Timezone</label>
        <select name="timezone" class="form-control">
          <?php foreach (['Africa/Maseru'=>'Africa/Maseru (Lesotho)','Africa/Johannesburg'=>'Africa/Johannesburg (SA)','UTC'=>'UTC'] as $tz=>$lbl): ?>
          <option value="<?= $tz ?>" <?= ($cfg['timezone'] ?? 'Africa/Maseru') === $tz ? 'selected' : '' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <!-- ── SMS / Africa's Talking ── -->
  <div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header">
      <span class="card-title"><i class="ti ti-message-dots"></i> SMS Integration (Africa's Talking)</span>
    </div>
    <div class="card-body">
      <div class="alert-banner info" style="margin-bottom:1rem;">
        <i class="ti ti-info-circle"></i>
        <div class="alert-text">Sign up at <strong>africastalking.com</strong> for a free sandbox account.
          Leave API key blank to disable SMS sending.</div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">AT Username</label>
          <input type="text" name="at_username" class="form-control"
                 placeholder="sandbox" value="<?= $s('at_username','sandbox') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">AT API Key</label>
          <input type="password" name="at_api_key" class="form-control"
                 placeholder="••••••••••••••••"
                 value="<?= $s('at_api_key') ?>" autocomplete="new-password">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Sender ID (optional)</label>
          <input type="text" name="at_sender" class="form-control"
                 placeholder="Khetla" value="<?= $s('at_sender','Khetla') ?>">
          <div class="form-hint">Max 11 chars, letters/numbers only. Leave blank to use shortcode.</div>
        </div>
        <div class="form-group" style="display:flex;flex-direction:column;justify-content:center;gap:12px;padding-top:24px;">
          <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
            <input type="hidden" name="at_sandbox" value="0">
            <input type="checkbox" name="at_sandbox" value="1" style="width:16px;height:16px;accent-color:var(--primary);"
                   <?= !empty($cfg['at_sandbox']) && $cfg['at_sandbox'] === '1' ? 'checked' : '' ?>>
            <span style="font-size:13.5px;font-weight:500;">Use Sandbox (test mode)</span>
          </label>
        </div>
      </div>

      <div style="border-top:1px solid var(--border);padding-top:1rem;margin-top:.5rem;">
        <p style="font-size:12.5px;font-weight:600;color:var(--text-secondary);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.75rem;">SMS Triggers</p>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
            <input type="hidden" name="sms_low_stock" value="0">
            <input type="checkbox" name="sms_low_stock" value="1" style="width:16px;height:16px;accent-color:var(--primary);"
                   <?= ($cfg['sms_low_stock'] ?? '0') === '1' ? 'checked' : '' ?>>
            <div>
              <div style="font-size:13.5px;font-weight:500;">Low-stock / stockout alert</div>
              <div style="font-size:12px;color:var(--text-muted);">SMS owner when a product hits reorder level</div>
            </div>
          </label>
          <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
            <input type="hidden" name="sms_po" value="0">
            <input type="checkbox" name="sms_po" value="1" style="width:16px;height:16px;accent-color:var(--primary);"
                   <?= ($cfg['sms_po'] ?? '0') === '1' ? 'checked' : '' ?>>
            <div>
              <div style="font-size:13.5px;font-weight:500;">Purchase Order sent</div>
              <div style="font-size:12px;color:var(--text-muted);">SMS supplier when a PO is sent</div>
            </div>
          </label>
        </div>
      </div>
    </div>
  </div>

  <!-- ── Actions ── -->
  <div style="display:flex;justify-content:flex-end;gap:.75rem;">
    <a href="/khetla/index.php" class="btn btn-ghost">Cancel</a>
    <button type="submit" class="btn btn-primary">
      <i class="ti ti-device-floppy"></i> Save Settings
    </button>
  </div>
</form>

<?php layout_close(); ?>
