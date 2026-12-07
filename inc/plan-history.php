<?php
/** All plan mutations lock the project row, so snapshots and approvals are serialized. */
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
    $stmt = db()->prepare('SELECT id, circuit_id, device_id, name, brand, category, quantity, phase, power_w, voltage_v, remarks FROM plan_items WHERE project_id = ? ORDER BY id');
    $stmt->execute([$projectId]);
    return ['project' => $meta, 'circuits' => $circuits, 'items' => $stmt->fetchAll()];
}
function plan_latest(int $projectId): ?array {
    $stmt = db()->prepare('SELECT * FROM plan_revisions WHERE project_id = ? ORDER BY revision_no DESC LIMIT 1');
    $stmt->execute([$projectId]);
    return $stmt->fetch() ?: null;
}
function plan_record(int $projectId, array $user, string $summary): array {
    $plan = plan_snapshot($projectId);
    $snapshot = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $last = plan_latest($projectId);
    if ($last && $last['snapshot'] === $snapshot) return $last;
    $circuits = array_column($plan['circuits'], null, 'id');
    $items = array_column($plan['items'], null, 'id');
    $checks = db()->prepare('SELECT sc.item_id, sc.signature FROM plan_setup_checks sc JOIN plan_items i ON i.id = sc.item_id WHERE i.project_id = ?');
    $checks->execute([$projectId]);
    $remove = db()->prepare('DELETE FROM plan_setup_checks WHERE item_id = ?');
    foreach ($checks->fetchAll() as $check) {
        $item = $items[$check['item_id']];
        if (!hash_equals($check['signature'], plan_item_signature($item, $circuits[$item['circuit_id']]))) $remove->execute([$check['item_id']]);
    }
    $number = $last ? (int)$last['revision_no'] + 1 : 1;
    $stmt = db()->prepare('INSERT INTO plan_revisions (project_id, revision_no, actor_name, summary, snapshot) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$projectId, $number, $user['name'], $summary, $snapshot]);
    return plan_latest($projectId);
}
function plan_change_begin(int $projectId, array $user, string $level = 'edit'): void {
    plan_lock($projectId);
    require_project_access($projectId, (int)$user['id'], $level);
    plan_record($projectId, $user, 'Ausgangsstand');
}
function plan_change_commit(int $projectId, array $user, string $summary): void {
    plan_record($projectId, $user, $summary);
    db()->commit();
}
function plan_state_label(string $state): string {
    return ['draft' => 'Entwurf', 'review' => 'Zur Prüfung', 'approved' => 'Freigegeben'][$state] ?? 'Entwurf';
}
function plan_label(int $projectId): string {
    $revision = plan_latest($projectId);
    return $revision ? 'Planstand ' . $revision['revision_no'] . ' · ' . plan_state_label($revision['state']) : 'Entwurf · noch kein Planstand';
}
function plan_item_signature(array $item, array $circuit): string {
    return hash('sha256', json_encode([$item['name'], $item['brand'], $item['quantity'], $item['phase'], $item['power_w'], $item['voltage_v'], $item['remarks'], $item['circuit_id'], $circuit['name'], $circuit['amp_limit']], JSON_THROW_ON_ERROR));
}

/** Caller must hold the project lock and commit or roll back the transaction. */
function plan_revision_action(int $projectId, array $user, array $project, int $revisionId, string $action, int $expectedLatest): void {
    if (!project_can_edit($project)) throw new RuntimeException("Keine Bearbeitungsrechte.");
    $existing = plan_latest($projectId);
    $latest = plan_record($projectId, $user, 'Ausgangsstand');
    if (!$existing && $action === 'submit' && $revisionId === 0 && $expectedLatest === 0) {
        $revisionId = (int)$latest['id'];
        $expectedLatest = $revisionId;
    }
    $stmt = db()->prepare('SELECT * FROM plan_revisions WHERE id = ? AND project_id = ?');
    $stmt->execute([$revisionId, $projectId]);
    $revision = $stmt->fetch();
    if (!$revision) throw new RuntimeException('Planstand nicht gefunden. Bitte neu laden.');
    if ($expectedLatest !== (int)$latest['id']) throw new RuntimeException('Es gibt einen neueren Planstand. Bitte neu laden.');
    if ($action === 'restore') {
        if (!project_can_manage($project)) throw new RuntimeException('Wiederherstellen erfordert Verwaltungsrechte.');
        $snapshot = json_decode($revision['snapshot'], true, 512, JSON_THROW_ON_ERROR);
        db()->prepare('DELETE FROM plan_items WHERE project_id = ?')->execute([$projectId]);
        db()->prepare('DELETE FROM circuits WHERE project_id = ?')->execute([$projectId]);
        $mapping = [];
        foreach ($snapshot['circuits'] as $circuit) {
            db()->prepare('INSERT INTO circuits (project_id, name, amp_limit) VALUES (?, ?, ?)')->execute([$projectId, $circuit['name'], $circuit['amp_limit']]);
            $mapping[$circuit['id']] = (int)db()->lastInsertId();
        }
        foreach ($snapshot['items'] as $item) {
            // Device library entries may have been deleted since this snapshot.
            db()->prepare('INSERT INTO plan_items (project_id, circuit_id, name, brand, category, quantity, phase, power_w, voltage_v, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$projectId, $mapping[$item['circuit_id']], $item['name'], $item['brand'], $item['category'], $item['quantity'], $item['phase'], $item['power_w'], $item['voltage_v'], $item['remarks']]);
        }
        db()->prepare('UPDATE projects SET name = ?, client = ?, technician = ? WHERE id = ?')->execute([$snapshot['project']['name'], $snapshot['project']['client'], $snapshot['project']['technician'], $projectId]);
        plan_record($projectId, $user, 'Planstand ' . $revision['revision_no'] . ' wiederhergestellt');
    } else {
        if ($revisionId !== (int)$latest['id']) throw new RuntimeException('Es gibt einen neueren Planstand. Bitte neu laden.');
        $target = match ($action) { 'submit' => 'review', 'approve' => 'approved', 'reject' => 'draft', default => '' };
        if (!$target || ($action === 'submit' && $revision['state'] !== 'draft')
            || (in_array($action, ['approve', 'reject'], true) && ($revision['state'] !== 'review' || !project_can_manage($project)))) {
            throw new RuntimeException('Dieser Statuswechsel ist nicht erlaubt.');
        }
        db()->prepare('UPDATE plan_revisions SET state = ? WHERE id = ?')->execute([$target, $revisionId]);
    }
    db()->prepare('INSERT INTO plan_revision_events (revision_id, actor_name, action) VALUES (?, ?, ?)')->execute([$revisionId, $user['name'], $action]);
}
