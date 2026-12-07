<?php
/** Run with PHP 8.2+ and pdo_sqlite: php tests/plan-setup.php */
declare(strict_types=1);
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/../inc/plan-setup.php';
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
CREATE TABLE plan_items (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER REFERENCES projects(id) ON DELETE CASCADE, circuit_id INTEGER REFERENCES circuits(id) ON DELETE CASCADE, device_id INTEGER, name TEXT, brand TEXT, category TEXT, connector TEXT DEFAULT '', quantity INTEGER, phase TEXT, power_w INTEGER, voltage_v INTEGER, remarks TEXT);
CREATE TABLE plan_setup_checks (item_id INTEGER PRIMARY KEY REFERENCES plan_items(id) ON DELETE CASCADE, signature TEXT, actor_name TEXT);
INSERT INTO projects VALUES (1, 'Bühne', 'Kunde', 'Technik'), (2, 'Fremdes Projekt', '', '');
INSERT INTO circuits (project_id, name, amp_limit) VALUES (1, 'CEE 1', '16.00');
INSERT INTO plan_items (project_id, circuit_id, name, brand, category, quantity, phase, power_w, voltage_v, remarks) VALUES (1, 1, 'Scheinwerfer', 'Marke', 'Licht', 2, 'L1', 500, 230, 'Bühne links');");
$snapshot = plan_snapshot(1);
$item = $snapshot['items'][0]; $circuit = $snapshot['circuits'][0];
$signature = plan_item_signature($item, $circuit);
$pdo->prepare('INSERT INTO plan_setup_checks VALUES (1, ?, ?)')->execute([$signature, 'Technik']);
plan_lock(1); setup_plan_commit(1);
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 1, 'Unchanged positions retain setup checks');
plan_lock(1); $pdo->exec('UPDATE plan_items SET quantity=3 WHERE id=1'); setup_plan_commit(1);
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 0, 'Quantity change clears setup check without history tables');
plan_lock(1); $pdo->exec('UPDATE plan_items SET quantity=2 WHERE id=1'); setup_plan_commit(1);
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 0, 'Reverting an edit does not resurrect old checkmarks');
$pdo->prepare('INSERT INTO plan_setup_checks VALUES (1, ?, ?)')->execute([$signature, 'Technik']);
plan_lock(1); $pdo->exec("UPDATE circuits SET amp_limit='32.00' WHERE id=1"); setup_plan_commit(1);
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 0, 'Circuit changes clear setup checks');
$snapshot = plan_snapshot(1);
$signature = plan_item_signature($snapshot['items'][0], $snapshot['circuits'][0]);
$pdo->prepare('INSERT INTO plan_setup_checks VALUES (1, ?, ?)')->execute([$signature, 'Technik']);
plan_lock(2); setup_plan_commit(2);
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 1, 'Other projects do not clear setup checks');
plan_lock(1); $pdo->exec('UPDATE plan_items SET quantity=5 WHERE id=1'); $pdo->rollBack();
check(plan_snapshot(1)['items'][0]['quantity'] === 2, 'Failed edits roll back');
check(plan_item_signature($item, $circuit) !== plan_item_signature(array_replace($item, ['remarks' => 'Neue Position']), $circuit), 'Remarks changes invalidate signatures');
check(!project_can_edit(['permission' => 'view']) && !project_can_edit(['is_owner' => 1, 'archived_at' => '2026-01-01']), 'Read-only and archived projects cannot mark setup');
$pdo->exec('DELETE FROM plan_items WHERE id=1');
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 0, 'Removed positions cascade setup checks');
echo "All setup tests passed.\n";
