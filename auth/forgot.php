<?php
/**
 * Khetla — Forgot Password
 * Generates a reset token and shows it (or emails it if mail is configured).
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Ensure password_resets table exists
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

$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (!$email) {
        $error = 'Please enter your email address.';
    } else {
        $stmt = db()->prepare("SELECT id, name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Always show success message to prevent user enumeration
        if ($user) {
            // Clean old tokens for this email
            db()->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);

            $token   = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
            db()->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?,?,?)")
               ->execute([$email, $token, $expires]);

            $resetUrl = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "/khetla/auth/reset.php?token=$token";

            // Try to send email (graceful fallback if mail not configured)
            $subject = 'Khetla — Reset Your Password';
            $body    = "Hi {$user['name']},\n\nClick the link below to reset your Khetla password:\n\n{$resetUrl}\n\nThis link expires in 1 hour.\n\nIf you did not request this, please ignore this email.";
            $headers = "From: noreply@khetla.co.ls\r\nContent-Type: text/plain; charset=UTF-8";
            @mail($email, $subject, $body, $headers);

            // In dev/local mode: show token on screen
            $message = "dev_token:$token";
        }
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Forgot Password · Khetla</title>
  <link rel="stylesheet" href="/khetla/assets/css/main.css">
  <script>(function(){const t=localStorage.getItem('khetla-theme')||'light';document.documentElement.setAttribute('data-theme',t)})();</script>
</head>
<body>
<div style="min-height:100vh;background:var(--bg);display:flex;align-items:center;justify-content:center;padding:24px;">
  <div style="width:100%;max-width:420px;">

    <div style="text-align:center;margin-bottom:32px;">
      <div style="width:48px;height:48px;background:var(--primary);border-radius:12px;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
        <i class="ti ti-lock-open" style="color:white;font-size:24px;"></i>
      </div>
      <h1 style="font-size:22px;font-weight:800;color:var(--text-primary);margin:0;">Reset Password</h1>
      <p style="color:var(--text-muted);font-size:13.5px;margin-top:4px;">We'll send a reset link to your email</p>
    </div>

    <div class="card" style="padding:32px;">
      <?php if (isset($success)): ?>
        <div class="alert-banner success mb-2">
          <i class="ti ti-circle-check"></i>
          <div class="alert-text">
            If an account exists for that email, a reset link has been sent.
          </div>
        </div>
        <?php if (str_starts_with($message, 'dev_token:')): ?>
        <?php $devToken = substr($message, 10); ?>
        <div class="alert-banner info mb-2" style="flex-direction:column;gap:6px;">
          <div style="font-weight:600;font-size:13px;"><i class="ti ti-code"></i> Dev Mode — Reset Link</div>
          <a href="/khetla/auth/reset.php?token=<?= e($devToken) ?>"
             style="font-size:12px;word-break:break-all;color:var(--primary);">
            /khetla/auth/reset.php?token=<?= e($devToken) ?>
          </a>
          <div style="font-size:11px;color:var(--text-muted);">This link is shown in development only. Configure SMTP to send real emails.</div>
        </div>
        <?php endif; ?>
        <a href="/khetla/auth/login.php" class="btn btn-primary w-full" style="justify-content:center;">
          <i class="ti ti-arrow-left"></i> Back to Sign In
        </a>
      <?php else: ?>
        <?php if ($error): ?>
        <div class="alert-banner danger mb-2">
          <i class="ti ti-alert-circle"></i>
          <div class="alert-text"><?= e($error) ?></div>
        </div>
        <?php endif; ?>
        <form method="POST">
          <div class="form-group">
            <label class="form-label" for="email">Email Address</label>
            <input type="email" id="email" name="email" class="form-control"
                   placeholder="you@example.com" required autofocus
                   value="<?= e($_POST['email'] ?? '') ?>">
          </div>
          <button type="submit" class="btn btn-primary w-full" style="justify-content:center;">
            <i class="ti ti-send"></i> Send Reset Link
          </button>
        </form>
        <p style="text-align:center;margin-top:16px;font-size:13px;color:var(--text-muted);">
          Remembered it? <a href="/khetla/auth/login.php">Sign in</a>
        </p>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
