<?php
header('X-Robots-Tag: noindex, nofollow');
define('APP_JSON_API', true);
require_once __DIR__ . '/../../app/auth.php';
require_once __DIR__ . '/../../app/helpers.php';
require_once __DIR__ . '/../../app/plan-setup.php';
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_response(['error' => 'Methode nicht erlaubt.'], 405);
$projectId = (int)($_GET['project_id'] ?? 0);
require_project_access($projectId, (int)$user['id']);
header('Cache-Control: no-store');
db()->beginTransaction();
$snapshot = plan_snapshot($projectId);
db()->commit();
json_response($snapshot);
