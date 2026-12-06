<?php
require_once __DIR__ . '/inc/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
$destination = portal_sso_enabled() ? 'login?local=1' : 'login';
logout_user();
header('Location: ' . $destination, true, 303);
exit;
