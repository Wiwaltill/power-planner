<?php
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/phase-overview.php';
require_once __DIR__ . '/../app/login-rate-limit.php';
ensure_schema();
header('Referrer-Policy: no-referrer');
$liveRequest = ($_GET['live'] ?? '') === '1';
header('Cache-Control: private, no-store');
header('Vary: Cookie');
$token = trim((string)($_GET['token'] ?? ''));
$project = public_project_by_token($token);
if (!$project) {
    if ($liveRequest) json_response(['access' => false, 'error' => 'Dieser Web-Link ist nicht mehr verfügbar.'], 404);
    http_response_code(404);
    $pageTitle = 'Projekt nicht gefunden'; $activePage = '';
    require __DIR__ . '/../app/header.php';
    echo '<main class="container py-5 flex-grow-1"><div class="alert alert-warning">Dieser öffentliche Projektlink ist ungültig oder wurde deaktiviert.</div></main>';
    require __DIR__ . '/../app/footer.php';
    exit;
}
if (public_project_requires_password($project)) {
    $sessionKey = 'public_project_ok_' . (string)$project['public_share_token'];
    $passwordHash = (string)$project['public_share_password_hash'];
    $ok = ($_SESSION[$sessionKey] ?? null) === $passwordHash;
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $password = (string)($_POST['share_password'] ?? '');
        $retryAfter = reserve_login_attempt(db(), 'share:' . $project['id'] . ':' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($retryAfter > 0) {
            http_response_code(429);
            header('Retry-After: ' . $retryAfter);
            $error = 'Zu viele Anmeldeversuche. Bitte später erneut versuchen.';
        } elseif (public_project_password_ok($project, $password)) {
            $_SESSION[$sessionKey] = $passwordHash;
            $ok = true;
        } else {
            $error = 'Das Passwort ist nicht korrekt.';
        }
    }
    if (!$ok) {
        if ($liveRequest) json_response(['access' => false, 'error' => 'Bitte den Web-Link erneut öffnen und das aktuelle Passwort eingeben.'], 403);
        $pageTitle = $project['name'] . ' · Passwort erforderlich'; $activePage = '';
        require __DIR__ . '/../app/header.php';
        echo '<main class="container py-5 flex-grow-1"><div class="row justify-content-center"><div class="col-md-5"><div class="card p-4"><h1 class="h4 mb-3">Passwort erforderlich</h1>';
        if ($error) echo '<div class="alert alert-danger">' . e($error) . '</div>';
        echo '<form method="post">' . csrf_field() . '<label class="form-label">Passwort</label><input class="form-control mb-3" type="password" name="share_password" required autofocus><button class="btn btn-primary w-100">Projekt öffnen</button></form></div></div></div></main>';
        require __DIR__ . '/../app/footer.php';
        exit;
    }
}
$projectId = (int)$project['id'];
db()->beginTransaction();
$stmt = db()->prepare('SELECT * FROM circuits WHERE project_id = ? ORDER BY id');
$stmt->execute([$projectId]);
$circuits = $stmt->fetchAll();
$stmt = db()->prepare('SELECT i.*, c.name AS circuit_name FROM plan_items i JOIN circuits c ON c.id = i.circuit_id WHERE i.project_id = ? ORDER BY c.id, FIELD(i.phase, "L1", "L2", "L3"), i.name');
$stmt->execute([$projectId]);
$items = $stmt->fetchAll();
$currentProjectTags = project_tags($projectId);
db()->commit();
$version = hash('sha256', json_encode([array_intersect_key($project, array_flip(['name','client','technician','status','archived_at'])), $circuits, $items, $currentProjectTags], JSON_THROW_ON_ERROR));
if ($liveRequest && hash_equals($version, (string)($_GET['version'] ?? ''))) json_response(['version' => $version]);
$pageTitle = $project['name'] . ' · Öffentliche Ansicht'; $activePage = ''; $pageScript = 'assets/js/public-project.js';
if ($liveRequest) ob_start();
require __DIR__ . '/../app/header.php';
if ($liveRequest) ob_clean();
?>
<main class="container py-4 flex-grow-1 public-workspace" data-live-version="<?= e($version) ?>" data-live-url="<?= e(app_url('public-project?token=' . urlencode($token))) ?>">
  <div class="d-flex flex-wrap gap-3 justify-content-between align-items-start mb-4">
    <div>
      <div class="badge text-bg-info mb-2"><i class="bi bi-globe2 me-1"></i>Öffentliche Projektansicht</div>
      <h1 class="h3 mb-1"><?= e($project['name']) ?></h1>
      <div class="text-muted"><?= e($project['client'] ?: 'Kein Kunde') ?> · <?= e($project['technician'] ?: 'Kein Techniker') ?></div><div class="mt-2"><span class="badge text-bg-<?= e(project_status_badge($project['status'] ?? 'planning')) ?>"><?= e(project_status_label($project['status'] ?? 'planning')) ?></span><?php foreach ($currentProjectTags as $tag): ?> <span class="badge text-bg-<?= e($tag['color'] ?: 'secondary') ?>"><?= e($tag['name']) ?></span><?php endforeach; ?></div>
    </div>
    <div class="d-flex gap-2 flex-wrap"><a class="btn btn-outline-secondary" href="<?= e(app_url('public-project?token=' . urlencode($token))) ?>">Aktualisieren</a><button class="btn btn-outline-primary" type="button" data-download-pdf><i class="bi bi-filetype-pdf me-1"></i>PDF herunterladen</button></div>
  </div>

  <p class="small text-body-secondary" data-live-status role="status" aria-live="polite">Automatische Aktualisierung aktiv</p>
  <div class="public-phase-overview"><?php render_phase_overview($circuits, $items); ?></div>

  <div class="card p-4">
    <h2 class="h4 mb-3">Geräteliste</h2>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Gerät</th><th>Marke</th><th>Anzahl</th><th>Stromkreis</th><th>Phase</th><th>Leistung</th><th>Strom</th><th>Bemerkung</th></tr></thead>
        <tbody>
          <?php foreach ($items as $item):
            $totalW = (int)$item['power_w'] * (int)$item['quantity'];
            $voltage = max(1, (int)$item['voltage_v']);
            $amp = $totalW / $voltage;
          ?>
            <tr>
              <td><strong><?= e($item['name']) ?></strong></td>
              <td><?= e($item['brand']) ?></td>
              <td><?= (int)$item['quantity'] ?></td>
              <td><?= e($item['circuit_name']) ?></td>
              <td><?= e($item['phase']) ?></td>
              <td><?= number_format($totalW, 0, ',', '.') ?> W</td>
              <td><?= number_format($amp, 2, ',', '.') ?> A</td>
              <td><?= nl2br(e($item['remarks'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$items): ?><tr><td colspan="8" class="text-muted">Keine Geräte im Projekt vorhanden.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <section id="printArea" class="print-area" data-pdf-logo="<?= e(app_url('pdf-logo?token=' . urlencode($token))) ?>">
    <div class="print-header">
      <div class="print-title-wrap">
        <?php if ($companyLogoUrl): ?><img class="print-logo" src="<?= e($companyLogoUrl) ?>" alt="Firmenlogo" referrerpolicy="no-referrer"><?php endif; ?>
        <div>
          <h1>Stromplan Übersicht</h1>
          <p><?= e($project['name']) ?> · <?= e($project['client'] ?: 'Kein Kunde') ?></p>
        </div>
      </div>
      <div class="print-meta"><?= date('d.m.Y') ?></div><div class="print-qr public-print-qr"><img data-share-qr="<?= e(app_full_url('public-project?token=' . urlencode($project['public_share_token']))) ?>" width="120" height="120" alt="QR-Code"><div>Web-Share</div></div>
    </div>

    <?php render_phase_overview($circuits, $items); ?>
    <?php render_print_device_list($circuits, $items); ?>

  </section>

</main>
<?php if ($liveRequest) { $html = ob_get_clean(); json_response(['version' => $version, 'html' => $html, 'title' => $pageTitle]); }
$renderShareQr = true; require __DIR__ . '/../app/footer.php'; ?>
