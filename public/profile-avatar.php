<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/portal-sso.php';
require_once __DIR__ . '/../app/profile-avatar.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

$user = current_user();
if (!$user || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(404);
    exit;
}

$config = portal_sso_config();
$portalSession = portal_sso_authenticated_session($config);
session_write_close();
if ($portalSession) {
    header('Cache-Control: private, max-age=60');
    header('Vary: Cookie');
}

try {
    if ($portalSession) {
        $reply = portal_sso_request($config, 'avatar', ['sub' => $portalSession['subject'], 'ticket' => $portalSession['ticket']]);
        if (($reply['issuer'] ?? null) !== $config['portal_url'] || ($reply['client_id'] ?? null) !== $config['client_id']
            || ($reply['sub'] ?? null) !== $portalSession['subject']) {
            http_response_code(404);
            exit;
        }
        $avatar = $reply['avatar'] ?? [];
        $mime = $avatar['type'] ?? null;
        $data = $avatar['data'] ?? null;
        $limit = 5 * 1024 * 1024;
    } elseif ($user['portal_identity'] === null) {
        $stmt = db()->prepare('SELECT mime, image_data FROM user_avatars WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        $avatar = $stmt->fetch();
        $mime = $avatar['mime'] ?? null;
        $data = $avatar['image_data'] ?? null;
        $limit = 2 * 1024 * 1024;
    } else {
        http_response_code(404);
        exit;
    }

    $bytes = is_string($data) ? base64_decode($data, true) : false;
    if (is_string($mime) && $bytes !== false && profile_avatar_valid_image($bytes, $mime, $limit)) {
        header('Content-Type: ' . $mime);
        echo $bytes;
        exit;
    }
} catch (Throwable $exception) {
    // The initials remain visible while the image is unavailable.
}
http_response_code(404);
