<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/portal-sso-web.php';
$user = require_login();
if (($user['role'] ?? '') !== 'admin') { header('Location: profile'); exit; }
ensure_schema();
$message = $_SESSION['flash_message'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_portal_connection' || $action === 'save_portal_accounts') {
        try {
            if (!request_uses_https()) throw new DomainException('Bitte die Einstellungen über HTTPS aufrufen.');
            $config = portal_sso_config();
            if ($action === 'save_portal_connection') {
                $host = $_SERVER['HTTP_HOST'] ?? '';
                $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/settings.php'), '/');
                $next = portal_sso_verify_connection(
                    trim((string)($_POST['portal_url'] ?? '')),
                    trim((string)($_POST['portal_key'] ?? '')),
                    'https://' . $host . $base . '/sso'
                );
                if ($config && $config['portal_url'] === $next['portal_url']) {
                    $next['accounts'] = $config['accounts'];
                } else {
                    setting_set('portal_sso_enabled', '0');
                }
                $config = $next;
                $_SESSION['flash_message'] = 'HTTPS-Verbindung zum Produktionsportal geprüft und gespeichert.';
            } else {
                if (!$config) throw new DomainException('Bitte zuerst die Portal-Verbindung speichern.');
                $portalPeople = portal_sso_people($config);
                $localIds = array_map('intval', db()->query('SELECT id FROM users WHERE active = 1')->fetchAll(PDO::FETCH_COLUMN));
                $accounts = [];
                foreach ($portalPeople as $person) {
                    $selected = $_POST['accounts'][$person['id']] ?? '';
                    if ($selected === '') continue;
                    $localId = filter_var($selected, FILTER_VALIDATE_INT);
                    if ($localId === false || !in_array($localId, $localIds, true)
                        || in_array($localId, $accounts, true)) {
                        throw new DomainException('Bitte für jedes Portal-Konto ein eigenes aktives Stromplaner-Konto auswählen.');
                    }
                    $accounts[$person['id']] = $localId;
                }
                if (!$accounts && portal_sso_requested()) {
                    throw new DomainException('Bitte SSO ausschalten, bevor du die letzte Kontozuordnung entfernst.');
                }
                $config['accounts'] = $accounts;
                $_SESSION['flash_message'] = 'Kontozuordnungen wurden gespeichert.';
            }
            setting_set('portal_sso_connection', json_encode($config, JSON_THROW_ON_ERROR));
        } catch (DomainException $exception) {
            $_SESSION['flash_error'] = $exception->getMessage();
        } catch (Throwable $exception) {
            unset($_SESSION['flash_message']);
            error_log('Stromplaner Portal-Verbindung: ' . get_class($exception));
            $_SESSION['flash_error'] = 'Die Portal-Verbindung konnte nicht gespeichert werden. Bitte die Portal-Adresse und den Kopplungsschlüssel prüfen.';
        }
        header('Location: settings#sso', true, 303);
        exit;
    }
    if ($action === 'save_portal_sso') {
        $enabled = isset($_POST['portal_sso_enabled']);
        if ($enabled && !portal_sso_available()) {
            $_SESSION['flash_error'] = 'Bitte zuerst die HTTPS-Verbindung zum Produktionsportal einrichten.';
        } elseif ($enabled && empty(portal_sso_config()['accounts'])) {
            $_SESSION['flash_error'] = 'Bitte zuerst mindestens ein Konto zuordnen.';
        } else {
            try {
                if ($enabled) {
                    $config = portal_sso_config();
                    $host = $_SERVER['HTTP_HOST'] ?? '';
                    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/settings.php'), '/');
                    portal_sso_verify_connection($config['portal_url'], $config['key'], 'https://' . $host . $base . '/sso');
                }
                setting_set('portal_sso_enabled', $enabled ? '1' : '0');
                $_SESSION['flash_message'] = $enabled ? 'SSO wurde aktiviert.' : 'SSO wurde deaktiviert.';
            } catch (Throwable $exception) {
                error_log('Stromplaner SSO-Einstellung: ' . get_class($exception));
                $_SESSION['flash_error'] = 'Die SSO-Einstellung konnte nicht gespeichert werden. Bitte prüfe die Portal-Verbindung.';
            }
        }
        header('Location: settings#sso', true, 303);
        exit;
    }
    if ($action === 'upload_logo') {
        try {
            if (empty($_FILES['company_logo']['name'])) {
                throw new RuntimeException('Bitte ein Logo auswählen.');
            }
            $path = upload_company_logo($_FILES['company_logo']);
            setting_set('company_logo', $path);
            $message = 'Firmenlogo wurde gespeichert.';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
    if ($action === 'delete_logo') {
        $currentLogo = setting_get('company_logo');
        if ($currentLogo) @unlink(__DIR__ . '/' . $currentLogo);
        setting_set('company_logo', '');
        $message = 'Firmenlogo wurde entfernt.';
    }
}
$currentLogo = setting_get('company_logo');
$ssoRequested = portal_sso_requested();
$ssoAvailable = portal_sso_available();
$ssoConfig = portal_sso_config();
$portalPeople = $localPeople = [];
if ($ssoAvailable && isset($ssoConfig['portal_url'])) {
    try {
        $portalPeople = portal_sso_people($ssoConfig);
        $localPeople = db()->query('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name, email')->fetchAll();
    } catch (Throwable $exception) {
        $error = $error ?: 'Die Portal-Konten konnten nicht geladen werden.';
    }
}
$pageTitle = 'Einstellungen';
$activePage = 'settings';
$pageScript = 'assets/js/settings.js';
require __DIR__ . '/inc/header.php';
?>
<main class="container py-4 flex-grow-1">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="h3 mb-1">Einstellungen</h1>
      <div class="small-muted">Anmeldung, Firmenlogo und Stammdaten verwalten.</div>
    </div>
  </div>
  <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <div class="row g-4">
    <div class="col-12" id="sso">
      <div class="card p-4">
        <h2 class="h4">Single Sign-on</h2>
        <p class="small text-muted">Das Produktionsportal ergänzt den Passwort-Login und liefert die Hauptfarbe, Headerfarbe und das Firmenlogo.</p>
        <?php if (!request_uses_https()): ?>
          <div class="alert alert-warning">Für die SSO-Einrichtung müssen die Einstellungen über HTTPS aufgerufen werden.</div>
        <?php elseif (!portal_sso_supported()): ?>
          <div class="alert alert-warning">Für SSO werden PHP ab 8.2 und die Erweiterung cURL benötigt.</div>
        <?php elseif ($ssoRequested && !$ssoConfig): ?>
          <div class="alert alert-warning">Bitte die bisherige SSO-Verbindung mit einem Kopplungsschlüssel neu einrichten.</div>
        <?php elseif ($ssoRequested && $ssoConfig && !$portalBranding): ?>
          <div class="alert alert-warning">Das Design des Produktionsportals konnte derzeit nicht geladen werden.</div>
        <?php endif; ?>
        <form method="post" class="row g-3 mb-4"><?= csrf_field() ?>
          <input type="hidden" name="action" value="save_portal_connection">
          <div class="col-md-6">
            <label class="form-label" for="portalUrl">HTTPS-Adresse des Produktionsportals</label>
            <input id="portalUrl" name="portal_url" type="url" required class="form-control" value="<?= e($ssoConfig['portal_url'] ?? '') ?>" placeholder="https://portal.example.org/index.php">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="portalKey">Kopplungsschlüssel</label>
            <input id="portalKey" name="portal_key" type="password" required autocomplete="off" class="form-control" placeholder="Schlüssel aus dem Produktionsportal">
          </div>
          <div class="col-12">
            <p class="form-text mt-0">Im Produktionsportal unter System → Dienste → Stromplaner diese Rücksprungadresse speichern und dort den Schlüssel erzeugen <code><?= e(app_full_url('sso')) ?></code></p>
            <button type="submit" class="btn btn-outline-primary">Verbindung prüfen und speichern</button>
          </div>
        </form>
        <?php if (isset($ssoConfig['portal_url'])): ?>
          <h3 class="h6">Kontozuordnungen</h3>
          <?php if ($portalPeople): ?>
            <form method="post" class="mb-4"><?= csrf_field() ?>
              <input type="hidden" name="action" value="save_portal_accounts">
              <div class="row g-3 mb-3">
                <?php foreach ($portalPeople as $person): ?>
                  <div class="col-md-6">
                    <label class="form-label" for="portalAccount<?= (int)$person['id'] ?>"><?= e($person['username']) ?></label>
                    <select class="form-select" id="portalAccount<?= (int)$person['id'] ?>" name="accounts[<?= (int)$person['id'] ?>]">
                      <option value="">Keine Zuordnung</option>
                      <?php foreach ($localPeople as $localPerson): ?>
                        <option value="<?= (int)$localPerson['id'] ?>" <?= (int)($ssoConfig['accounts'][$person['id']] ?? 0) === (int)$localPerson['id'] ? 'selected' : '' ?>><?= e($localPerson['name'] . ' · ' . $localPerson['email']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                <?php endforeach; ?>
              </div>
              <button type="submit" class="btn btn-outline-primary">Kontozuordnungen speichern</button>
            </form>
          <?php else: ?>
            <p class="text-muted">Im Produktionsportal muss mindestens ein aktives Konto für den Stromplaner freigegeben sein.</p>
          <?php endif; ?>
        <?php endif; ?>
        <form method="post" class="d-flex flex-wrap align-items-center gap-3"><?= csrf_field() ?>
          <input type="hidden" name="action" value="save_portal_sso">
          <div class="form-check form-switch">
            <input class="form-check-input" role="switch" type="checkbox" name="portal_sso_enabled" id="portalSsoEnabled" <?= $ssoRequested ? 'checked' : '' ?>>
            <label class="form-check-label" for="portalSsoEnabled">Anmeldung über das Produktionsportal aktivieren</label>
          </div>
          <button type="submit" class="btn btn-primary">Speichern</button>
        </form>
      </div>
    </div>
    <div class="col-12">
      <div class="card p-4">
        <h2 class="h4">Firmenlogo</h2>
        <?php if ($portalBranding): ?>
          <p class="small text-muted mb-3">Das Firmenlogo für Header und PDF-Druck wird im Produktionsportal verwaltet.</p>
          <?php if ($companyLogoUrl): ?>
            <img src="<?= e($companyLogoUrl) ?>" alt="Firmenlogo" class="header-logo">
          <?php else: ?>
            <p class="text-muted mb-0">Im Produktionsportal ist kein Firmenlogo hinterlegt.</p>
          <?php endif; ?>
        <?php else: ?>
          <p class="small text-muted mb-3">Dieses Logo wird zentral gespeichert und im PDF-Export angezeigt.</p>
          <?php if ($currentLogo): ?>
            <div class="mb-3">
              <img src="<?= e(app_url($currentLogo)) ?>" alt="Firmenlogo" style="max-height:32px;max-width:260px" class="border rounded p-2 bg-white">
            </div>
          <?php else: ?>
            <p class="text-muted">Noch kein Firmenlogo hinterlegt.</p>
          <?php endif; ?>
          <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end"><?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_logo">
            <div class="col-lg-8"><label class="form-label">Logo hochladen</label><input type="file" name="company_logo" class="form-control" accept="image/png,image/jpeg,image/gif,image/webp" required></div>
            <div class="col-lg-4"><button class="btn btn-primary w-100">Logo speichern</button></div>
          </form>
          <?php if ($currentLogo): ?>
            <form method="post" class="mt-3"><?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_logo">
              <button class="btn btn-outline-danger btn-sm" type="submit">Logo entfernen</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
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

<?php require __DIR__ . '/inc/footer.php'; ?>
