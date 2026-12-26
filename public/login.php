<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/login-rate-limit.php';
require_once __DIR__ . '/../app/portal-sso.php';
require_once __DIR__.'/../app/saml/AuthUi.php';
header('Cache-Control: no-store');
if (current_user()) { header('Location: projects'); exit; }
if(isset($_GET['login']))unset($_SESSION['portal_signed_out']);
$portalLogin = !empty(portal_sso_config()['enabled']);
if ($portalLogin && empty($_SESSION['portal_signed_out']) && !isset($_SESSION['portal_login_error'])) {
    header('Location: portal-login', true, 303);
    exit;
}
$error = $_SESSION['portal_login_error'] ?? '';
unset($_SESSION['portal_login_error']);
if (!$portalLogin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
    $password = (string)($_POST['password'] ?? '');
    $pdo = db();
    $user = PortalLocalLogin\account($pdo, $email);
    if ($user && $user['portal_identity'] !== null) $user = null;
    $bucket = $user ? 'user:' . $user['id'] : 'email:' . strtolower($email);
    $retryAfter = reserve_login_attempt($pdo, $bucket);
    if ($retryAfter > 0) {
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        $error = 'Zu viele Anmeldeversuche. Bitte versuche es in einigen Minuten erneut.';
    } else {
        // Keep password verification time comparable for unknown and inactive accounts.
        $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (password_verify($password, $hash) && $user) {
            login_user((int)$user['id']);
            header('Location: projects'); exit;
        }
        $error = 'Benutzername, E-Mail oder Passwort ist falsch.';
    }
}
$pageTitle = 'Login'; $activePage = 'login'; require __DIR__ . '/../app/header.php';
?>
<main class="container py-5 flex-grow-1"><div class="row justify-content-center"><div class="col-md-5"><div class="card p-4 suite-auth shadow-sm">
<?php if(!empty($_SESSION['portal_signed_out'])): PortalSuiteUi\AuthUi::logoutPanel(app_url($portalLogin?'portal-login':'login?login=1'),$portalLogin?portal_sso_config()['portal_url']:null); else: ?>
<?php PortalSuiteUi\AuthUi::heading('Anmelden','Melde dich mit deinem persönlichen Zugang an.'); ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if (!$portalLogin): ?><form method="post" class="row g-3"><?= csrf_field() ?>
  <div class="col-12"><label class="form-label">Benutzername oder E-Mail</label><input class="form-control" type="text" name="email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" required></div>
  <div class="col-12"><label class="form-label">Passwort</label><input class="form-control" type="password" name="password" required></div>
  <div class="col-12"><button class="btn btn-primary w-100">Anmelden</button></div>
</form><?php endif ?>
<?php if ($portalLogin): ?>
<a class="btn btn-outline-primary w-100 mt-3" href="<?= e(app_url('portal-login')) ?>">Mit dem Produktionsportal anmelden</a>
<?php endif; ?>
<p class="small-muted mt-3 mb-0">Zugänge werden durch einen Administrator angelegt.</p>
<?php endif ?></div></div></div></main>
<?php require __DIR__ . '/../app/footer.php'; ?>
