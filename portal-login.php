<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/portal-sso.php';
require_once __DIR__ . '/inc/portal-users.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
$existingUser = current_user();
$serviceRefresh = $existingUser && (isset($_GET['refresh_services']) || !empty($_SESSION['portal_login_pending']['user_id']));
if ($existingUser && !$serviceRefresh) {
    header('Location: projects', true, 303);
    exit;
}
$config = portal_sso_config();
if (!portal_sso_enabled($config)) {
    header('Location: login?local=1', true, 303);
    exit;
}

try {
    if (!isset($_GET['code']) && !isset($_GET['state']) && !isset($_GET['error'])) {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['portal_login_pending'] = [
            'state' => $state,
            'verifier' => $verifier,
            'expires' => time() + 600,
            'connection' => portal_sso_fingerprint($config),
            'user_id' => $serviceRefresh ? (int)$existingUser['id'] : null,
            'return_to' => $serviceRefresh ? portal_services_return_url($_SESSION['portal_services_return_to'] ?? '/projects') : 'projects',
        ];
        unset($_SESSION['portal_services_return_to']);
        $_SESSION['portal_services_auto_after'] = time() + 600;
        $query = http_build_query([
            'client_id' => $config['client_id'],
            'state' => $state,
            'challenge' => hash('sha256', $verifier),
        ], '', '&', PHP_QUERY_RFC3986);
        header('Location: ' . $config['portal_url'] . '?' . $query, true, 303);
        exit;
    }

    $pending = $_SESSION['portal_login_pending'] ?? null;
    unset($_SESSION['portal_login_pending']);
    $state = $_GET['state'] ?? null;
    $code = $_GET['code'] ?? null;
    if (!$pending || $pending['expires'] <= time()
        || !hash_equals($pending['connection'], portal_sso_fingerprint($config))
        || !portal_sso_token($state) || !hash_equals($pending['state'], $state) || !portal_sso_token($code)) {
        throw new DomainException('Die Portalanmeldung ist abgelaufen oder ungültig. Bitte starte sie erneut.');
    }

    $identity = portal_sso_request($config, 'exchange', ['code' => $code, 'verifier' => $pending['verifier']]);
    $localId = portal_local_user($config, $identity);
    if (!empty($pending['user_id']) && (!$existingUser || (int)$existingUser['id'] !== (int)$pending['user_id'] || $localId !== (int)$pending['user_id'])) {
        throw new DomainException('Bitte den Dienste-Zugang mit demselben Portalkonto erneuern.');
    }
    login_user($localId);
    $_SESSION['portal_auth'] = ['connection'=>portal_sso_fingerprint($config), 'sub'=>$identity['sub']];
    $_SESSION['portal_services_auto_after'] = time() + 600;
    $services = portal_services_identity($config, $identity);
    if ($services !== null) $_SESSION['portal_service_menu'] = $services;
    header('Location: ' . ($pending['return_to'] ?? 'projects'), true, 303);
    exit;
} catch (DomainException $exception) {
    $_SESSION['portal_login_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    error_log('Stromplaner: Portalanmeldung fehlgeschlagen.');
    $_SESSION['portal_login_error'] = 'Die Portalanmeldung ist derzeit nicht verfügbar.';
}
header('Location: ' . ($serviceRefresh ? ($pending['return_to'] ?? 'projects') : 'login?local=1'), true, 303);
