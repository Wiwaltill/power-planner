<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../app/auth.php';
header('Location: ' . (current_user() ? 'projects' : 'login'));
exit;
