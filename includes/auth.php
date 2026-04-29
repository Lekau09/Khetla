<?php
/**
 * Khetla — Auth Bootstrap
 * Call this ONCE at the top of every PHP page (before any output).
 * It safely starts the session and provides auth helpers.
 */

// ── Idempotent session start ───────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/khetla',
        'secure'   => false,          // change to true when on HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', 1);
    session_start();
}

require_once __DIR__ . '/db.php';

// ── Login / Logout ─────────────────────────────────────────────────
function auth_login(string $email, string $password): bool {
    $stmt = db()->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        // Regenerate session ID to prevent fixation
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id'        => $user['id'],
            'tenant_id' => $user['tenant_id'],
            'name'      => $user['name'],
            'email'     => $user['email'],
            'role'      => $user['role'],
            'phone'     => $user['phone'] ?? '',
            'lang'      => $user['lang']  ?? 'en',
        ];
        return true;
    }
    return false;
}

function auth_logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    header('Location: /khetla/auth/login.php');
    exit;
}

// ── Guards ────────────────────────────────────────────────────────
function auth_required(array $allowedRoles = []): array {
    if (empty($_SESSION['user'])) {
        // Store intended URL for redirect-after-login
        $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? '/khetla/';
        header('Location: /khetla/auth/login.php');
        exit;
    }
    if (!empty($allowedRoles) && !in_array($_SESSION['user']['role'], $allowedRoles)) {
        // Don't redirect back to index.php (causes loop) — log out and go to login with error
        auth_logout();
        exit;
    }
    return $_SESSION['user'];
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function current_tenant(): int {
    return (int)($_SESSION['user']['tenant_id'] ?? 0);
}

function is_role(string ...$roles): bool {
    $user = current_user();
    return $user && in_array($user['role'], $roles);
}

function is_logged_in(): bool {
    return !empty($_SESSION['user']);
}

// ── Lang ──────────────────────────────────────────────────────────
function user_lang(): string {
    return $_SESSION['user']['lang'] ?? ($_SESSION['lang'] ?? 'en');
}

function set_lang(string $lang): void {
    $_SESSION['lang'] = $lang;
    if (!empty($_SESSION['user'])) {
        $_SESSION['user']['lang'] = $lang;
        try {
            db()->prepare("UPDATE users SET lang = ? WHERE id = ?")
               ->execute([$lang, $_SESSION['user']['id']]);
        } catch (\Exception $e) {}
    }
}
