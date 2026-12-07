<?php
define('APP_JSON_API', true);
require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/../inc/plan-history.php';
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_response(['error' => 'Methode nicht erlaubt.'], 405);
$projectId = (int)($_GET['project_id'] ?? 0);
require_project_access($projectId, (int)$user['id']);
header('Cache-Control: no-store');
db()->beginTransaction();
$snapshot = plan_snapshot($projectId);
$label = plan_label($projectId);
db()->commit();
json_response($snapshot + ['label' => $label]);
