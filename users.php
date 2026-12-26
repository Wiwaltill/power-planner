<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/portal-sso.php';
require_once __DIR__ . '/inc/portal-users.php';
$admin = require_admin();
$portalConfig = portal_sso_config();
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($portalConfig !== null && $action !== 'portal_role') {
            throw new RuntimeException('Bei gekoppeltem SSO können im Stromplaner nur Rollen geändert werden.');
        }
        if ($action === 'portal_role') {
            $id = (int)($_POST['id'] ?? 0);
            $role = (string)($_POST['role'] ?? 'freelancer');
            if (!in_array($role, ['admin', 'user', 'freelancer'], true)) throw new RuntimeException('Ungültige Rolle.');
            $pdo = db();
            $pdo->beginTransaction();
            $activeAdmins = array_map('intval', $pdo->query("SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN));
            if (!in_array((int)$admin['id'], $activeAdmins, true)) {
                throw new RuntimeException('Die Rolle kann nur von einem aktiven Admin geändert werden.');
            }
            if ($role !== 'admin' && $activeAdmins === [$id]) {
                throw new RuntimeException('Mindestens ein aktiver Admin muss erhalten bleiben.');
            }
            $sql = 'UPDATE users SET role = ? WHERE id = ?';
            if ($portalConfig === null) $sql .= ' AND portal_identity IS NOT NULL';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$role, $id]);
            $pdo->commit();
            if ($id === (int)$admin['id'] && $role !== 'admin') {
                header('Location: projects', true, 303);
                exit;
            }
            $success = 'Rolle wurde gespeichert.';
        }
        if ($action === 'create') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = (string)($_POST['password'] ?? '');
            $role = (string)($_POST['role'] ?? 'freelancer');
            if (!in_array($role, ['admin', 'user', 'freelancer'], true)) throw new RuntimeException('Ungültige Rolle.');
            if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
                throw new RuntimeException('Bitte Name, gültige E-Mail und ein Passwort mit mindestens 8 Zeichen eingeben.');
            }
            $stmt = db()->prepare('INSERT INTO users (name, email, password_hash, role, active) VALUES (?, ?, ?, ?, 1)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            $success = 'Nutzer wurde angelegt.';
        }
        if ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $role = (string)($_POST['role'] ?? 'freelancer');
            if (!in_array($role, ['admin', 'user', 'freelancer'], true)) throw new RuntimeException('Ungültige Rolle.');
            $active = isset($_POST['active']) ? 1 : 0;
            if ($id === (int)$admin['id'] && $role !== 'admin') throw new RuntimeException('Die eigene Admin-Rolle kann hier nicht entfernt werden.');
            if ($id === (int)$admin['id'] && $active === 0) throw new RuntimeException('Du kannst deinen eigenen Admin-Zugang nicht deaktivieren.');
            if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Bitte Name und gültige E-Mail eingeben.');
            $stmt = db()->prepare('UPDATE users SET name = ?, email = ?, role = ?, active = ? WHERE id = ? AND portal_identity IS NULL');
            $stmt->execute([$name, $email, $role, $active, $id]);
            if (!empty($_POST['password'])) {
                if (strlen((string)$_POST['password']) < 8) throw new RuntimeException('Das neue Passwort muss mindestens 8 Zeichen haben.');
                $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND portal_identity IS NULL');
                $stmt->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $id]);
            }
            $success = 'Nutzer wurde aktualisiert.';
        }
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === (int)$admin['id']) throw new RuntimeException('Du kannst deinen eigenen Admin-Zugang nicht löschen.');
            $stmt = db()->prepare('DELETE FROM users WHERE id = ? AND portal_identity IS NULL');
            $stmt->execute([$id]);
            $success = 'Nutzer wurde gelöscht.';
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}
$syncError = false;
if ($portalConfig !== null && request_uses_https() && portal_sso_supported()) {
    try {
        sync_portal_users($portalConfig);
    } catch (Throwable $exception) {
        $syncError = true;
    }
}
$users = $portalConfig === null
    ? db()->query('SELECT id, name, email, role, active FROM users WHERE portal_identity IS NULL ORDER BY created_at DESC')->fetchAll()
    : [];
$roleAccounts = db()->query('SELECT id, name, email, role, portal_identity, portal_username FROM users'
    . ($portalConfig === null ? ' WHERE portal_identity IS NOT NULL' : '') . ' ORDER BY name, id')->fetchAll();
$activeAdmins = array_map('intval', db()->query("SELECT id FROM users WHERE role = 'admin' AND active = 1")->fetchAll(PDO::FETCH_COLUMN));
$pageTitle = 'Team'; $activePage = 'users'; require __DIR__ . '/inc/header.php';
?>
<main class="container py-4 flex-grow-1">
  <div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h3 mb-0">Team</h1></div><p class="text-muted">Nutzer sehen und bearbeiten alle Projekte. Freelancer sehen eigene und freigegebene Projekte entsprechend der Freigabe. Admins haben vollständigen Zugriff, einschließlich Archiv, Papierkorb und Teamverwaltung.</p>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
  <?php if ($syncError): ?><div class="alert alert-warning">Portalkonten konnten gerade nicht synchronisiert werden.</div><?php endif; ?>
  <?php if ($portalConfig !== null || $roleAccounts): ?>
    <section class="card p-3 mb-4">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th scope="col">Name</th><th scope="col">Nutzername</th><th scope="col">Rolle</th></tr></thead>
          <tbody>
          <?php foreach ($roleAccounts as $account): ?>
            <tr>
              <td><?= e($account['name']) ?></td>
              <td><?= e($account['portal_username'] ?? ($account['portal_identity'] === null ? $account['email'] : '–')) ?></td>
              <td>
                <?php $lastAdmin = $activeAdmins === [(int)$account['id']]; ?>
                  <form method="post" class="d-flex flex-wrap gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="portal_role">
                    <input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
                    <label class="visually-hidden" for="portal-role-<?= (int)$account['id'] ?>">Rolle für <?= e($account['name']) ?></label>
                    <select class="form-select form-select-sm w-auto" name="role" id="portal-role-<?= (int)$account['id'] ?>">
                      <option value="freelancer" <?= ($account['role'] ?? 'freelancer') === 'freelancer' ? 'selected' : '' ?><?= $lastAdmin ? ' disabled' : '' ?>>Freelancer</option><option value="user" <?= $account['role'] === 'user' ? 'selected' : '' ?><?= $lastAdmin ? ' disabled' : '' ?>>Nutzer</option>
                      <option value="admin" <?= $account['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                    <button class="btn btn-sm btn-outline-primary" type="submit">Speichern</button>
                  </form>
                  <?php if ($lastAdmin): ?><small class="text-body-secondary">Mindestens ein aktiver Admin muss erhalten bleiben.</small><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
  <?php if ($portalConfig === null): ?>
  <div class="card p-3 mb-4"><h2 class="h5">Lokalen Nutzer anlegen</h2><form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="create"><div class="col-md-3"><label class="form-label">Name</label><input class="form-control" name="name" required></div><div class="col-md-3"><label class="form-label">E-Mail</label><input class="form-control" type="email" name="email" required></div><div class="col-md-3"><label class="form-label">Passwort</label><input class="form-control" type="password" name="password" minlength="8" required></div><div class="col-md-2"><label class="form-label">Rolle</label><select class="form-select" name="role"><option value="freelancer">Freelancer</option><option value="user">Nutzer</option><option value="admin">Admin</option></select></div><div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary w-100">+</button></div></form></div>
  <div class="card p-3"><h2 class="h5">Lokale Nutzer</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>E-Mail</th><th>Rolle</th><th>Aktiv</th><th>Neues Passwort</th><th></th></tr></thead><tbody><?php foreach ($users as $u): ?><tr><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><td><input class="form-control" name="name" value="<?= e($u['name']) ?>"></td><td><input class="form-control" type="email" name="email" value="<?= e($u['email']) ?>"></td><td><select class="form-select" name="role"><option value="freelancer" <?= $u['role'] === 'freelancer' ? 'selected' : '' ?>>Freelancer</option><option value="user" <?= $u['role']==='user'?'selected':'' ?>>Nutzer</option><option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Admin</option></select></td><td class="text-center"><input class="form-check-input" type="checkbox" name="active" <?= (int)$u['active'] ? 'checked' : '' ?>></td><td><input class="form-control" type="password" name="password" placeholder="leer lassen"></td><td class="text-end"><button class="btn btn-sm btn-outline-primary">Speichern</button></form><?php if ((int)$u['id'] !== (int)$admin['id']): ?><form method="post" class="d-inline" data-confirm="Nutzer wirklich löschen?" data-confirm-title="Nutzer löschen" data-confirm-button="Löschen"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-danger">Löschen</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
