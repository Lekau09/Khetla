<?php
/**
 * Khetla — Onboarding Wizard (3 steps)
 * Step 1: Add first product
 * Step 2: Set reorder threshold
 * Step 3: Invite staff (or skip)
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user     = auth_required(['owner']);
$tenantId = current_tenant();

$step = (int)($_GET['step'] ?? $_SESSION['onboarding_step'] ?? 1);
$step = max(1, min(3, $step));

$categories = get_categories();
$suppliers  = get_suppliers($tenantId);
$errors     = [];

// ── Handle POST ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_product') {
        $name      = trim($_POST['name']      ?? '');
        $sku       = trim($_POST['sku']       ?? '');
        $price     = (float)($_POST['price']  ?? 0);
        $cost      = (float)($_POST['cost']   ?? 0);
        $stock     = (int)($_POST['stock']    ?? 0);
        $threshold = (int)($_POST['threshold'] ?? 10);
        $catId     = (int)($_POST['category_id'] ?? 0) ?: null;

        if (!$name) $errors[] = 'Product name is required.';
        if (!$sku)  { $sku = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $name)) . '-' . rand(100,999); }

        if (empty($errors)) {
            db()->prepare("INSERT INTO products (tenant_id, category_id, sku, name, unit_cost, selling_price, current_stock, reorder_threshold, is_active)
                           VALUES (?,?,?,?,?,?,?,?,1)")
               ->execute([$tenantId, $catId, $sku, $name, $cost, $price, $stock, $threshold]);
            $productId = db()->lastInsertId();
            if ($stock > 0) {
                record_stock_movement($tenantId, $productId, $user['id'], 'adjustment_other', $stock, 'ONBOARDING', 'Initial stock entry');
            }
            $_SESSION['onboarding_step'] = 2;
            header('Location: /khetla/onboarding/index.php?step=2&added=1'); exit;
        }
    }

    if ($action === 'skip_product') {
        $_SESSION['onboarding_step'] = 2;
        header('Location: /khetla/onboarding/index.php?step=2'); exit;
    }

    if ($action === 'invite_staff') {
        $name     = trim($_POST['staff_name']  ?? '');
        $email    = trim($_POST['staff_email'] ?? '');
        $role     = in_array($_POST['staff_role'] ?? '', ['assistant','supplier']) ? $_POST['staff_role'] : 'assistant';
        $phone    = trim($_POST['staff_phone'] ?? '');

        if ($name && $email) {
            $chk = db()->prepare("SELECT id FROM users WHERE email = ?");
            $chk->execute([$email]);
            if (!$chk->fetch()) {
                $tempPw = bin2hex(random_bytes(4)); // temp password
                $hash   = password_hash($tempPw, PASSWORD_DEFAULT);
                db()->prepare("INSERT INTO users (tenant_id, name, email, password, role, phone) VALUES (?,?,?,?,?,?)")
                   ->execute([$tenantId, $name, $email, $hash, $role, $phone]);
                flash('success', "Staff member {$name} added. Temporary password: {$tempPw}");
            }
        }
        // Complete onboarding
        $_SESSION['onboarding_step'] = null;
        header('Location: /khetla/index.php?welcome=1'); exit;
    }

    if ($action === 'finish') {
        $_SESSION['onboarding_step'] = null;
        header('Location: /khetla/index.php?welcome=1'); exit;
    }
}

$alertCount = get_unread_alerts($tenantId);
layout_open('Welcome to Khetla', $user, 'dashboard', $alertCount);
?>

<div style="max-width:640px;margin:0 auto;padding-top:16px;">

  <!-- Wizard Header -->
  <div style="text-align:center;margin-bottom:28px;">
    <div style="font-size:28px;font-weight:800;color:var(--text-primary);letter-spacing:-0.5px;">
      Welcome to Khetla, <?= e(explode(' ', $user['name'])[0]) ?>! 👋
    </div>
    <p style="color:var(--text-tertiary);font-size:14px;margin-top:6px;">
      Let's set up your business in 3 quick steps.
    </p>
  </div>

  <!-- Step Indicators -->
  <div class="wizard-steps" style="margin-bottom:28px;">
    <?php
    $stepLabels = ['Add Product', 'Reorder Points', 'Invite Staff'];
    foreach ($stepLabels as $i => $label):
      $num    = $i + 1;
      $isDone = $num < $step;
      $isActive = $num === $step;
    ?>
    <div class="wizard-step">
      <div class="wizard-step-circle <?= $isDone ? 'done' : ($isActive ? 'active' : 'pending') ?>">
        <?= $isDone ? '<i class="ti ti-check" style="font-size:14px;"></i>' : $num ?>
      </div>
      <?php if ($i < 2): ?>
      <div class="wizard-step-line <?= $isDone ? 'done' : '' ?>"></div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;justify-content:space-around;margin-bottom:24px;font-size:12px;color:var(--text-muted);">
    <?php foreach ($stepLabels as $i => $label): ?>
    <span style="font-weight:<?= ($i+1)===$step?'600':'400' ?>;color:<?= ($i+1)===$step?'var(--primary)':'var(--text-muted)' ?>;"><?= $label ?></span>
    <?php endforeach; ?>
  </div>

  <?php foreach ($errors as $err): ?>
  <div class="alert-banner danger mb-2">
    <i class="ti ti-alert-circle"></i>
    <div class="alert-text"><?= e($err) ?></div>
    <button class="alert-close"><i class="ti ti-x"></i></button>
  </div>
  <?php endforeach; ?>

  <?php if (isset($_GET['added'])): ?>
  <div class="alert-banner success mb-2" data-auto-dismiss>
    <i class="ti ti-circle-check"></i>
    <div class="alert-text">Product added! Now configure your reorder threshold.</div>
    <button class="alert-close"><i class="ti ti-x"></i></button>
  </div>
  <?php endif; ?>

  <!-- ── Step 1: Add First Product ── -->
  <?php if ($step === 1): ?>
  <div class="card">
    <div class="card-header">
      <span class="card-title">Step 1 · Add Your First Product</span>
      <span class="badge badge-primary">1 of 3</span>
    </div>
    <div class="card-body">
      <p style="color:var(--text-tertiary);font-size:13.5px;margin-bottom:20px;">
        Add one of your products so Khetla can start tracking stock levels.
        You can add more later from the Inventory section.
      </p>
      <form method="POST">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="add_product">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Product Name <span style="color:var(--danger);">*</span></label>
            <input type="text" name="name" class="form-control" placeholder="e.g. Maize Meal 5kg" required autofocus>
          </div>
          <div class="form-group">
            <label class="form-label">SKU (auto-generated if empty)</label>
            <input type="text" name="sku" class="form-control" placeholder="e.g. MAIZE-001">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Selling Price (LSL)</label>
            <div class="input-group">
              <span class="input-addon">LSL</span>
              <input type="number" name="price" class="form-control" step="0.01" min="0" placeholder="45.00">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Cost Price (LSL)</label>
            <div class="input-group">
              <span class="input-addon">LSL</span>
              <input type="number" name="cost" class="form-control" step="0.01" min="0" placeholder="30.00">
            </div>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Current Stock Qty</label>
            <input type="number" name="stock" class="form-control" min="0" value="50" placeholder="50">
          </div>
          <div class="form-group">
            <label class="form-label">Reorder When Stock Falls Below</label>
            <input type="number" name="threshold" class="form-control" min="1" value="10" placeholder="10">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Category</label>
          <select name="category_id" class="form-control">
            <option value="">— Select category —</option>
            <?php foreach ($categories as $c): ?>
            <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="display:flex;gap:10px;margin-top:4px;">
          <button type="submit" class="btn btn-primary" style="flex:1;">
            <i class="ti ti-plus"></i> Add Product & Continue
          </button>
          <button type="submit" formaction="/khetla/onboarding/index.php" name="action" value="skip_product" class="btn btn-ghost">
            Skip for now
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- ── Step 2: Review & set reorder thresholds ── -->
  <?php elseif ($step === 2): ?>
  <?php $prods = get_products($tenantId); ?>
  <div class="card">
    <div class="card-header">
      <span class="card-title">Step 2 · Reorder Thresholds</span>
      <span class="badge badge-primary">2 of 3</span>
    </div>
    <div class="card-body">
      <p style="color:var(--text-tertiary);font-size:13.5px;margin-bottom:16px;">
        Khetla will alert you when stock drops below these levels. You can adjust these anytime.
      </p>
      <?php if (empty($prods)): ?>
      <div class="info-box mb-2">
        <i class="ti ti-info-circle"></i>
        <div>No products yet. Add products from Inventory to configure thresholds.</div>
      </div>
      <?php else: ?>
      <form action="/khetla/onboarding/save_thresholds.php" method="POST">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div style="display:flex;flex-direction:column;gap:12px;margin-bottom:20px;">
          <?php foreach (array_slice($prods, 0, 8) as $p): ?>
          <div style="display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center;">
            <div>
              <div style="font-weight:600;font-size:13.5px;"><?= e($p['name']) ?></div>
              <div style="font-size:11.5px;color:var(--text-muted);">Current stock: <?= $p['current_stock'] ?> <?= e($p['unit']) ?></div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
              <label style="font-size:12px;color:var(--text-muted);">Alert below:</label>
              <input type="number" name="threshold[<?= $p['id'] ?>]" value="<?= $p['reorder_threshold'] ?>"
                     min="0" class="form-control" style="width:80px;text-align:right;">
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">
          <i class="ti ti-check"></i> Save Thresholds & Continue
        </button>
      </form>
      <?php endif; ?>
      <?php if (empty($prods)): ?>
      <form method="POST" style="margin-top:12px;">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="finish">
        <button type="submit" class="btn btn-ghost w-full">Skip & Go to Dashboard</button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- ── Step 3: Invite Staff ── -->
  <?php elseif ($step === 3): ?>
  <div class="card">
    <div class="card-header">
      <span class="card-title">Step 3 · Invite Staff</span>
      <span class="badge badge-primary">3 of 3</span>
    </div>
    <div class="card-body">
      <p style="color:var(--text-tertiary);font-size:13.5px;margin-bottom:20px;">
        Give shop assistants or suppliers access to Khetla. They'll need to set a password on first login.
      </p>
      <form method="POST">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="invite_staff">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Full Name</label>
            <input type="text" name="staff_name" class="form-control" placeholder="Lerato Mokoena">
          </div>
          <div class="form-group">
            <label class="form-label">Role</label>
            <select name="staff_role" class="form-control">
              <option value="assistant">Shop Assistant</option>
              <option value="supplier">Supplier</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Email Address</label>
            <input type="email" name="staff_email" class="form-control" placeholder="lerato@example.com">
          </div>
          <div class="form-group">
            <label class="form-label">Phone (optional)</label>
            <input type="tel" name="staff_phone" class="form-control" placeholder="+266 5xxx xxxx">
          </div>
        </div>
        <div style="display:flex;gap:10px;">
          <button type="submit" class="btn btn-primary" style="flex:1;">
            <i class="ti ti-user-plus"></i> Invite & Finish
          </button>
          <button type="submit" name="action" value="finish" class="btn btn-ghost">
            Skip — Go to Dashboard
          </button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php layout_close(); ?>
