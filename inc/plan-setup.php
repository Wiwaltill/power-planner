<?php
/** Serialize plan edits and setup checks on the project row. */
function plan_lock(int $projectId): void {
    db()->beginTransaction();
    $stmt = db()->prepare('SELECT id FROM projects WHERE id = ? FOR UPDATE');
    $stmt->execute([$projectId]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Projekt nicht gefunden.');
}
function plan_snapshot(int $projectId): array {
    $stmt = db()->prepare('SELECT name, client, technician FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $meta = $stmt->fetch();
    $stmt = db()->prepare('SELECT id, name, amp_limit FROM circuits WHERE project_id = ? ORDER BY id');
    $stmt->execute([$projectId]);
    $circuits = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT id, circuit_id, device_id, name, brand, category, connector, quantity, phase, power_w, voltage_v, remarks FROM plan_items WHERE project_id = ? ORDER BY id');
    $stmt->execute([$projectId]);
    return ['project' => $meta, 'circuits' => $circuits, 'items' => $stmt->fetchAll()];
}
function plan_item_signature(array $item, array $circuit): string {
    return hash('sha256', json_encode([$item['name'], $item['brand'], $item['quantity'], $item['phase'], $item['power_w'], $item['voltage_v'], $item['remarks'], $item['circuit_id'], $circuit['name'], $circuit['amp_limit']], JSON_THROW_ON_ERROR));
}

function setup_plan_begin(int $projectId, array $user): void {
    plan_lock($projectId);
    require_project_access($projectId, (int)$user['id'], 'edit');
}
function setup_plan_commit(int $projectId): void {
    $plan = plan_snapshot($projectId);
    $circuits = array_column($plan['circuits'], null, 'id');
    $items = array_column($plan['items'], null, 'id');
    $checks = db()->prepare('SELECT sc.item_id, sc.signature FROM plan_setup_checks sc JOIN plan_items i ON i.id = sc.item_id WHERE i.project_id = ?');
    $checks->execute([$projectId]);
    $remove = db()->prepare('DELETE FROM plan_setup_checks WHERE item_id = ?');
    foreach ($checks->fetchAll() as $check) {
        $item = $items[$check['item_id']];
        if (!hash_equals($check['signature'], plan_item_signature($item, $circuits[$item['circuit_id']]))) $remove->execute([$check['item_id']]);
    }
    db()->commit();
}
