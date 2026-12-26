<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/portal-sso.php';
require_once __DIR__ . '/../app/portal-users.php';
require_once __DIR__.'/../app/AccountUi.php';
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
            $adminRows=$pdo->query("SELECT id,email,portal_identity FROM users WHERE role='admin' AND active=1 ORDER BY id FOR UPDATE")->fetchAll();
            if($portalConfig!==null)$adminRows=array_values(array_filter($adminRows,fn($a)=>portal_team_connected($portalConfig,$a)));
            $activeAdmins=array_map(static fn($a)=>(int)$a['id'],$adminRows);
            $target=$pdo->prepare('SELECT active,id,email,portal_identity FROM users WHERE id=? FOR UPDATE');$target->execute([$id]);$target=$target->fetch();
            if(!$target || ($portalConfig!==null && !portal_team_connected($portalConfig,$target)))throw new RuntimeException('Dieses Konto wird lokal verwaltet.');
            $active=isset($_POST['status_present'])?(int)isset($_POST['active']):(int)$target['active'];
            if($id===(int)$admin['id'] && ($role!=='admin'||!$active))throw new RuntimeException('Der eigene Admin-Zugang muss aktiv bleiben.');
            if (!in_array((int)$admin['id'], $activeAdmins, true)) {
                throw new RuntimeException('Die Rolle kann nur von einem aktiven Admin geändert werden.');
            }
            if (($role !== 'admin'||!$active) && $activeAdmins === [$id]) {
                throw new RuntimeException('Mindestens ein aktiver Admin muss erhalten bleiben.');
            }
            $sql = 'UPDATE users SET role = ?, active = ? WHERE id = ?';
            if ($portalConfig === null) $sql .= ' AND portal_identity IS NOT NULL';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$role, $active, $id]);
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
$roleAccounts = db()->query('SELECT id, name, email, role, active, portal_identity, portal_username FROM users ORDER BY name,id')->fetchAll();
$roleAccounts=array_values(array_filter($roleAccounts,fn($account)=>$portalConfig!==null?portal_team_connected($portalConfig,$account):$account['portal_identity']!==null));
$activeAdmins = array_map('intval', db()->query("SELECT id FROM users WHERE role = 'admin' AND active = 1")->fetchAll(PDO::FETCH_COLUMN));
$pageTitle = 'Team'; $activePage = 'users'; require __DIR__ . '/../app/header.php';
?>
<main class="container py-4 flex-grow-1 suite-team">
<h1 class="h3 mb-3">Team</h1>
<?php if($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif ?>
<?php if($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif ?>
<?php if($syncError): ?><div class="alert alert-warning">Portalkonten konnten gerade nicht synchronisiert werden.</div><?php endif ?>
<section class="card card-body mb-3"><h2 class="h5">Konten</h2>
<?php foreach($roleAccounts as $account): $lastAdmin=$activeAdmins===[(int)$account['id']]; ?>
<form method="post" data-suite-async class="suite-account-row border-top py-2"><?= csrf_field() ?><input type="hidden" name="action" value="portal_role"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
<input type="hidden" name="status_present" value="1"><?php PortalSuiteUi\AccountUi::row(['name'=>$account['name'],'username'=>$account['portal_username']??'','email'=>$account['email'],'self'=>(int)$account['id']===(int)$admin['id']],fn()=>PortalSuiteUi\AccountUi::controls(['name'=>$account['name'],'roles'=>['admin'=>'Admin','user'=>'Nutzer','freelancer'=>'Freelancer'],'role'=>$account['role'],'active'=>$account['active'],'disabled'=>(int)$account['id']===(int)$admin['id']])); ?>
<?php if($lastAdmin): ?><small class="text-body-secondary">Mindestens ein aktiver Admin muss erhalten bleiben.</small><?php endif ?></form>
<?php endforeach ?>
<?php foreach($users as $account): ?>
<div class="border-top"><form method="post" data-suite-async class="suite-account-row py-2"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>"><?php PortalSuiteUi\AccountUi::row(['name'=>$account['name'],'email'=>$account['email'],'self'=>(int)$account['id']===(int)$admin['id']],fn()=>PortalSuiteUi\AccountUi::controls(['name'=>$account['name'],'roles'=>['admin'=>'Admin','user'=>'Nutzer','freelancer'=>'Freelancer'],'role'=>$account['role'],'active'=>$account['active'],'disabled'=>(int)$account['id']===(int)$admin['id']])); ?><details class="mt-2"><summary>Kontodaten bearbeiten</summary><div class="row g-2 mt-1"><label class="col-sm-6">Name<input class="form-control" name="name" value="<?= e($account['name']) ?>" required></label><label class="col-sm-6">E-Mail<input type="email" class="form-control" name="email" value="<?= e($account['email']) ?>" required></label></div><label>Neues Passwort<input type="password" class="form-control" name="password" autocomplete="new-password" minlength="8"></label><?php if((int)$account['id']===(int)$admin['id']): ?><input type="hidden" name="role" value="admin"><input type="hidden" name="active" value="1"><?php endif ?><button class="btn btn-sm btn-outline-secondary mt-2">Kontodaten speichern</button></details></form>
<?php if((int)$account['id']!==(int)$admin['id']): ?><form method="post" data-suite-async class="mb-2" data-confirm="Nutzer wirklich löschen?" data-confirm-title="Nutzer löschen" data-confirm-button="Löschen"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>"><button class="btn btn-sm btn-outline-danger">Löschen</button></form><?php endif ?></div>
<?php endforeach ?>
<?php if(!$users&&!$roleAccounts): ?><p class="text-body-secondary mb-0">Noch keine Konten vorhanden.</p><?php endif ?></section>
<section class="card card-body mb-3"><h2 class="h5">Rollen</h2><p class="small mb-1"><strong>Admin</strong> hat vollständigen Zugriff einschließlich Team und System.</p><p class="small mb-1"><strong>Nutzer</strong> bearbeiten alle Projekte.</p><p class="small mb-0"><strong>Freelancer</strong> bearbeiten eigene und ausdrücklich freigegebene Projekte.</p></section>
<?php if($portalConfig===null): ?><section class="card card-body"><h2 class="h5">Lokaler Zugang</h2>
<?php if($portalConfig!==null): ?><p class="small text-body-secondary mb-0">Konten, Profil und Passwort werden zentral im Produktionsportal verwaltet. Die lokale Anmeldung ist bei aktivem SSO gesperrt.</p>
<?php else: ?><details><summary>Lokales Konto anlegen</summary><form method="post" data-suite-async class="row g-2 mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="create"><label class="col-sm-6">Name<input class="form-control" name="name" required></label><label class="col-sm-6">E-Mail<input type="email" class="form-control" name="email" required></label><label class="col-sm-6">Passwort<input type="password" class="form-control" name="password" autocomplete="new-password" minlength="8" required></label><label class="col-sm-6">Rolle<select class="form-select" name="role"><option value="freelancer">Freelancer</option><option value="user">Nutzer</option><option value="admin">Admin</option></select></label><div><button class="btn btn-primary">Konto anlegen</button></div></form></details><?php endif ?></section><?php endif ?>
</main>
<?php require __DIR__.'/../app/footer.php'; ?>
