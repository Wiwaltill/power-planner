<?php
/** Run with PHP 8.2+ and pdo_sqlite: php tests/auto-planner.php */
declare(strict_types=1);
require_once __DIR__ . '/../inc/auto-planner.php';
require_once __DIR__ . '/../inc/plan-setup.php';
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function item(int $id, int $quantity, int $power, string $connector = 'Schuko', string $remarks = ''): array {
    return ['id' => $id, 'project_id' => 1, 'circuit_id' => 1, 'device_id' => $id, 'name' => 'Gerät ' . $id, 'brand' => 'Marke', 'category' => 'Licht', 'connector' => $connector, 'quantity' => $quantity, 'phase' => 'L1', 'power_w' => $power, 'voltage_v' => 230, 'remarks' => $remarks];
}
function totals(array $rows): array {
    $totals = [];
    foreach (auto_plan_groups($rows) as $group) $totals[$group['key']] = $group['quantity'];
    ksort($totals); return $totals;
}
$result = auto_plan([item(1, 9, 230)], 16);
check(array_column($result['summary'], 'quantity') === [3, 3, 3], 'A group of nine fixtures is split into three equal phase groups');
check(!$result['overloaded'], 'A safe plan can be applied');
$inputs = [item(1, 3, 230, 'Schuko'), item(2, 3, 230, 'PowerCON'), item(3, 3, 230, 'TRUE1')];
$result = auto_plan($inputs, 16);
check(array_column($result['summary'], 'amps') === [3.0, 3.0, 3.0], 'Connector grouping retains balanced loads');
check(array_sum(array_map(fn($p) => count($p['connectors']), $result['summary'])) === 3, 'Equivalent loads consolidate each connector type onto one phase');
check(totals($inputs) === totals($result['rows']), 'Device counts and metadata are preserved');
$separation = [item(1, 2, 320, 'Kaltgeräte'), item(2, 4, 160, 'Kaltgeräte'), item(3, 6, 200, 'powerCON'), item(4, 4, 430, 'powerCON')];
$separated = auto_plan($separation, 16);
check(!$separated['overloaded'] && max(array_map(fn($phase) => count($phase['connectors']), $separated['summary'])) === 1, 'Two connector types stay separate even when that produces less equal phase loads');
check(min(array_column($separated['summary'], 'quantity')) > 0, 'One connector type can use two phases to balance all three phases');
check(totals($separation) === totals($separated['rows']), 'Connector separation preserves every device');
$capacity = auto_plan([item(1, 3, 2300, 'Schuko'), item(2, 1, 230, 'TRUE1')], 16);
check(!$capacity['overloaded'], 'Capacity takes precedence when a pure connector partition is impossible');
$inputs = [item(1, 4, 1150, 'Schuko', 'Bühne links'), item(2, 5, 460, 'PowerCON', 'Bühne rechts'), item(3, 1, 0, '')];
$result = auto_plan($inputs, 16);
check(totals($inputs) === totals($result['rows']) && $result['unknown'] === 1, 'Mixed loads preserve remarks and flag unknown connectors');
check(!auto_plan([item(1, 3, 3680)], 16)['overloaded'], 'Exactly 16 A per phase is allowed');
check(auto_plan([item(1, 1, 4000)], 16)['overloaded'], 'An individual device above the limit is flagged');
check(auto_plan([item(1, 6, 2300)], 16)['overloaded'], 'An indivisible overload is flagged even if aggregate capacity looks sufficient');
try { auto_plan([item(1, 10001, 1)], 16); throw new RuntimeException('Missing size limit'); }
catch (InvalidArgumentException $exception) { check(true, 'Oversized requests are bounded'); }
try { auto_plan([], 16); throw new RuntimeException('Empty plans accepted'); }
catch (InvalidArgumentException $exception) { check(true, 'Empty circuits are rejected'); }
mt_srand(42);
for ($trial = 0; $trial < 40; $trial++) {
    $inputs = [];
    for ($i = 1; $i <= 12; $i++) $inputs[] = item($i, mt_rand(1, 8), mt_rand(0, 1500), ['Schuko', 'PowerCON', 'TRUE1', ''][mt_rand(0, 3)], 'Notiz ' . $i);
    $result = auto_plan($inputs, 32);
    if (totals($inputs) !== totals($result['rows'])) throw new RuntimeException('Conservation failed');
    $repeat = auto_plan($result['rows'], 32);
    if ($result['rows'] !== $repeat['rows']) throw new RuntimeException('Non-deterministic repeat');
    foreach ($result['summary'] as $phase) {
        $expected = array_sum(array_map(fn($r) => $r['phase'] === $phase['phase'] ? $r['quantity'] * $r['power_w'] / $r['voltage_v'] : 0, $result['rows']));
        if (abs($expected - $phase['amps']) > .000001) throw new RuntimeException('Incorrect load summary');
    }
}
check(true, '40 mixed cases conserve quantities, compute loads correctly and remain stable on replanning');
class PlannerPDO extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false { return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options); }
}
function db(): PDO { global $pdo; return $pdo; }
$pdo = new PlannerPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("PRAGMA foreign_keys=ON;
CREATE TABLE projects (id INTEGER PRIMARY KEY, name TEXT, client TEXT, technician TEXT);
CREATE TABLE circuits (id INTEGER PRIMARY KEY, project_id INTEGER, name TEXT, amp_limit TEXT);
CREATE TABLE plan_items (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER, circuit_id INTEGER, device_id INTEGER, name TEXT, brand TEXT, category TEXT, connector TEXT, quantity INTEGER, phase TEXT, power_w INTEGER, voltage_v INTEGER, remarks TEXT);
CREATE TABLE plan_setup_checks (item_id INTEGER PRIMARY KEY REFERENCES plan_items(id) ON DELETE CASCADE, signature TEXT, actor_name TEXT);
INSERT INTO projects VALUES (1, 'Test', '', ''); INSERT INTO circuits VALUES (1,1,'CEE 1','16.00'),(2,1,'CEE 2','16.00');
INSERT INTO plan_items VALUES (1,1,1,1,'Lampe','Marke','Licht','TRUE1',9,'L1',230,230,'Bühne links'),(2,1,2,2,'Andere Lampe','','','Schuko',1,'L2',500,230,'Nicht ändern');");
$read = fn() => $pdo->query('SELECT * FROM plan_items WHERE circuit_id=1 ORDER BY id')->fetchAll();
$before = $read(); $other = $pdo->query('SELECT * FROM plan_items WHERE circuit_id=2')->fetchAll();
$signature = plan_item_signature($before[0], ['name' => 'CEE 1', 'amp_limit' => '16.00']);
$pdo->prepare('INSERT INTO plan_setup_checks VALUES (1, ?, ?)')->execute([$signature, 'Technik']);
$plan = auto_plan($before, 16); plan_lock(1); auto_plan_apply($pdo, 1, 1, $plan); setup_plan_commit(1);
$after = $read();
check(count($after) === 3 && totals($after) === totals($before), 'Applying a split persists all units, connectors and notes');
check($other === $pdo->query('SELECT * FROM plan_items WHERE circuit_id=2')->fetchAll(), 'Other circuits remain unchanged');
check((int)$pdo->query('SELECT COUNT(*) FROM plan_setup_checks')->fetchColumn() === 0, 'Splitting invalidates affected setup checks');
$plan = auto_plan($after, 16); plan_lock(1); auto_plan_apply($pdo, 1, 1, $plan); setup_plan_commit(1);
check($after === $read(), 'Repeated apply keeps row IDs and quantities stable');
$circuit = ['id' => 1, 'amp_limit' => 16];
check(auto_plan_fingerprint($circuit, $after) !== auto_plan_fingerprint($circuit, $before), 'Preview fingerprints detect plan edits');
check(auto_plan_fingerprint($circuit, $after) !== auto_plan_fingerprint(['id' => 1, 'amp_limit' => 32], $after), 'Preview fingerprints detect current-limit edits');
echo "All automatic planner tests passed.\n";
