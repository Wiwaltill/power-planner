<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/login-rate-limit.php';
require_once __DIR__ . '/inc/portal-sso.php';
header('Cache-Control: no-store');
if (current_user()) { header('Location: projects'); exit; }
$portalLogin = portal_sso_enabled(portal_sso_config());
if ($portalLogin && $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['local'] ?? null) !== '1') {
    header('Location: portal-login', true, 303);
    exit;
}
$error = $_SESSION['portal_login_error'] ?? '';
unset($_SESSION['portal_login_error']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ? AND active = 1 AND portal_identity IS NULL');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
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
        $error = 'E-Mail oder Passwort ist falsch.';
    }
}
$pageTitle = 'Login'; $activePage = 'login'; require __DIR__ . '/inc/header.php';
?>
<main class="container py-5 flex-grow-1"><div class="row justify-content-center"><div class="col-md-5"><div class="card p-4">
<h1 class="h3 mb-3">Login</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="row g-3"><?= csrf_field() ?>
  <div class="col-12"><label class="form-label">E-Mail</label><input class="form-control" type="email" name="email" required></div>
  <div class="col-12"><label class="form-label">Passwort</label><input class="form-control" type="password" name="password" required></div>
  <div class="col-12"><button class="btn btn-primary w-100">Einloggen</button></div>
</form>
<?php if ($portalLogin): ?>
<a class="btn btn-outline-primary w-100 mt-3" href="<?= e(app_url('portal-login')) ?>">Mit dem Produktionsportal anmelden</a>
<?php endif; ?>
<p class="small-muted mt-3 mb-0">Zugänge werden durch einen Administrator angelegt.</p>
</div></div></div></main>
<?php require __DIR__ . '/inc/footer.php'; ?>
