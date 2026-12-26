<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../app/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
logout_user();
start_app_session();
session_regenerate_id(true);
$_SESSION=['portal_signed_out'=>true];
header('Location: login', true, 303);
exit;
