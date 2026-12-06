<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/branding.php';
require_once __DIR__ . '/inc/portal-sso.php';
require_once __DIR__ . '/inc/portal-sso-settings.php';
$user = require_login();
if (($user['role'] ?? '') !== 'admin') { header('Location: profile'); exit; }
ensure_schema();
$message = $_SESSION['flash_message'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);
$ssoConfig = portal_sso_config();
$ssoLocalUsers = db()->query('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name, email')->fetchAll();
$portalCheckFailed = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_portal_sso' && $ssoConfig) {
    try {
        if (!request_uses_https()) throw new DomainException('Bitte die Verbindung über HTTPS prüfen.');
        portal_sso_confirm($ssoConfig);
        $_SESSION['flash_message'] = 'Das Produktionsportal hat die Kopplung bestätigt.';
        header('Location: settings#sso', true, 303);
        exit;
    } catch (Throwable $exception) {
        $portalCheckFailed = true;
        $error = $exception instanceof DomainException ? $exception->getMessage() : 'Die Kopplung konnte nicht bestätigt werden.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_portal_sso') {
    try {
        save_portal_sso_settings($ssoConfig, $_POST);
        $_SESSION['flash_message'] = 'SSO-Einstellungen gespeichert.';
        header('Location: settings#sso', true, 303);
        exit;
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Stromplaner: SSO-Einstellungen konnten nicht gespeichert werden.');
        $error = 'Die SSO-Einstellungen konnten nicht gespeichert werden.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_corporate_design') {
    try {
        save_corporate_design($_POST, $_FILES['logo'] ?? []);
        $_SESSION['flash_message'] = 'Design gespeichert.';
        header('Location: settings#settings-brand', true, 303);
        exit;
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception instanceof PDOException ? 'Das Design konnte nicht gespeichert werden.' : $exception->getMessage();
    }
}
$pageTitle = 'System';
$activePage = 'settings';
$pageScript = 'assets/js/settings.js';
require __DIR__ . '/inc/header.php';
?>
<main class="container system-page py-4 flex-grow-1">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="h3 mb-1">System</h1>
      <div class="small-muted">Marken, Kategorien, Anschlüsse, Projekt-Tags und Firmenlogo verwalten.</div>
    </div>
  </div>
  <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <div class="row g-4">
    <div class="col-12">
      <?php require __DIR__ . '/inc/branding-form.php'; ?>
    </div>
    <div class="col-12">
      <?php require __DIR__ . '/inc/portal-sso-form.php'; ?>
    </div>
    <div class="col-lg-6">
      <div class="card p-4">
        <h2 class="h4">Marken</h2>
        <form class="input-group mb-3" data-form="brands">
          <input class="form-control" placeholder="Neue Marke" required>
          <button class="btn btn-primary">Hinzufügen</button>
        </form>
        <div id="brandRows" class="list-group"></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card p-4">
        <h2 class="h4">Kategorien</h2>
        <form class="input-group mb-3" data-form="categories">
          <input class="form-control" placeholder="Neue Kategorie" required>
          <button class="btn btn-primary">Hinzufügen</button>
        </form>
        <div id="categoryRows" class="list-group"></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card p-4">
        <h2 class="h4">Anschlüsse</h2>
        <form class="input-group mb-3" data-form="connectors">
          <input class="form-control" placeholder="Neuer Anschluss" required>
          <button class="btn btn-primary">Hinzufügen</button>
        </form>
        <div id="connectorRows" class="list-group"></div>
      </div>
    </div>


    <div class="col-lg-6">
      <div class="card p-4">
        <h2 class="h4">Projekt-Tags</h2>
        <form class="row g-2 align-items-center mb-3" data-form="tags">
          <div class="col-12 col-md"><input class="form-control" placeholder="Neuer Tag" required></div>
          <div class="col-8 col-md-auto">
            <select class="form-select" data-color>
              <option value="secondary">Grau</option>
              <option value="primary">Blau</option>
              <option value="success">Grün</option>
              <option value="warning">Gelb</option>
              <option value="danger">Rot</option>
              <option value="info">Hellblau</option>
              <option value="dark">Dunkel</option>
            </select>
          </div>
          <div class="col-4 col-md-auto"><span class="badge text-bg-secondary tag-color-preview w-100">Grau</span></div>
          <div class="col-12 col-md-auto"><button class="btn btn-primary w-100">Hinzufügen</button></div>
        </form>
        <div id="tagRows" class="list-group"></div>
      </div>
    </div>

    <div class="col-12">
      <div class="card p-4 border-info border-2">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
          <div>
            <h2 class="h4 mb-1"><i class="bi bi-activity me-2"></i>Systemcheck</h2>
            <p class="small text-muted mb-0">PHP-Version, Erweiterungen, Schreibrechte, MySQL und Migrationen prüfen.</p>
          </div>
          <a class="btn btn-outline-info" href="<?= e(app_url('system-check')) ?>"><i class="bi bi-clipboard-check me-1"></i>System prüfen</a>
        </div>
      </div>
    </div>

    <div class="col-12">
      <div class="card p-4 border-primary border-2">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
          <div>
            <h2 class="h4 mb-1"><i class="bi bi-shield-check me-2"></i>Backup</h2>
            <p class="small text-muted mb-0">Alle Projekte, Geräte, Nutzer, Einstellungen und Uploads als ZIP sichern oder wiederherstellen.</p>
          </div>
          <div class="d-flex flex-column flex-sm-row gap-2">
            <a class="btn btn-success" href="<?= e(app_url('backup')) ?>"><i class="bi bi-download me-1"></i>Backup herunterladen</a>
            <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#restoreBackupModal"><i class="bi bi-upload me-1"></i>Backup wiederherstellen</button>
          </div>
        </div>
      </div>
    </div>

    <div class="col-12">
      <div class="card p-4 border-success border-2" id="updater">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
          <div>
            <h2 class="h4 mb-1"><i class="bi bi-cloud-arrow-down me-2"></i>Updater</h2>
            <p class="small text-muted mb-0">Prüft GitHub Releases und installiert verfügbare Updates. Lokale Konfiguration, Uploads und Backups bleiben erhalten.</p>
          </div>
          <div>
            <a class="btn btn-success" href="<?= e(app_url('updater')) ?>"><i class="bi bi-arrow-repeat me-1"></i>Updates prüfen</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<div class="modal fade" id="restoreBackupModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(app_url('backup')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <div class="modal-header">
          <h5 class="modal-title">Backup wiederherstellen</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-warning small mb-3">Die aktuellen Daten werden durch das Backup ersetzt.</div>
          <label class="form-label">Backup-ZIP auswählen</label>
          <input type="file" name="backup_file" class="form-control" accept=".zip,application/zip" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
          <button type="submit" class="btn btn-danger">Wiederherstellen</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="<?= e(app_asset_url('assets/js/branding.js')) ?>" defer></script>
<?php require __DIR__ . '/inc/footer.php'; ?>
