<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $phone    = trim($_POST['phone']    ?? '');
    $business = trim($_POST['business'] ?? '');
    $role     = 'owner'; // default

    if (!$name)     $errors[] = 'Business owner name is required.';
    if (!$email)    $errors[] = 'Email address is required.';
    if (!$password || strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if (!$business) $errors[] = 'Business name is required.';

    if (empty($errors)) {
        try {
            $db = db();
            // Check duplicate
            $chk = $db->prepare("SELECT id FROM users WHERE email = ?");
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $errors[] = 'An account with that email already exists.';
            } else {
                // Create tenant
                $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $business)) . '-' . substr(uniqid(), -4);
                $db->prepare("INSERT INTO tenants (name, slug, owner_email) VALUES (?,?,?)")
                   ->execute([$business, $slug, $email]);
                $tenantId = $db->lastInsertId();

                // Create user
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $db->prepare("INSERT INTO users (tenant_id, name, email, password, role, phone) VALUES (?,?,?,?,?,?)")
                   ->execute([$tenantId, $name, $email, $hash, $role, $phone]);

                // Auto-login + redirect to onboarding
                auth_login($email, $password);
                $_SESSION['onboarding_step'] = 1;
                header('Location: /khetla/onboarding/index.php?step=1'); exit;
            }
        } catch (Exception $e) {
            $errors[] = 'Registration failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Register — Khetla</title>
  <link rel="stylesheet" href="/khetla/assets/css/main.css">
</head>
<body>
<div class="auth-bg">
  <div class="auth-card" style="max-width:480px;">
    <div class="auth-logo">
      <div class="logo-icon" style="width:52px;height:52px;font-size:1.4rem;border-radius:12px;background:linear-gradient(135deg,var(--primary),var(--primary-light));display:flex;align-items:center;justify-content:center;margin:0 auto .75rem;">🇱🇸</div>
      <h1 style="font-family:var(--font-display);font-size:1.6rem;font-weight:800;">Join Khetla</h1>
      <p style="color:var(--text-muted);font-size:.85rem;">Register your SME on Lesotho's supply chain platform</p>
    </div>

    <?php foreach ($errors as $err): ?>
    <div class="alert-banner danger mb-1 animate-slide">
      <span class="alert-icon">❌</span>
      <div class="alert-text"><?= e($err) ?></div>
    </div>
    <?php endforeach; ?>

    <form method="POST">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="name">Your Full Name</label>
          <input type="text" id="name" name="name" class="form-control" placeholder="Mateboho Mokhethi"
                 value="<?= e($_POST['name'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="phone">Phone Number</label>
          <input type="tel" id="phone" name="phone" class="form-control" placeholder="+266 5xxx xxxx"
                 value="<?= e($_POST['phone'] ?? '') ?>">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="business">Business / Shop Name</label>
        <input type="text" id="business" name="business" class="form-control" placeholder="Mateboho General Store"
               value="<?= e($_POST['business'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="reg-email">Email Address</label>
        <input type="email" id="reg-email" name="email" class="form-control" placeholder="you@example.com"
               value="<?= e($_POST['email'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="reg-password">Password</label>
        <input type="password" id="reg-password" name="password" class="form-control"
               placeholder="Min. 6 characters" required minlength="6">
        <div class="form-hint">Use a strong password. This protects your business data.</div>
      </div>
      <button type="submit" class="btn btn-accent" style="width:100%;justify-content:center;padding:.8rem;color:var(--bg);font-weight:700;">
        🚀 Create My Account
      </button>
    </form>

    <p class="auth-footer">Already registered? <a href="/khetla/auth/login.php">Sign in</a></p>
  </div>
</div>
</body>
</html>
