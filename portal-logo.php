<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

if (portal_sso_enabled()) {
    try {
        $db = portal_sso_database(portal_sso_config());
        $logo = $db->query('SELECT logo, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if (!empty($logo['logo']) && in_array($logo['logo_type'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
            header('Content-Type: ' . $logo['logo_type']);
            echo $logo['logo'];
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Stromplaner Portal-Logo: ' . get_class($exception));
    }
}

http_response_code(404);
