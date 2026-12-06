<?php
$failedPortalSave = ($_POST['action'] ?? '') === 'save_portal_sso' && $error !== '';
$portalField = static function (string $name, string $fallback) use ($failedPortalSave): string {
    return $failedPortalSave && is_string($_POST[$name] ?? null) ? $_POST[$name] : $fallback;
};
?>
<section class="card shadow-sm" id="sso">
  <div class="card-body">
    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
      <h2 class="h5 mb-0">Single Sign-on</h2>
      <?php if ($portalCheckFailed): ?>
        <span class="badge text-bg-warning">Kopplung nicht bestätigt</span>
      <?php elseif ($ssoConfig): ?>
        <span class="badge text-bg-success">Gekoppelt</span>
      <?php else: ?>
        <span class="badge text-bg-secondary">Nicht gekoppelt</span>
      <?php endif; ?>
      <?php if ($ssoConfig): ?>
        <span class="badge text-bg-secondary"><?= portal_sso_enabled($ssoConfig) ? 'SSO aktiv' : 'SSO inaktiv' ?></span>
      <?php endif; ?>
    </div>
    <?php if ($ssoConfig): ?>
      <form method="post" class="d-flex align-items-center gap-2 flex-wrap mb-3">
        <?= csrf_field() ?>
        <button class="btn btn-sm btn-outline-secondary" type="submit" name="action" value="test_portal_sso">Verbindung prüfen</button>
        <?php if ($ssoConfig['confirmed_at'] > 0): ?>
          <span class="small text-body-secondary">Letzter erfolgreicher Kontakt · <?= e(gmdate('d.m.Y H:i', $ssoConfig['confirmed_at'])) ?> UTC</span>
        <?php endif; ?>
      </form>
    <?php endif; ?>
    <p class="small text-body-secondary">Im Produktionsportal unter <strong>System → Dienste koppeln</strong> einen Dienst mit dieser Rücksprungadresse anlegen. Die gewünschten Portal-Konten unter <strong>Team → Freigegebene Konten</strong> freigeben.</p>
    <p class="small text-break"><code><?= e(portal_sso_callback_url()) ?></code></p>
    <?php if (!request_uses_https() || !portal_sso_supported()): ?>
      <p class="alert alert-warning">Für die Portalanbindung werden HTTPS und PHP ab 8.2 mit cURL benötigt.</p>
    <?php endif; ?>
    <form method="post" class="row g-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_portal_sso">
      <label class="col-md-6 form-label">Portal-Adresse
        <input class="form-control" type="url" name="portal_url" maxlength="2048" placeholder="https://portal.example.org/index.php" value="<?= e($portalField('portal_url', $ssoConfig['portal_url'] ?? '')) ?>" required>
      </label>
      <label class="col-md-6 form-label">Dienst-ID
        <input class="form-control" name="client_id" maxlength="64" pattern="[0-9a-f]{64}" value="<?= e($portalField('client_id', $ssoConfig['client_id'] ?? '')) ?>" required>
      </label>
      <label class="col-12 form-label">Kopplungsschlüssel
        <input class="form-control" type="password" name="portal_key" maxlength="64" pattern="[0-9a-f]{64}" autocomplete="new-password" <?= $ssoConfig ? '' : 'required' ?>>
        <?php if ($ssoConfig): ?><small class="form-text">Leer lassen, um den gespeicherten Schlüssel zu behalten.</small><?php endif; ?>
      </label>
      <fieldset class="col-12">
        <legend class="h6">Kontozuordnungen</legend>
        <p class="small text-body-secondary">Die Portal-Konto-ID steht unter „Team“ im Produktionsportal.</p>
        <div class="row g-2">
          <?php
          $subjectsByUser = [];
          foreach ($ssoConfig['accounts'] ?? [] as $subject => $mapping) {
              $subjectsByUser[$mapping['id']] = (string)$subject;
          }
          if ($failedPortalSave && is_array($_POST['portal_subject'] ?? null)) {
              $subjectsByUser = array_filter($_POST['portal_subject'], 'is_string');
          }
          ?>
          <?php foreach ($ssoLocalUsers as $account): ?>
            <label class="col-md-6 form-label"><?= e($account['name'] . ' · ' . $account['email']) ?>
              <input class="form-control" name="portal_subject[<?= (int)$account['id'] ?>]" maxlength="128" placeholder="Portal-Konto-ID" value="<?= e($subjectsByUser[$account['id']] ?? '') ?>">
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="col-12">
        <label class="form-check">
          <input class="form-check-input" type="checkbox" name="portal_branding" <?= ($failedPortalSave ? isset($_POST['portal_branding']) : ($ssoConfig['use_branding'] ?? true)) ? 'checked' : '' ?>> Corporate Design vom Portal übernehmen
        </label>
        <label class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="portal_enabled" <?= ($failedPortalSave ? isset($_POST['portal_enabled']) : !empty($ssoConfig['enabled'])) ? 'checked' : '' ?>> Anmeldung über das Produktionsportal aktivieren
        </label>
      </div>
      <div class="col-12"><button class="btn btn-primary" type="submit">Verbindung und Einstellungen speichern</button></div>
    </form>
  </div>
</section>
