<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/portal-sso.php';
require_once __DIR__ . '/../app/profile-avatar.php';
require_once __DIR__.'/../app/AccountUi.php';
$user = require_login();
$error = '';
$success = '';
$portalManaged = $user['portal_identity'] !== null || portal_sso_config() !== null;
if (!$portalManaged && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'local_username') {
            PortalLocalLogin\saveUsername(db(), (int)$user['id'], $_POST['local_username'] ?? '');
            $success = 'Benutzername gespeichert.';
        }
        if ($action === 'save_avatar') {
            profile_avatar_save((int)$user['id'], $_FILES['avatar'] ?? []);
            $success = 'Profilbild gespeichert.';
        }
        if ($action === 'remove_avatar') {
            $stmt = db()->prepare('DELETE FROM user_avatars WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            $success = 'Profilbild entfernt.';
        }
        if ($action === 'update_email') {
            $email = trim($_POST['email'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Bitte eine gültige E-Mail-Adresse eingeben.');
            }
            $stmt = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $stmt->execute([$email, (int)$user['id']]);
            if ($stmt->fetch()) {
                throw new RuntimeException('Diese E-Mail-Adresse wird bereits verwendet.');
            }
            $stmt = db()->prepare('UPDATE users SET email = ? WHERE id = ?');
            $stmt->execute([$email, (int)$user['id']]);
            $success = 'E-Mail-Adresse wurde aktualisiert.';
            $user['email'] = $email;
        }
        if ($action === 'update_password') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $newPasswordRepeat = (string)($_POST['new_password_repeat'] ?? '');
            if (strlen($newPassword) < 8) {
                throw new RuntimeException('Das neue Passwort muss mindestens 8 Zeichen haben.');
            }
            if ($newPassword !== $newPasswordRepeat) {
                throw new RuntimeException('Die neuen Passwörter stimmen nicht überein.');
            }
            $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$user['id']]);
            $hash = (string)$stmt->fetchColumn();
            if (!$hash || !password_verify($currentPassword, $hash)) {
                throw new RuntimeException('Das aktuelle Passwort ist falsch.');
            }
            $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$user['id']]);
            login_user((int)$user['id']);
            $success = 'Passwort wurde aktualisiert.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$pageTitle = 'Profil';
$activePage = 'profile';
require __DIR__ . '/../app/header.php';
?>
<?php if($portalManaged): require_once __DIR__.'/../app/AccountUi.php'; ?>
<main class="container py-4 flex-grow-1"><?php PortalSuiteUi\AccountUi::profile(['name'=>$user['name'],'username'=>$_SESSION['portal_auth']['username']??'','email'=>$_SESSION['portal_auth']['email']??'','avatar'=>$currentAvatarUrl,'role'=>['admin'=>'Admin','user'=>'Nutzer','freelancer'=>'Freelancer'][$user['role']]??$user['role'],'sso'=>true],portal_sso_config()['portal_url']??null); ?></main>
<?php require __DIR__.'/../app/footer.php';exit;endif ?>
<main class="container py-4 flex-grow-1 suite-profile">
  <?php PortalSuiteUi\AccountUi::profileHeader(['name'=>$user['name'],'username'=>PortalLocalLogin\username(db(),(int)$user['id']),'email'=>$user['email'],'avatar'=>$currentAvatarUrl,'role'=>['admin'=>'Admin','user'=>'Nutzer','freelancer'=>'Freelancer'][$user['role']],'sso'=>false]); ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
  <section class="card card-body suite-profile-card">
    <h2 class="h5">Profilbild</h2>
    <div class="d-flex align-items-center gap-3 mb-3">
      <?php render_profile_avatar($user, $currentAvatarUrl, true); ?>
      <strong><?= e($user['name']) ?></strong>
    </div>
    <?php if ($portalManaged): ?>
      <p class="small text-body-secondary mb-0">Bei einer SSO-Anmeldung wird das Profilbild aus dem Produktionsportal verwendet.</p>
    <?php else: ?>
      <form method="post" data-suite-async enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_avatar">
        <label class="form-label mb-0">Profilbild auswählen
          <input type="file" class="form-control" name="avatar" accept="image/png,image/jpeg,image/webp" required>
        </label>
        <button type="submit" class="btn btn-primary">Bild speichern</button>
      </form>
      <p class="form-text mb-0">PNG, JPG oder WebP bis 2 MB</p>
      <?php if ($currentAvatarUrl): ?>
        <form method="post" data-suite-async class="mt-3">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-sm btn-outline-danger" name="action" value="remove_avatar">Profilbild entfernen</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
  <?php if (!$portalManaged): ?>
<section class="card card-body mb-4"><h2 class="h5">Lokaler Benutzername</h2><form method="post" data-suite-async><?= csrf_field() ?><input type="hidden" name="action" value="local_username"><label class="form-label d-block">Benutzername<input class="form-control" name="local_username" maxlength="64" autocomplete="username" value="<?= e(PortalLocalLogin\username(db(), (int)$user['id'])) ?>"></label><p class="form-text">Optional: 3–64 Zeichen (a–z, 0–9, Punkt, Bindestrich, Unterstrich). Die Anmeldung per E-Mail bleibt möglich.</p><button class="btn btn-primary">Benutzername speichern</button></form></section>
  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card p-4 h-100">
        <h2 class="h5 mb-3">E-Mail-Adresse ändern</h2>
        <form method="post" data-suite-async class="row g-3"><?= csrf_field() ?>
          <input type="hidden" name="action" value="update_email">
          <div class="col-12">
            <label class="form-label">Name</label>
            <input class="form-control" value="<?= e($user['name']) ?>" disabled>
          </div>
          <div class="col-12">
            <label class="form-label">E-Mail-Adresse</label>
            <input class="form-control" type="email" name="email" value="<?= e($user['email']) ?>" required>
          </div>
          <div class="col-12">
            <button class="btn btn-primary">E-Mail speichern</button>
          </div>
        </form>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card p-4 h-100">
        <h2 class="h5 mb-3">Passwort ändern</h2>
        <form method="post" data-suite-async class="row g-3"><?= csrf_field() ?>
          <input type="hidden" name="action" value="update_password">
          <div class="col-12">
            <label class="form-label">Aktuelles Passwort</label>
            <input class="form-control" type="password" name="current_password" autocomplete="current-password" required>
          </div>
          <div class="col-12">
            <label class="form-label">Neues Passwort</label>
            <input class="form-control" type="password" name="new_password" minlength="8" autocomplete="new-password" required>
          </div>
          <div class="col-12">
            <label class="form-label">Neues Passwort wiederholen</label>
            <input class="form-control" type="password" name="new_password_repeat" minlength="8" autocomplete="new-password" required>
          </div>
          <div class="col-12">
            <button class="btn btn-primary">Passwort speichern</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
