<?php
/**
 * Khetla — Feature Phone Simulator (SMS + USSD)
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner','admin','assistant']);
$tenantId = current_tenant();

// SMS log
$logStmt = db()->prepare("SELECT * FROM sms_log WHERE tenant_id=? ORDER BY created_at DESC LIMIT 20");
$logStmt->execute([$tenantId]);
$smsLogs = $logStmt->fetchAll();

$alertCount = get_unread_alerts($tenantId);
layout_open(t('nav.simulator'), $user, 'simulator', $alertCount, ['simulator.css']);
?>

<div class="page-header">
  <div>
    <h1>📱 <?= t('nav.simulator') ?></h1>
    <p class="page-subtitle">Simulate SMS short-code commands and the USSD *123# menu — for users without smartphones</p>
  </div>
</div>

<div class="simulator-layout">

  <!-- ── Phone Shell ── -->
  <div>
    <div class="phone-shell">
      <!-- Status Bar -->
      <div class="phone-statusbar">
        <span class="phone-carrier">Vodacom LS 🇱🇸</span>
        <div class="phone-icons">
          <span>▲▲▲</span><span>📶</span><span>🔋</span>
        </div>
      </div>

      <!-- Tab Switcher -->
      <div class="phone-tabs">
        <button class="phone-tab active" onclick="switchPhoneTab('sms',this)">📩 SMS</button>
        <button class="phone-tab" onclick="switchPhoneTab('ussd',this)">📟 USSD</button>
      </div>

      <!-- ── SMS Screen ── -->
      <div class="phone-content" id="phone-sms">
        <div style="background:#0a0e14;padding:.4rem .75rem;font-size:.65rem;color:#4d6272;font-family:var(--font-mono);">
          To: Khetla (SMS)
        </div>
        <div class="sms-messages" id="sms-messages"></div>
        <div class="sms-input-row">
          <input type="text" id="sms-input" class="sms-input" placeholder="e.g. SALE 001 2 55.00" autocomplete="off">
          <button class="sms-send-btn" id="sms-send-btn">➤</button>
        </div>
      </div>

      <!-- ── USSD Screen ── -->
      <div class="phone-content" id="phone-ussd" style="display:none;">
        <div style="background:#0a0e14;padding:.4rem .75rem;font-size:.65rem;color:#4d6272;font-family:var(--font-mono);display:flex;gap:.5rem;align-items:center;">
          <input type="text" id="ussd-dialcode" class="ussd-input" value="*123#" style="width:80px;height:22px;padding:.1rem .4rem;font-size:.68rem;">
          <button id="ussd-dial-btn" class="ussd-dial-btn" style="padding:.15rem .6rem;font-size:.68rem;">DIAL</button>
          <button id="ussd-reset" class="ussd-dial-btn" style="padding:.15rem .6rem;font-size:.68rem;background:var(--surface-3);color:var(--text-muted);">RST</button>
        </div>
        <div class="ussd-screen">
          <div class="ussd-header" id="ussd-screen-header">Dial *123# to begin</div>
          <div class="ussd-body" id="ussd-screen-body">Enter shortcode above and press DIAL.</div>
        </div>
        <div class="sms-input-row" id="ussd-input-row" style="display:none;">
          <input type="text" id="ussd-input" class="ussd-input" placeholder="Enter option number…">
          <button id="ussd-submit" class="ussd-dial-btn">OK</button>
        </div>
      </div>
    </div>

    <!-- Quick SMS Examples -->
    <div class="grammar-card mt-2" style="width:300px;margin:1rem auto 0;">
      <h3>📖 SMS Command Guide</h3>
      <div class="grammar-row">
        <div class="grammar-cmd">SALE {SKU} {qty} {price}</div>
        <div class="grammar-desc">Record a sale (e.g. SALE 001 2 55.00)</div>
      </div>
      <div class="grammar-row">
        <div class="grammar-cmd">STOCK {SKU}</div>
        <div class="grammar-desc">Check current stock level</div>
      </div>
      <div class="grammar-row">
        <div class="grammar-cmd">ORDER {SKU} {qty}</div>
        <div class="grammar-desc">Create a draft purchase order</div>
      </div>
      <div class="grammar-row">
        <div class="grammar-cmd">HELP</div>
        <div class="grammar-desc">List all available commands</div>
      </div>
      <!-- Quick-fill buttons -->
      <div style="margin-top:.75rem;display:flex;flex-direction:column;gap:.35rem;">
        <div style="font-size:.72rem;color:var(--text-muted);margin-bottom:.2rem;">Quick Examples:</div>
        <?php
        $examples = ['SALE 001 2 55.00','SALE 005 10 9.00','STOCK 001','STOCK 004','ORDER 004 20','HELP'];
        foreach ($examples as $ex): ?>
        <button onclick="document.getElementById('sms-input').value='<?= e($ex) ?>'; document.getElementById('sms-input').focus();"
                class="btn btn-ghost btn-sm" style="font-family:var(--font-mono);font-size:.75rem;justify-content:flex-start;">
          <?= e($ex) ?>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- ── SMS Log + How It Works ── -->
  <div>
    <!-- How It Works -->
    <div class="card mb-2">
      <div class="card-header"><span class="card-title">ℹ️ How Feature Phone Access Works</span></div>
      <div class="card-body" style="font-size:.85rem;line-height:1.65;color:var(--text-secondary);">
        <p style="margin-bottom:.75rem;">
          Many SME staff in rural Lesotho use <strong>basic feature phones</strong> without data. Khetla supports them through two channels:
        </p>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;">
            <div style="font-weight:700;color:var(--accent);margin-bottom:.4rem;">📩 SMS Short Codes</div>
            <p style="font-size:.8rem;">Staff text structured commands to a dedicated number. The system parses them, updates stock, and replies with a confirmation SMS.</p>
          </div>
          <div style="background:var(--surface-3);border-radius:var(--radius-sm);padding:.85rem;">
            <div style="font-weight:700;color:var(--accent);margin-bottom:.4rem;">📟 USSD *123#</div>
            <p style="font-size:.8rem;">Dialling the shortcode opens a session-based menu. No data needed — works on any GSM phone. Navigate with number keys.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- SMS Log -->
    <div class="card">
      <div class="card-header">
        <span class="card-title">📋 SMS Audit Log</span>
        <span class="text-muted" style="font-size:.78rem;">Last 20 messages</span>
      </div>
      <div class="table-wrap">
        <?php if (empty($smsLogs)): ?>
        <div class="empty-state" style="padding:2rem;">
          <div class="empty-icon" style="font-size:2rem;">📩</div>
          <div class="empty-title">No SMS yet</div>
          <div class="empty-desc">Send a command from the simulator to see it logged here.</div>
        </div>
        <?php else: ?>
        <table class="data-table">
          <thead><tr><th>Time</th><th>Dir</th><th>Message</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($smsLogs as $log): ?>
            <tr>
              <td class="text-mono" style="font-size:.74rem;"><?= date('d M H:i', strtotime($log['created_at'])) ?></td>
              <td>
                <span class="badge <?= $log['direction']==='in'?'badge-info':'badge-success' ?>">
                  <?= $log['direction']==='in'?'↓ In':'↑ Out' ?>
                </span>
              </td>
              <td style="font-size:.8rem;font-family:var(--font-mono);max-width:260px;word-break:break-word;">
                <?= e($log['message']) ?>
              </td>
              <td><span class="badge badge-<?= $log['status']==='sent'||$log['status']==='received'?'success':'warning' ?>"><?= e($log['status']) ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div>

<script>
function switchPhoneTab(tab, btn) {
  document.getElementById('phone-sms').style.display  = tab==='sms'  ? 'flex' : 'none';
  document.getElementById('phone-ussd').style.display = tab==='ussd' ? 'flex' : 'none';
  document.querySelectorAll('.phone-tab').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  // Switch SMS message direction to column
  if (tab === 'sms') {
    document.getElementById('phone-sms').style.flexDirection = 'column';
  }
}
</script>

<?php layout_close(['ussd_simulator.js']); ?>
