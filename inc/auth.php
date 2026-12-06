<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/portal-sso.php';
start_app_session();
verify_csrf_request(defined('APP_JSON_API'));
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/migrations.php';
function current_user(): ?array {
    ensure_schema();
    if (empty($_SESSION['user_id'])) return null;
    static $user = null;
    if ($user === null) {
        $stmt = db()->prepare('SELECT id, name, email, role FROM users WHERE id = ? AND active = 1');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        if (!$user) unset($_SESSION['user_id']);
    }
    return $user;
}
function require_login(): array {
    $user = current_user();
    if (!$user) {
        if (portal_sso_enabled() && !defined('APP_JSON_API') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $_SESSION['portal_sso_return'] = $_SERVER['REQUEST_URI'] ?? null;
        }
        header('Location: login');
        exit;
    }
    return $user;
}
function require_admin(): array {
    $user = require_login();
    if (($user['role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo 'Zugriff verweigert.';
        exit;
    }
    return $user;
}
function login_user(int $userId): void {
    session_regenerate_id(true);
    unset($_SESSION['csrf_token'], $_SESSION['portal_sso_return'], $_SESSION['portal_pending']['stromplaner']);
    $_SESSION['user_id'] = $userId;
}
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}
