<?php
/**
 * Khetla — Password Reset (with token)
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Ensure table exists
db()->exec("CREATE TABLE IF NOT EXISTS password_resets (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email      VARCHAR(120) NOT NULL,
    token      VARCHAR(64)  NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at    DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),
    INDEX idx_email (email)
)");

$token  = trim($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
$done   = false;

// Validate token
$resetRow = null;
if ($token) {
    $stmt = db()->prepare("SELECT * FROM password_resets WHERE token = ? AND used_at IS NULL AND expires_at > NOW()");
    $stmt->execute([$token]);
    $resetRow = $stmt->fetch();
}

if (!$token || !$resetRow) {
    $errors[] = 'This reset link is invalid or has expired. Please <a href="/khetla/auth/forgot.php">request a new one</a>.';
}

if (empty($errors) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password  = $_POST['password']  ?? '';
    $password2 = $_POST['password2'] ?? '';
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    } elseif ($password !== $password2) {
        $errors[] = 'Passwords do not match.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare("UPDATE users SET password = ? WHERE email = ?")->execute([$hash, $resetRow['email']]);
        db()->prepare("UPDATE password_resets SET used_at = NOW() WHERE token = ?")->execute([$token]);
        $done = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset Password · Khetla</title>
  <link rel="stylesheet" href="/khetla/assets/css/main.css">
  <script>(function(){const t=localStorage.getItem('khetla-theme')||'light';document.documentElement.setAttribute('data-theme',t)})();</script>
</head>
<body>
<div style="min-height:100vh;background:var(--bg);display:flex;align-items:center;justify-content:center;padding:24px;">
  <div style="width:100%;max-width:420px;">
    <div style="text-align:center;margin-bottom:32px;">
      <div style="width:48px;height:48px;background:var(--primary);border-radius:12px;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
        <i class="ti ti-lock" style="color:white;font-size:24px;"></i>
      </div>
      <h1 style="font-size:22px;font-weight:800;color:var(--text-primary);margin:0;">Choose New Password</h1>
    </div>

    <div class="card" style="padding:32px;">
      <?php if ($done): ?>
        <div class="alert-banner success mb-2">
          <i class="ti ti-circle-check"></i>
          <div class="alert-text">Password updated successfully!</div>
        </div>
        <a href="/khetla/auth/login.php" class="btn btn-primary w-full" style="justify-content:center;">
          <i class="ti ti-login"></i> Sign In Now
        </a>
      <?php else: ?>
        <?php foreach ($errors as $err): ?>
        <div class="alert-banner danger mb-2">
          <i class="ti ti-alert-circle"></i>
          <div class="alert-text"><?= $err ?></div>
        </div>
        <?php endforeach; ?>
        <?php if ($resetRow): ?>
        <form method="POST">
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="text" class="form-control" value="<?= e($resetRow['email']) ?>" disabled
                   style="background:var(--surface-3);color:var(--text-muted);">
          </div>
          <div class="form-group">
            <label class="form-label">New Password</label>
            <input type="password" name="password" class="form-control"
                   placeholder="Min. 6 characters" required minlength="6" autofocus>
          </div>
          <div class="form-group">
            <label class="form-label">Confirm Password</label>
            <input type="password" name="password2" class="form-control"
                   placeholder="Repeat password" required>
          </div>
          <button type="submit" class="btn btn-primary w-full" style="justify-content:center;">
            <i class="ti ti-check"></i> Update Password
          </button>
        </form>
        <?php endif; ?>
        <p style="text-align:center;margin-top:16px;font-size:13px;color:var(--text-muted);">
          <a href="/khetla/auth/forgot.php">Request new reset link</a>
        </p>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
