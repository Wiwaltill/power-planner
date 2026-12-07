<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/plan-history.php';
$user = require_login();
$projectId = (int)($_GET['id'] ?? 0);
$project = user_project($projectId, (int)$user['id']);
if (!$project) { http_response_code(404); exit('Projekt nicht gefunden.'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        plan_lock($projectId);
        $project = user_project($projectId, (int)$user['id']);
        if (!$project || !project_can_edit($project)) throw new RuntimeException('Keine Bearbeitungsrechte.');
        plan_revision_action($projectId, $user, $project, (int)($_POST['revision_id'] ?? 0), (string)($_POST['action'] ?? ''), (int)($_POST['expected_latest'] ?? 0));
        db()->commit();
        header('Location: plan-history?id=' . $projectId); exit;
    } catch (Throwable $exception) {
        if (db()->inTransaction()) db()->rollBack();
        $error = $exception instanceof RuntimeException && !($exception instanceof PDOException) ? $exception->getMessage() : 'Planstand konnte nicht gespeichert werden.';
    }
}
$stmt = db()->prepare('SELECT id, revision_no, actor_name, summary, state, created_at FROM plan_revisions WHERE project_id = ? ORDER BY revision_no DESC');
$stmt->execute([$projectId]);
$revisions = $stmt->fetchAll();
$selectedId = (int)($_GET['revision'] ?? ($revisions[0]['id'] ?? 0));
$stmt = db()->prepare('SELECT * FROM plan_revisions WHERE project_id = ? AND id = ?');
$stmt->execute([$projectId, $selectedId]);
$selected = $stmt->fetch();
$events = [];
if ($selected) {
    $stmt = db()->prepare('SELECT * FROM plan_revision_events WHERE revision_id = ? ORDER BY id');
    $stmt->execute([$selectedId]); $events = $stmt->fetchAll();
}
$pageTitle = 'Planstände · ' . $project['name']; $activePage = 'projects';
require __DIR__ . '/inc/header.php';
?>
<main class="container py-4 flex-grow-1">
  <a class="btn btn-outline-secondary mb-3" href="<?= e(app_url('project?id=' . $projectId)) ?>">Zur Planung</a>
  <h1 class="h3">Planstände · <?= e($project['name']) ?></h1>
  <p>Jede Planänderung erzeugt einen neuen Entwurf. Eine Freigabe gilt ausschließlich für den geprüften Planstand. Frühere Stände bleiben erhalten.</p>
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!$revisions): ?><div class="alert alert-info">Der Verlauf beginnt mit der nächsten Planänderung oder dem Einreichen des aktuellen Plans.</div>
  <?php if (project_can_edit($project)): ?><form method="post" class="mb-3"><?= csrf_field() ?><input type="hidden" name="revision_id" value="0"><input type="hidden" name="expected_latest" value="0"><button class="btn btn-primary" name="action" value="submit">Aktuellen Plan zur Prüfung einreichen</button></form><?php endif; ?><?php endif; ?>
  <div class="row g-4"><div class="col-lg-5"><div class="list-group">
  <?php foreach ($revisions as $revision): ?>
    <a class="list-group-item list-group-item-action <?= $selectedId === (int)$revision['id'] ? 'active' : '' ?>" href="<?= e(app_url('plan-history?id=' . $projectId . '&revision=' . $revision['id'])) ?>">
      <strong>Planstand <?= (int)$revision['revision_no'] ?> · <?= e(plan_state_label($revision['state'])) ?></strong><br>
      <?= e($revision['summary']) ?><br><small><?= e($revision['actor_name']) ?> · <?= e($revision['created_at']) ?></small>
    </a>
  <?php endforeach; ?></div></div><div class="col-lg-7">
  <?php if ($selected): $snapshot = json_decode($selected['snapshot'], true); ?>
    <section class="card p-3 p-md-4"><h2 class="h4">Planstand <?= (int)$selected['revision_no'] ?></h2>
      <p><?= e(plan_state_label($selected['state'])) ?> · <?= e($snapshot['project']['name']) ?></p>
      <div class="d-flex gap-2 flex-wrap mb-3">
      <?php if (project_can_edit($project) && $selectedId === (int)$revisions[0]['id']): ?>
        <?php $actions = $selected['state'] === 'draft' ? ['submit' => 'Zur Prüfung einreichen'] : ($selected['state'] === 'review' && project_can_manage($project) ? ['approve' => 'Planstand freigeben', 'reject' => 'Zurück zum Entwurf'] : []); ?>
        <?php foreach ($actions as $action => $label): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="revision_id" value="<?= $selectedId ?>"><input type="hidden" name="expected_latest" value="<?= (int)$revisions[0]['id'] ?>"><button class="btn btn-primary" name="action" value="<?= e($action) ?>"><?= e($label) ?></button></form><?php endforeach; ?>
      <?php endif; ?>
      <?php if (project_can_manage($project) && $selectedId !== (int)$revisions[0]['id']): ?><form method="post" data-confirm="Diesen Stand als neuen Entwurf übernehmen? Der aktuelle Stand bleibt im Verlauf erhalten. Aufbau-Häkchen werden zurückgesetzt." data-confirm-title="Planstand wiederherstellen" data-confirm-button="Wiederherstellen"><?= csrf_field() ?><input type="hidden" name="revision_id" value="<?= $selectedId ?>"><input type="hidden" name="expected_latest" value="<?= (int)$revisions[0]['id'] ?>"><button class="btn btn-outline-warning" name="action" value="restore">Als neuen Entwurf wiederherstellen</button></form><?php endif; ?>
      </div>
      <?php foreach ($snapshot['circuits'] as $circuit): ?><h3 class="h5 mt-3"><?= e($circuit['name']) ?> · <?= e($circuit['amp_limit']) ?> A</h3><ul class="list-group">
        <?php foreach ($snapshot['items'] as $item): if ((int)$item['circuit_id'] !== (int)$circuit['id']) continue; ?><li class="list-group-item"><strong><?= e($item['phase']) ?> · <?= (int)$item['quantity'] ?> × <?= e($item['name']) ?></strong><div><?= e($item['brand']) ?> · <?= (int)$item['power_w'] ?> W / Gerät · <?= (int)$item['voltage_v'] ?> V</div><?php if ($item['remarks']): ?><div><?= e($item['remarks']) ?></div><?php endif; ?></li><?php endforeach; ?>
      </ul><?php endforeach; ?>
      <?php if ($events): ?><h3 class="h5 mt-4">Prüfverlauf</h3><ul><?php foreach ($events as $event): ?><li><?= e(['submit' => 'Zur Prüfung eingereicht', 'approve' => 'Freigegeben', 'reject' => 'Zurück zum Entwurf', 'restore' => 'Als Entwurf wiederhergestellt'][$event['action']] ?? $event['action']) ?> · <?= e($event['actor_name']) ?> · <?= e($event['created_at']) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
  <?php endif; ?></div></div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
