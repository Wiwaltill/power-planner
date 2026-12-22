<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/inc/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
logout_user();
header('Location: login?local=1', true, 303);
exit;
