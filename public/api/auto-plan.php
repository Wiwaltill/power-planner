<?php
header('X-Robots-Tag: noindex, nofollow');
define('APP_JSON_API', true);
require_once __DIR__ . '/../../app/auth.php';
require_once __DIR__ . '/../../app/helpers.php';
require_once __DIR__ . '/../../app/plan-setup.php';
require_once __DIR__ . '/../../app/auto-planner.php';
if (!current_user()) json_response(['error' => 'Bitte erneut anmelden.'], 401);
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(['error' => 'Methode nicht erlaubt.'], 405);
$projectId = (int)($_GET['project_id'] ?? 0);
require_project_access($projectId, (int)$user['id'], 'edit');
$data = request_json();
$action = $data['action'] ?? 'preview';
if (!in_array($action, ['preview', 'apply'], true)) json_response(['error' => 'Ungültige Aktion.'], 422);
try {
    setup_plan_begin($projectId, $user);
    $stmt = db()->prepare('SELECT id, name, amp_limit FROM circuits WHERE project_id = ? AND id = ?');
    $stmt->execute([$projectId, (int)($data['circuit_id'] ?? 0)]);
    $circuit = $stmt->fetch();
    if (!$circuit) throw new InvalidArgumentException('Stromkreis nicht gefunden.');
    $stmt = db()->prepare('SELECT * FROM plan_items WHERE project_id = ? AND circuit_id = ? ORDER BY id');
    $stmt->execute([$projectId, $circuit['id']]); $items = $stmt->fetchAll();
    $fingerprint = auto_plan_fingerprint($circuit, $items);
    if ($action === 'apply' && !hash_equals($fingerprint, (string)($data['fingerprint'] ?? ''))) {
        db()->rollBack();
        json_response(['error' => 'Der Stromkreis wurde inzwischen geändert. Bitte eine neue Vorschau erstellen.'], 409);
    }
    $result = auto_plan($items, (float)$circuit['amp_limit']);
    if ($action === 'apply') {
        if ($result['overloaded']) throw new InvalidArgumentException('Es wurde keine Verteilung innerhalb der Stromgrenze gefunden. Bitte die Last auf weitere Stromkreise aufteilen.');
        auto_plan_apply(db(), $projectId, (int)$circuit['id'], $result);
        setup_plan_commit($projectId);
    } else {
        db()->commit();
    }
    unset($result['groups']);
    json_response(['ok' => true, 'fingerprint' => $fingerprint, 'circuit' => $circuit] + $result);
} catch (Throwable $exception) {
    if (db()->inTransaction()) db()->rollBack();
    $validation = $exception instanceof InvalidArgumentException;
    json_response(['error' => $validation ? $exception->getMessage() : 'Die automatische Planung konnte nicht gespeichert werden. Bitte erneut versuchen.'], $validation ? 422 : 500);
}
