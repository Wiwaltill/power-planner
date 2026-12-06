<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

if (portal_sso_enabled()) {
    try {
        $logo = portal_sso_request(portal_sso_config(), 'logo');
        $bytes = base64_decode($logo['content'] ?? '', true);
        $type = $logo['type'] ?? null;
        if ($bytes && in_array($type, ['image/png', 'image/jpeg', 'image/webp'], true)
            && (@getimagesizefromstring($bytes)['mime'] ?? null) === $type) {
            header('Content-Type: ' . $type);
            echo $bytes;
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Stromplaner Portal-Logo: ' . get_class($exception));
    }
}

http_response_code(404);
