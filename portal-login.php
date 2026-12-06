<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/portal-sso.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
if (current_user()) {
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
        ];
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
    $subject = $identity['sub'] ?? null;
    if (($identity['iss'] ?? null) !== $config['portal_url'] || !is_string($subject)) {
        throw new DomainException('Die Portalidentität konnte nicht bestätigt werden.');
    }
    $account = $config['accounts'][$subject] ?? [];
    $id = $account['id'] ?? null;
    $stmt = db()->prepare('SELECT id FROM users WHERE id = ? AND email = ? AND active = 1');
    $stmt->execute([$id, $account['email'] ?? null]);
    if (!$stmt->fetchColumn()) {
        throw new DomainException('Für dieses Portal-Konto ist kein aktives Stromplaner-Konto zugeordnet.');
    }
    login_user((int)$id);
    header('Location: projects', true, 303);
    exit;
} catch (DomainException $exception) {
    $_SESSION['portal_login_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    error_log('Stromplaner: Portalanmeldung fehlgeschlagen.');
    $_SESSION['portal_login_error'] = 'Die Portalanmeldung ist derzeit nicht verfügbar.';
}
header('Location: login?local=1', true, 303);
