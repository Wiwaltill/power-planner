<?php
/** Run with PHP 8.2+ and pdo_sqlite: php tests/plan-history.php */
declare(strict_types=1);
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/../inc/plan-history.php';
class TestPDO extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}
function db(): PDO { global $pdo; return $pdo; }
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function denied(callable $action, string $message): void {
    try { $action(); } catch (RuntimeException $e) { check(true, $message); return; }
    throw new RuntimeException('Unexpectedly allowed: ' . $message);
}
$pdo = new TestPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec("CREATE TABLE projects (id INTEGER PRIMARY KEY, name TEXT, client TEXT, technician TEXT);
CREATE TABLE circuits (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER REFERENCES projects(id) ON DELETE CASCADE, name TEXT, amp_limit TEXT);
CREATE TABLE plan_items (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER REFERENCES projects(id) ON DELETE CASCADE, circuit_id INTEGER REFERENCES circuits(id) ON DELETE CASCADE, device_id INTEGER, name TEXT, brand TEXT, category TEXT, quantity INTEGER, phase TEXT, power_w INTEGER, voltage_v INTEGER, remarks TEXT);
CREATE TABLE plan_revisions (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER REFERENCES projects(id) ON DELETE CASCADE, revision_no INTEGER, actor_name TEXT, summary TEXT, snapshot TEXT, state TEXT DEFAULT 'draft', UNIQUE(project_id, revision_no));
CREATE TABLE plan_revision_events (id INTEGER PRIMARY KEY AUTOINCREMENT, revision_id INTEGER REFERENCES plan_revisions(id) ON DELETE CASCADE, actor_name TEXT, action TEXT);
CREATE TABLE plan_setup_checks (item_id INTEGER PRIMARY KEY REFERENCES plan_items(id) ON DELETE CASCADE, signature TEXT, actor_name TEXT);
INSERT INTO projects VALUES (1, 'Bühne', 'Kunde', 'Technik'), (2, 'Fremdes Projekt', '', '');
INSERT INTO circuits (project_id, name, amp_limit) VALUES (1, 'CEE 1', '16.00');
INSERT INTO plan_items (project_id, circuit_id, name, brand, category, quantity, phase, power_w, voltage_v, remarks) VALUES (1, 1, 'Scheinwerfer', 'Marke', 'Licht', 2, 'L1', 500, 230, 'Bühne links');");
$user = ['id' => 1, 'name' => 'Techniker'];
$manager = ['is_owner' => 1];
$editor = ['permission' => 'edit'];
$viewer = ['permission' => 'view'];
plan_lock(1); $first = plan_record(1, $user, 'Ausgangsstand'); $pdo->commit();
check((int)$first['revision_no'] === 1, 'Baseline recorded');
plan_lock(1); plan_record(1, $user, 'Unverändert'); $pdo->commit();
check((int)$pdo->query('SELECT COUNT(*) FROM plan_revisions')->fetchColumn() === 1, 'No revision for unchanged plan');
plan_lock(1); plan_revision_action(1, $user, $editor, (int)$first['id'], 'submit', (int)$first['id']); $pdo->commit();
check(plan_latest(1)['state'] === 'review', 'Editor submits for review');
plan_lock(1); denied(fn() => plan_revision_action(1, $user, $editor, (int)$first['id'], 'approve', (int)$first['id']), 'Editor cannot approve'); $pdo->rollBack();
plan_lock(1); plan_revision_action(1, $user, $manager, (int)$first['id'], 'approve', (int)$first['id']); $pdo->commit();
check(plan_latest(1)['state'] === 'approved', 'Manager approves current revision');
$snapshot = plan_snapshot(1); $item = $snapshot['items'][0]; $circuit = $snapshot['circuits'][0];
$signature = plan_item_signature($item, $circuit);
$pdo->prepare('INSERT INTO plan_setup_checks VALUES (1, ?, ?)')->execute([$signature, $user['name']]);
plan_lock(1); $pdo->exec('UPDATE plan_items SET quantity=3 WHERE id=1'); plan_change_commit(1, $user, 'Anzahl geändert');
$latest = plan_latest(1);
check((int)$latest['revision_no'] === 2 && $latest['state'] === 'draft', 'Changes after approval create a new draft');
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 0, 'Changed positions invalidate setup checks');
check(json_decode($first['snapshot'], true)['items'][0]['quantity'] === 2, 'Historical snapshot retains original quantity');
check($pdo->query('SELECT state FROM plan_revisions WHERE id=1')->fetchColumn() === 'approved', 'Historical approval stays attached to its revision');
plan_lock(1); denied(fn() => plan_revision_action(1, $user, $manager, 1, 'approve', 1), 'Stale approval cannot approve a newer plan'); $pdo->rollBack();
plan_lock(1); denied(fn() => plan_revision_action(1, $user, $viewer, 2, 'submit', 2), 'Viewer cannot change workflow'); $pdo->rollBack();
plan_lock(1); denied(fn() => plan_revision_action(1, $user, $editor, 1, 'restore', 2), 'Editor cannot restore history'); $pdo->rollBack();
plan_lock(1); denied(fn() => plan_revision_action(2, $user, $manager, 1, 'restore', 2), 'Cross-project revision rejected'); $pdo->rollBack();
plan_lock(1); plan_revision_action(1, $user, $manager, 1, 'restore', 2); $pdo->commit();
$restored = plan_latest(1); $restoredPlan = plan_snapshot(1);
check((int)$restored['revision_no'] === 3 && $restored['state'] === 'draft', 'Restore creates a new draft');
check($restoredPlan['items'][0]['quantity'] === 2 && $restoredPlan['items'][0]['circuit_id'] === $restoredPlan['circuits'][0]['id'], 'Restore remaps circuits and restores quantities');
check((int)$pdo->query('SELECT COUNT(*) FROM plan_revisions')->fetchColumn() === 3, 'Restore preserves all previous revisions');
check(plan_item_signature($item, $circuit) !== plan_item_signature($item, array_replace($circuit, ['amp_limit' => '32.00'])), 'Circuit changes invalidate setup signatures');
plan_lock(1); plan_revision_action(1, $user, $editor, 3, 'submit', 3); plan_revision_action(1, $user, $manager, 3, 'reject', 3); $pdo->commit();
check(plan_latest(1)['state'] === 'draft', 'Manager returns review to draft');
plan_lock(1); $pdo->exec('DELETE FROM plan_items'); plan_record(1, $user, 'Plan geleert'); $pdo->rollBack();
check(count(plan_snapshot(1)['items']) === 1 && (int)plan_latest(1)['revision_no'] === 3, 'Rollback keeps plan and history together');
check((int)$pdo->query('SELECT COUNT(*) FROM plan_revision_events')->fetchColumn() === 5, 'Workflow events record actions');
$pdo->exec('DELETE FROM projects WHERE id=1');
check((int)$pdo->query('SELECT COUNT(*) FROM plan_revisions')->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM plan_revision_events')->fetchColumn() === 0, 'Deleting project cascades history and workflow events');
plan_lock(2); plan_revision_action(2, $user, $editor, 0, 'submit', 0); $pdo->commit();
check(plan_latest(2)['state'] === 'review', 'Existing project can be submitted without a prior edit');
plan_lock(2); denied(fn() => plan_revision_action(2, $user, $manager + ['archived_at' => '2026-01-01'], (int)plan_latest(2)['id'], 'approve', (int)plan_latest(2)['id']), 'Archived projects cannot approve'); $pdo->rollBack();
echo "All plan history tests passed.\n";
