<?php
require_once __DIR__ . '/security.php';
start_app_session();
if (!defined('PORTAL_SAML_CALLBACK')) verify_csrf_request(defined('APP_JSON_API'));
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/local-login.php';
require_once __DIR__ . '/migrations.php';
function current_user(): ?array {
    if(($_SERVER['HTTP_X_PORTAL_SESSION_CHECK']??'')==='1')unset($_SESSION['portal_access_check']);
    ensure_schema();
    if (empty($_SESSION['user_id'])) return null;
    $stmt = db()->prepare('SELECT id, name, email, role, portal_identity, password_hash FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !is_string($_SESSION['credential'] ?? null)
        || !hash_equals(hash('sha256', $user['password_hash']), $_SESSION['credential'])
        || ($_SESSION['expires'] ?? 0) <= time()) {
        unset($_SESSION['user_id'], $_SESSION['credential'], $_SESSION['expires'], $_SESSION['portal_auth'], $_SESSION['portal_service_menu']);
        return null;
    }
    require_once __DIR__.'/portal-sso.php';
    if(!empty(portal_sso_config()['enabled']) && !isset($_SESSION['portal_auth'])) {unset($_SESSION['user_id'],$_SESSION['credential'],$_SESSION['expires']);return null;}
    if (isset($_SESSION['portal_auth'])) {
        require_once __DIR__ . '/portal-sso.php';
        require_once __DIR__ . '/portal-session-access.php';
        $config = portal_sso_config();
        $auth = $_SESSION['portal_auth'];
        if (!is_array($auth) || !portal_sso_enabled($config) || ($auth['connection'] ?? '') !== portal_sso_fingerprint($config)
            || !PortalSessionAccess\sessionAllowed($config, $auth['sub'] ?? null, portal_sso_fingerprint($config), 'portal_sso_request',null,$_SESSION['portal_service_menu']['ticket']??null)) {
            unset($_SESSION['user_id'], $_SESSION['credential'], $_SESSION['expires'], $_SESSION['portal_auth'], $_SESSION['portal_service_menu'], $_SESSION['portal_access_check']);$_SESSION['portal_signed_out']=true;
            return null;
        }
    }
    $_SESSION['expires'] = time() + 7200;
    unset($user['password_hash']);
    return $user;
}
function require_login(): array {
    $user = current_user();
    if(($_SERVER['HTTP_X_PORTAL_SESSION_CHECK']??'')==='1'){header('Cache-Control: no-store');header('Content-Type: application/json');echo json_encode(['active'=>$user!==null,'sso'=>isset($_SESSION['portal_auth'])]);exit;}
    if (!$user) {
        require_once __DIR__.'/saml/SamlSp.php';
        $_SESSION['portal_return_to']=PortalSuiteSaml\SamlSp::returnTarget($_SERVER['REQUEST_URI']??null,'projects');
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
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$userId]);
    $hash = $stmt->fetchColumn();
    if (!is_string($hash)) throw new RuntimeException('Dieses Konto ist nicht aktiv.');
    session_regenerate_id(true);
    unset($_SESSION['portal_signed_out'], $_SESSION['portal_auth'], $_SESSION['portal_access_check'], $_SESSION['csrf_token'], $_SESSION['portal_login_pending'], $_SESSION['portal_service_menu'], $_SESSION['portal_services_return_to'], $_SESSION['portal_services_auto_after']);
    $_SESSION['user_id'] = $userId;
    $_SESSION['credential'] = hash('sha256', $hash);
    $_SESSION['expires'] = time() + 7200;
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
