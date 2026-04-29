<?php
/**
 * Khetla — Login Page
 * NOTE: No session_start() here — auth.php handles it exactly once.
 */
require_once __DIR__ . '/../includes/auth.php';   // starts session safely
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';

// Already authenticated → go home
if (is_logged_in()) {
    header('Location: /khetla/index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        $error = 'Please enter your email address and password.';
    } elseif (auth_login($email, $password)) {
        // Redirect based on user role
        $intended = $_SESSION['intended'] ?? null;
        unset($_SESSION['intended']);
        
        // Route to role-specific dashboard
        if ($_SESSION['user']['role'] === 'supplier') {
            $redirectUrl = $intended ?? '/khetla/supplier/dashboard.php';
        } else {
            $redirectUrl = $intended ?? '/khetla/index.php';
        }
        
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        $error = 'Incorrect email or password. Please try again.';
    }
}

$presets = [
    ['label' => 'Business Owner', 'tag' => 'Owner',     'email' => 'mateboho@khetla.co.ls',          'pw' => 'owner123'],
    ['label' => 'Shop Assistant', 'tag' => 'Assistant',  'email' => 'lerato@khetla.co.ls',             'pw' => 'assist123'],
    ['label' => 'Supplier',       'tag' => 'Supplier',   'email' => 'supplier@maseru-wholesale.co.ls', 'pw' => 'supply123'],
    ['label' => 'Admin',          'tag' => 'Admin',      'email' => 'admin@khetla.co.ls',              'pw' => 'admin123'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In · Khetla Supply Chain</title>
  <meta name="description" content="Sign in to manage your supply chain on Khetla — built for Lesotho SMEs.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="/khetla/assets/css/main.css">
  <style>
    .auth-page {
      min-height: 100vh;
      background: var(--bg);
      background-image:
        radial-gradient(ellipse 60% 40% at 15% 90%, rgba(37,99,235,0.06) 0, transparent 70%),
        radial-gradient(ellipse 50% 35% at 85% 10%, rgba(217,119,6,0.05) 0, transparent 70%);
      display: flex; align-items: center; justify-content: center;
      padding: 24px;
    }
    .login-wrap { width: 100%; max-width: 440px; }

    /* Brand */
    .login-brand {
      display: flex; align-items: center; gap: 12px;
      justify-content: center; margin-bottom: 32px;
    }
    .login-logo-icon {
      width: 44px; height: 44px; background: var(--primary);
      border-radius: var(--radius); display: flex;
      align-items: center; justify-content: center;
      box-shadow: 0 4px 12px rgba(37,99,235,0.3);
    }
    .login-logo-icon svg { width: 24px; height: 24px; }
    .login-brand-text h1 {
      font-size: 22px; font-weight: 800; color: var(--text-primary);
      letter-spacing: -0.5px; margin: 0;
    }
    .login-brand-text p {
      font-size: 12.5px; color: var(--text-muted); margin: 0;
    }

    /* Card */
    .login-card {
      background: var(--surface); border: 1px solid var(--border);
      border-radius: var(--radius-xl); padding: 36px;
      box-shadow: var(--shadow-lg);
    }
    .login-card h2 {
      font-size: 18px; font-weight: 700; color: var(--text-primary);
      letter-spacing: -0.3px; margin-bottom: 4px;
    }
    .login-card .subtitle {
      font-size: 13.5px; color: var(--text-tertiary); margin-bottom: 24px;
    }

    /* Input */
    .input-icon-wrap { position: relative; }
    .input-icon-wrap .field-icon {
      position: absolute; left: 11px; top: 50%; transform: translateY(-50%);
      color: var(--text-muted); font-size: 17px; pointer-events: none;
    }
    .input-icon-wrap .form-control { padding-left: 38px; }

    /* Submit */
    .btn-login {
      width: 100%; padding: 11px; border-radius: var(--radius-sm);
      background: var(--primary); color: white; border: none;
      font-size: 14.5px; font-weight: 600; cursor: pointer;
      font-family: var(--font-body); letter-spacing: -0.1px;
      display: flex; align-items: center; justify-content: center; gap: 8px;
      transition: all var(--t-fast); margin-top: 8px;
    }
    .btn-login:hover {
      background: var(--primary-hover);
      box-shadow: 0 4px 16px rgba(37,99,235,0.35);
      transform: translateY(-1px);
    }
    .btn-login:active { transform: translateY(0); }
    .btn-login i { font-size: 18px; }

    /* Divider */
    .or-line {
      display: flex; align-items: center; gap: 10px; margin: 22px 0 16px;
    }
    .or-line::before, .or-line::after {
      content: ''; flex: 1; height: 1px; background: var(--border);
    }
    .or-line span {
      font-size: 11px; color: var(--text-muted);
      text-transform: uppercase; letter-spacing: 0.1em; white-space: nowrap;
    }

    /* Demo tiles */
    .demo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .demo-tile {
      display: flex; flex-direction: column; align-items: flex-start;
      padding: 10px 12px; border: 1px solid var(--border);
      border-radius: var(--radius-sm); background: var(--surface);
      cursor: pointer; font-family: var(--font-body);
      transition: all var(--t-fast); text-align: left;
    }
    .demo-tile:hover {
      border-color: var(--border-focus);
      box-shadow: 0 0 0 3px var(--primary-light);
    }
    .demo-tile-role {
      font-size: 11px; font-weight: 600; letter-spacing: 0.04em;
      padding: 2px 7px; border-radius: 4px; margin-bottom: 5px;
      background: var(--primary-light); color: var(--primary);
    }
    .demo-tile-name { font-size: 13px; font-weight: 600; color: var(--text-primary); }
    .demo-tile-email { font-size: 11px; color: var(--text-muted); font-family: var(--font-mono); margin-top: 2px; }

    /* Footer */
    .login-footer {
      text-align: center; font-size: 12.5px; color: var(--text-tertiary);
      margin-top: 20px;
    }
    .login-footer a { font-weight: 500; }

    .page-footer {
      text-align: center; font-size: 11.5px; color: var(--text-muted);
      margin-top: 24px;
    }
    .page-footer span { display: inline-flex; align-items: center; gap: 6px; }
  </style>
</head>
<body>
<div class="auth-page">
  <div class="login-wrap">

    <!-- Brand -->
    <div class="login-brand">
      <div class="login-logo-icon">
        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
          <path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z" fill="white" opacity="0.9"/>
          <path d="M9 22V12h6v10" stroke="rgba(37,99,235,0.5)" stroke-width="1.5" stroke-linecap="round"/>
        </svg>
      </div>
      <div class="login-brand-text">
        <h1>Khetla</h1>
        <p>Supply Chain Visibility · Lesotho</p>
      </div>
    </div>

    <!-- Card -->
    <div class="login-card">
      <h2>Welcome back</h2>
      <p class="subtitle">Sign in to your account to continue</p>

      <?php if ($error): ?>
      <div class="alert-banner danger" style="margin-bottom:16px;">
        <i class="ti ti-alert-circle"></i>
        <div class="alert-text"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <?php endif; ?>

      <form method="POST" id="login-form" autocomplete="on">
        <div class="form-group">
          <label class="form-label" for="email">Email address</label>
          <div class="input-icon-wrap">
            <i class="ti ti-mail field-icon"></i>
            <input type="email" id="email" name="email" class="form-control"
                   placeholder="you@example.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                   required autofocus autocomplete="username"
                   style="height:44px;">
          </div>
        </div>
        <div class="form-group">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
            <label class="form-label" for="password" style="margin:0;">Password</label>
            <a href="/khetla/auth/forgot.php" style="font-size:12px;color:var(--text-muted);">Forgot password?</a>
          </div>
          <div class="input-icon-wrap">
            <i class="ti ti-lock field-icon"></i>
            <input type="password" id="password" name="password" class="form-control"
                   placeholder="Enter your password"
                   required autocomplete="current-password"
                   style="height:44px;">
          </div>
        </div>
        <button type="submit" class="btn-login" id="login-btn">
          <i class="ti ti-login"></i> Sign In
        </button>
      </form>

      <!-- Demo Access -->
      <div class="or-line"><span>Demo Quick Access</span></div>
      <div class="demo-grid">
        <?php foreach ($presets as $p): ?>
        <button type="button" class="demo-tile"
                onclick="quickLogin(<?= htmlspecialchars(json_encode($p['email']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($p['pw']), ENT_QUOTES) ?>)">
          <span class="demo-tile-role"><?= $p['tag'] ?></span>
          <span class="demo-tile-name"><?= $p['label'] ?></span>
          <span class="demo-tile-email"><?= htmlspecialchars($p['email'], ENT_QUOTES) ?></span>
        </button>
        <?php endforeach; ?>
      </div>

      <p class="login-footer">
        No account? <a href="/khetla/auth/register.php">Register your business</a>
      </p>
    </div>

    <p class="page-footer">
      <span>
        &copy; <?= date('Y') ?> Khetla &nbsp;&middot;&nbsp;
        Built for Lesotho SMEs &nbsp;&middot;&nbsp; 🇱🇸
      </span>
    </p>
  </div>
</div>

<script>
function quickLogin(email, pw) {
  document.getElementById('email').value    = email;
  document.getElementById('password').value = pw;
  document.getElementById('login-btn').click();
}
</script>
</body>
</html>
