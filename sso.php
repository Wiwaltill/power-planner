<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/portal-sso-web.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
if (!portal_sso_enabled()) {
    header('Location: login', true, 303);
    exit;
}
if (current_user()) {
    header('Location: projects', true, 303);
    exit;
}

try {
    $sso = portal_sso_config();
    if (isset($_GET['error']) || (isset($_GET['code']) !== isset($_GET['state']))) {
        throw new DomainException('Die Portalanmeldung konnte nicht bestätigt werden. Bitte starte sie erneut.');
    }

    if (isset($sso['portal_url'])) {
        $userId = portal_sso_web_user($sso);
        $destination = portal_sso_web_destination();
    } else {
        require_once $sso['portal_path'] . '/src/local.php';
        $userId = ProductionPortal\linkedUserId($sso);
        $destination = ProductionPortal\takeReturnPath($sso) ?? 'projects';
    }
    $stmt = db()->prepare('SELECT id FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$userId]);
    if (!$stmt->fetchColumn()) {
        throw new DomainException('Das verknüpfte Stromplaner-Konto ist nicht aktiv.');
    }

    login_user($userId);
    header('Location: ' . $destination, true, 303);
    exit;
} catch (DomainException $exception) {
    $_SESSION['portal_sso_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    error_log('Stromplaner SSO: ' . get_class($exception));
    $_SESSION['portal_sso_error'] = 'Die Portalanmeldung ist derzeit nicht verfügbar.';
}

unset($_SESSION['portal_pending']['stromplaner']);
header('Location: login?local=1', true, 303);
