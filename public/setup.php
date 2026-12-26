<?php
header('X-Robots-Tag: noindex, nofollow');
$async = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
if ($async) define('APP_JSON_API', true);
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/plan-setup.php';
if ($async && !current_user()) json_response(['error' => 'Bitte erneut anmelden und die Seite neu laden.'], 401);
$user = require_login();
$projectId = (int)($_GET['id'] ?? 0);
$project = user_project($projectId, (int)$user['id']);
if (!$project) {
    if ($async) json_response(['error' => 'Projekt nicht gefunden.'], 404);
    http_response_code(404); exit('Projekt nicht gefunden.');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        plan_lock($projectId);
        $project = user_project($projectId, (int)$user['id']);
        if (!$project || !project_can_edit($project)) throw new RuntimeException('Keine Bearbeitungsrechte.');
        $stmt = db()->prepare('SELECT * FROM plan_items WHERE project_id = ? AND id = ?');
        $stmt->execute([$projectId, (int)($_POST['item_id'] ?? 0)]);
        $item = $stmt->fetch();
        if (!$item) throw new RuntimeException('Position wurde entfernt. Bitte neu laden.');
        $stmt = db()->prepare('SELECT * FROM circuits WHERE project_id = ? AND id = ?');
        $stmt->execute([$projectId, $item['circuit_id']]);
        $signature = plan_item_signature($item, $stmt->fetch());
        if (!hash_equals($signature, (string)($_POST['signature'] ?? ''))) throw new RuntimeException('Die Position wurde inzwischen geändert. Bitte erneut prüfen.');
        if (($_POST['checked'] ?? '') === '1') {
            db()->prepare('INSERT INTO plan_setup_checks (item_id, signature, actor_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE signature = VALUES(signature), actor_name = VALUES(actor_name), checked_at = CURRENT_TIMESTAMP')->execute([$item['id'], $signature, $user['name']]);
        } else {
            db()->prepare('DELETE FROM plan_setup_checks WHERE item_id = ?')->execute([$item['id']]);
        }
        $stmt = db()->prepare('SELECT actor_name, checked_at FROM plan_setup_checks WHERE item_id = ?');
        $stmt->execute([$item['id']]);
        $savedCheck = $stmt->fetch();
        db()->commit();
        if ($async) json_response(['ok' => true, 'checked' => (bool)$savedCheck, 'actor_name' => $savedCheck['actor_name'] ?? '', 'checked_at' => $savedCheck['checked_at'] ?? '']);
        header('Location: setup?id=' . $projectId . '#item-' . $item['id']); exit;
    } catch (Throwable $exception) {
        if (db()->inTransaction()) db()->rollBack();
        $error = $exception instanceof RuntimeException && !($exception instanceof PDOException) ? $exception->getMessage() : 'Aufbaustatus konnte nicht gespeichert werden.';
        if ($async) json_response(['error' => $error], $exception instanceof PDOException ? 500 : 409);
    }
}
// Read the plan and its checkmarks from one consistent database snapshot.
db()->beginTransaction();
$snapshot = plan_snapshot($projectId);
$stmt = db()->prepare('SELECT sc.* FROM plan_setup_checks sc JOIN plan_items i ON i.id = sc.item_id WHERE i.project_id = ?');
$stmt->execute([$projectId]); $checks = array_column($stmt->fetchAll(), null, 'item_id');
db()->commit();
$done = 0;
foreach ($snapshot['circuits'] as $circuit) foreach ($snapshot['items'] as $item) {
    if ((int)$item['circuit_id'] === (int)$circuit['id'] && ($checks[$item['id']]['signature'] ?? '') === plan_item_signature($item, $circuit)) $done++;
}
$pageTitle = 'Aufbau · ' . $project['name']; $activePage = 'projects'; $pageScript = 'assets/js/setup.js';
require __DIR__ . '/../app/header.php';
?>
<main class="container py-3 flex-grow-1 setup-workspace">
  <div class="d-flex gap-2 flex-wrap mb-3"><a class="btn btn-outline-secondary" href="<?= e(app_url('project?id=' . $projectId)) ?>">Zur Planung</a><a class="btn btn-outline-primary" href="<?= e(app_url('setup?id=' . $projectId)) ?>">Aktualisieren</a></div>
  <h1 class="h3">Aufbau · <?= e($snapshot['project']['name']) ?></h1>
  <div class="alert alert-info"><strong aria-live="polite"><span id="setupDone"><?= $done ?></span> / <?= count($snapshot['items']) ?> Positionen aufgebaut</strong><br>Häkchen gelten für die gesamte Anzahl einer Position und sind für das Team sichtbar. Geänderte Positionen müssen erneut geprüft werden.</div>
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!project_can_edit($project)): ?><p class="text-body-secondary">Nur Ansicht – zum Abhaken sind Bearbeitungsrechte erforderlich.</p><?php endif; ?>
  <?php foreach ($snapshot['circuits'] as $circuit): ?><section class="mb-4">
    <h2 class="h4 p-3 rounded bg-body-secondary"><?= e($circuit['name']) ?> <span class="badge text-bg-dark"><?= e($circuit['amp_limit']) ?> A / Phase</span></h2>
    <?php foreach (['L1', 'L2', 'L3'] as $phase):
      $items = array_filter($snapshot['items'], fn($i) => (int)$i['circuit_id'] === (int)$circuit['id'] && $i['phase'] === $phase);
      $amps = array_sum(array_map(fn($i) => (float)$i['power_w'] * (int)$i['quantity'] / max(1, (int)$i['voltage_v']), $items)); ?>
      <h3 class="h5 mt-3"><?= e($phase) ?> · <span class="<?= $amps > (float)$circuit['amp_limit'] ? 'text-danger' : '' ?>"><?= e(number_format($amps, 2, ',', '.')) ?> A</span></h3>
      <?php if (!$items): ?><p class="text-body-secondary">Keine Geräte</p><?php endif; ?>
      <?php foreach ($items as $item): $signature = plan_item_signature($item, $circuit); $check = $checks[$item['id']] ?? null; $checked = $check && hash_equals($signature, $check['signature']); ?>
      <article data-setup-item data-checked="<?= $checked ? '1' : '0' ?>" id="item-<?= (int)$item['id'] ?>" class="card p-3 mb-3 <?= $checked ? 'border-success' : '' ?>" style="scroll-margin-top:5rem">
        <h4 class="h5"><?= (int)$item['quantity'] ?> × <?= e($item['name']) ?></h4>
        <p class="mb-2"><?= e($item['brand']) ?> · <?= e($item['connector'] ?: 'Anschluss unbekannt') ?> · <?= (int)$item['power_w'] ?> W / Gerät · <?= (int)$item['voltage_v'] ?> V</p>
        <?php if ($item['remarks']): ?><p class="fw-semibold"><?= e($item['remarks']) ?></p><?php endif; ?>
        <p data-setup-status class="text-success mb-2" <?= $checked ? '' : 'hidden' ?>><?= $checked ? e('Aufgebaut · ' . $check['actor_name'] . ' · ' . $check['checked_at']) : '' ?></p>
        <?php if (project_can_edit($project)): ?><form method="post" data-setup-check><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="signature" value="<?= e($signature) ?>"><button class="btn <?= $checked ? 'btn-outline-success' : 'btn-primary' ?> w-100 py-3" name="checked" value="<?= $checked ? '0' : '1' ?>" aria-pressed="<?= $checked ? 'true' : 'false' ?>"><?= $checked ? '✓ Aufgebaut – Häkchen entfernen' : 'Als aufgebaut markieren' ?></button><p data-setup-error class="text-danger mt-2 mb-0" role="alert" hidden></p></form><?php endif; ?>
      </article><?php endforeach; ?>
    <?php endforeach; ?>
  </section><?php endforeach; ?>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
