<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';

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
    $sso = require PORTAL_SSO_CONFIG;
    if (!is_array($sso) || ($sso['app'] ?? null) !== 'stromplaner'
        || !is_string($sso['portal_path'] ?? null) || !str_starts_with($sso['portal_path'], '/')
        || !is_array($sso['accounts'] ?? null)) {
        throw new RuntimeException('Ungültige Portal-Konfiguration.');
    }

    $portal = rtrim($sso['portal_path'], '/');
    if (!is_readable($portal . '/src/local.php') || !is_readable($portal . '/config.local.php')
        || !is_file($portal . '/portal.sqlite')) {
        throw new RuntimeException('Die private Portalinstallation ist nicht verfügbar.');
    }

    require_once $portal . '/src/local.php';
    if (isset($_GET['error']) || (isset($_GET['code']) !== isset($_GET['state']))) {
        throw new DomainException('Die Portalanmeldung konnte nicht bestätigt werden. Bitte starte sie erneut.');
    }

    $userId = ProductionPortal\linkedUserId($sso);
    $stmt = db()->prepare('SELECT id FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$userId]);
    if (!$stmt->fetchColumn()) {
        throw new DomainException('Das verknüpfte Stromplaner-Konto ist nicht aktiv.');
    }

    $destination = ProductionPortal\takeReturnPath($sso) ?? 'projects';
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
header('Location: login', true, 303);
